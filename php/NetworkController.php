<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Pterodactyl\Data\ServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

final readonly class NetworkController
{
    private const int AT_ONCE = 60;

    private Reach $reach;

    public function __construct(
        private Roles $roles,
        private Mine $mine,
        private Restarts $restarts,
        private Writer $writer,
        private PrivatePort $ports,
        private ExtensionRepository $extensions,
    ) {
        $this->reach = new Reach((string) $this->setting('way', 'name'), (string) $this->setting('gateway', '172.18.0.1'));
    }

    /** The drawing. Only the files of the proxy are read for it, so that it is there at once. */
    public function page(Request $request, Server $server): JsonResponse
    {
        $user = $this->may($request, $server, 'view');

        return $this->answer(fn (): array => match ($this->roles->of($server)) {
            'proxy' => $this->proxyPage($user, $server),
            'server' => $this->serverPage($user, $server),
            default => ['role' => 'none'],
        });
    }

    /** @return array<string, mixed> */
    private function proxyPage(User $user, Server $proxy): array
    {
        abort_unless($user->can('file.read-content', $proxy) && $user->can('file.read', $proxy), 403);
        $mine = $this->mine->servers($user, $proxy);
        $net = $this->net(new Draft, $user, $proxy, $mine);
        $change = $user->can('ext.network.change', $proxy);
        $page = ['most' => (int) Allowed::limit($proxy, 'servers', 0), 'role' => 'proxy', 'can' => ['change' => $change && Mine::writes($user, $proxy), 'icon' => $change && Mine::writes($user, $proxy) && $user->can('file.delete', $proxy)], 'address' => Reach::typed($proxy)];
        if ($net === null) {
            return $page + ['network' => null, 'web' => Program::webPage($proxy), 'versions' => Program::canChoose()];
        }
        $config = $net->config;
        $hosts = $config->hosts();
        $nodes = [];
        foreach ($net->known() as $name => $server) {
            $name = (string) $name;
            if ($net->isExample($name)) {
                continue;
            }
            $nodes[] = [
                'name' => $name,
                'address' => $config->servers()[$name],
                'server' => $server === null ? null : ['uuid' => $server->uuid, 'id' => $server->uuidShort, 'name' => $server->name],
                'locked' => $server === null || ! Mine::writes($user, $server),
                'hosts' => array_values(array_map(strval(...), array_keys(array_filter($hosts, fn (array $names): bool => in_array($name, $names, true))))),
            ];
        }
        $names = array_column($nodes, 'name');
        $last = Writer::lastOf($proxy);
        $waiting = $this->restarts->waiting($proxy, $mine->concat([$proxy]));
        $all = $mine->concat([$proxy])->keyBy('uuid');

        return $page + [
            'network' => [
                'program' => $net->velocity() ? 'velocity' : 'bungee',
                'nodes' => $nodes,
                'order' => array_values(array_intersect($config->order(), $names)),
                'forwarding' => $config->forwarding(),
                'online' => $config->online(),
                'settings' => $config->settings(),
            ],
            'undo' => $last === null ? null : ['id' => $last->id, 'by' => $last->user?->username, 'at' => $last->created_at->toIso8601String(), 'files' => array_values(array_filter(array_map(
                fn (array $file): ?array => ($name = $file['server'] === $proxy->uuid ? $proxy->name : $mine->firstWhere('uuid', $file['server'])?->name) === null ? null : ['server' => $name, 'path' => $file['path']], $last->files))), 'renewed' => array_any($last->files, fn (array $file): bool => $file['renewed'] ?? false), 'port' => $last->port === null || ! isset($all[$last->port['server']]) ? null : ['server' => $all[$last->port['server']]->name, 'address' => $last->port['place']],
                'may' => $user->can('file.delete', $proxy) && ! array_any($last->files, fn (array $file): bool => ! isset($all[$file['server']]) || ! Mine::writes($user, $all[$file['server']]))
                    && ($last->port === null || (isset($all[$last->port['server']]) && $this->mayHide($user) && PrivatePort::may($user, $all[$last->port['server']])))],
            'waiting' => $waiting,
            'may_restart' => $change && ! array_any($waiting, fn (array $one): bool => ! Restarts::may($user, $all[$one['uuid']], $one['how'])),
            'job' => $this->restarts->running($proxy),
        ];
    }

    /** A server that is no proxy itself: which network it belongs to, and which it could join. @return array<string, mixed> */
    private function serverPage(User $user, Server $server): array
    {
        $proxies = [];
        foreach ($this->mine->proxies($user, $server)->take(20) as $proxy) {
            $as = null;
            $ready = false;
            $full = 0;
            try {
                $net = $this->net(new Draft, $user, $proxy);
                $ready = $net !== null;
                $most = (int) Allowed::limit($proxy, 'servers', 0);
                $there = count(array_filter(array_keys($net?->known() ?? []), fn (int|string $name): bool => ! $net->isExample((string) $name)));
                $full = $most > 0 && $there >= $most ? $most : 0;
                foreach ($net?->known() ?? [] as $name => $one) {
                    $as = $one?->uuid === $server->uuid ? (string) $name : $as;
                }
            } catch (Refused|DaemonConnectionException) {
                // One proxy that does not answer does not take the others away.
            }
            $proxies[] = ['uuid' => $proxy->uuid, 'id' => $proxy->uuidShort, 'name' => $proxy->name, 'as' => $as, 'ready' => $ready, 'full' => $full, 'can' => $user->can('ext.network.change', $proxy) && Mine::writes($user, $proxy)];
        }

        return ['role' => 'server', 'can' => ['change' => Mine::writes($user, $server)], 'proxies' => $proxies];
    }

    public function live(Request $request, Server $server): JsonResponse
    {
        $user = $this->may($request, $server, 'view', 'file.read-content');

        return $this->answer(function () use ($user, $server): array {
            $net = $this->net(new Draft, $user, $server);
            $all = collect($net?->known() ?? [])->filter()->concat([$server]);
            [$states, $pings] = $this->look($all);

            return ['servers' => $all->mapWithKeys(fn (Server $one): array => [$one->uuid => [
                'state' => $states[$one->uuid],
                'online' => $pings[$one->uuid]['online'] ?? null,
                'max' => $pings[$one->uuid]['max'] ?? null,
                'version' => $pings[$one->uuid]['version'] ?? null,
            ]])->all()];
        });
    }

    public function checks(Request $request, Server $server): JsonResponse
    {
        $user = $this->may($request, $server, 'view', 'file.read-content');

        return $this->answer(function () use ($user, $server): array {
            $net = $this->net(new Draft, $user, $server);
            if ($net === null) {
                return ['checks' => []];
            }
            [$states, $pings] = $this->look(collect($net->known())->filter()->concat([$server]));
            $others = $this->mine->proxies($user, $server)->where('id', '!=', $server->id)->take(10);

            return ['checks' => (new Checks($net, $user, $this->mayHide($user)))->all($states, $pings, $others)];
        });
    }

    /** The servers that can still be added. */
    public function servers(Request $request, Server $server): JsonResponse
    {
        $user = $this->may($request, $server, 'change', 'file.read-content');

        return $this->answer(function () use ($user, $server): array {
            $net = $this->net(new Draft, $user, $server) ?? throw new Refused('no_file');
            $in = collect($net->known())->filter()->pluck('uuid')->all();

            return ['secret' => $net->velocity() && $net->config->forwarding() !== 'legacy', 'servers' => $net->mine->reject(fn (Server $one): bool => in_array($one->uuid, $in, true))->map(fn (Server $one): array => [
                'uuid' => $one->uuid, 'name' => $one->name, 'egg' => $one->egg->name, 'near' => $one->node_id === $server->node_id, 'may' => Mine::writes($user, $one) && Allowed::open($one), 'closed' => ! Allowed::open($one), 'readers' => Mine::readers($user, $one),
            ])->values()->all()];
        });
    }

    public function plan(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server);
        $steps = $request->validate(Steps::rules())['steps'];

        return $this->answer(function () use ($user, $server, $request): array {
            // A new secret is a random one each time. What is shown here has to be what "apply" writes, so it waits on the
            // panel, encrypted, for this person, this proxy and this preview. It never goes to the browser.
            $renewal = in_array('secret', array_column($request->input('steps'), 'do'), true) ? Str::random(32) : null;
            [$draft, $notes] = $this->draft($user, $server, $request->input('steps'), $renewal);
            $print = $draft->print();
            if ($renewal !== null) {
                Cache::put($this->waits($user, $server, $print), Crypt::encryptString($renewal), now()->addMinutes(10));
            }

            return ['files' => $draft->shown(), 'notes' => $notes, 'print' => $print];
        });
    }

    public function apply(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server);
        $input = $request->validate(Steps::rules() + ['print' => ['required', 'string', 'size:64']]);

        return $this->alone($server, function () use ($user, $server, $request, $input): array {
            $renewal = null;
            if (in_array('secret', array_column($request->input('steps'), 'do'), true)) {
                // Taken out, so it counts once. Gone or run out means: look again. Never another secret than the one shown.
                $kept = Cache::pull($this->waits($user, $server, $input['print']));
                $renewal = is_string($kept) ? Crypt::decryptString($kept) : throw new Refused('look_again', status: 409);
            }
            [$draft] = $this->draft($user, $server, $request->input('steps'), $renewal);
            if (! hash_equals($draft->print(), $input['print'])) {
                throw new Refused('changed_meanwhile');
            }
            if ($draft->changed() !== []) {
                $this->writer->write($draft, $server, $user);
            }

            return ['done' => true];
        });
    }

    public function undo(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server, 'file.delete');
        $input = $request->validate(['id' => ['required', 'integer:strict']]);

        return $this->alone($server, function () use ($user, $server, $input): array {
            $last = Writer::lastOf($server);
            if ($last?->id !== $input['id']) {
                throw new Refused('changed_meanwhile');
            }
            $this->writer->undo($last, $server, $user, $this->mine, $this->mayHide($user));

            return ['done' => true];
        });
    }

    /** Restarts what waits for it, starts a single server that is off, or starts or stops the whole network. */
    public function restart(Request $request, Server $server): JsonResponse
    {
        $user = $this->may($request, $server, 'change', 'file.read-content');
        $input = $request->validate(['start' => ['sometimes', 'uuid'], 'all' => ['sometimes', 'in:start,stop']]);

        return $this->answer(function () use ($user, $server, $input): array {
            $net = $this->net(new Draft, $user, $server);
            $all = collect($net?->known() ?? [])->filter()->concat([$server])->unique('id');
            // Somebody who was just taken out of the network needs a restart as well.
            $waiting = $this->restarts->waiting($server, $this->mine->servers($user, $server)->concat([$server]));
            $todo = isset($input['start']) ? $all->where('uuid', $input['start'])->map(fn (Server $one): array => ['uuid' => $one->uuid, 'name' => $one->name, 'how' => 'start'])->values()->all() : $waiting;
            if (isset($input['all'])) {
                $todo = $this->everything($all, $server, $input['all']);
            }
            if ($todo === []) {
                throw new Refused('nothing_to_do');
            }
            $known = $all->concat($this->mine->servers($user, $server))->keyBy('uuid');
            foreach ($todo as $one) {
                if (! Restarts::may($user, $known[$one['uuid']], $one['how'])) {
                    throw new Refused('no_power', ['name' => $one['name']], 403);
                }
            }

            return ['job' => $this->restarts->start($server, $user, array_map(fn (array $one): array => ['uuid' => $one['uuid'], 'how' => $one['how']], $todo))];
        });
    }

    /**
     * The servers that are off, the proxy last, so that people find somebody behind it. To stop, the proxy first, so that nobody comes in meanwhile.
     *
     * @param  Collection<int, Server>  $all
     * @return list<array{uuid: string, name: string, how: string}>
     */
    private function everything(Collection $all, Server $proxy, string $how): array
    {
        [$states] = $this->look($all);
        $from = $how === 'start' ? ['offline'] : ['running', 'starting'];

        return $all->filter(fn (Server $one): bool => in_array($states[$one->uuid] ?? '', $from, true))
            ->sortBy(fn (Server $one): int => ($one->id === $proxy->id) === ($how === 'start') ? 1 : 0)
            ->map(fn (Server $one): array => ['uuid' => $one->uuid, 'name' => $one->name, 'how' => $how])->values()->all();
    }

    /** Moves a server behind the proxy to a port nobody outside reaches. */
    public function hide(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server);
        $input = $request->validate(['name' => ['required', 'string', 'max:255']]);
        abort_unless($this->mayHide($user), 403);

        return $this->alone($server, function () use ($user, $server, $input): array {
            $draft = new Draft;
            $net = $this->net($draft, $user, $server);
            $behind = $net?->server($input['name']);
            if ($behind === null || ! PrivatePort::may($user, $behind)) {
                throw new Refused('locked', ['name' => $input['name']]);
            }
            if ($behind->node_id !== $server->node_id) {
                throw new Refused('closed_elsewhere', ['name' => $behind->name]);
            }
            $port = $this->ports->take($behind);
            try {
                $this->steps($this->net($draft = new Draft, $user, $server->refresh(), fresh: true), $user, [['do' => 'address', 'name' => $input['name']]]);
                $this->writer->write($draft, $server, $user, $port);
            } catch (Throwable $problem) {
                // The proxy still looks for it at the old port.
                try {
                    $this->ports->back($behind, $port);
                } catch (Throwable $worse) {
                    report($problem);
                    report($worse);
                    throw new Refused('port_stays', ['name' => $behind->name, 'address' => $port['place']]);
                }
                throw $problem;
            }
            Activity::event('server:network.hide')->subject($behind)->property(['proxy' => $server->name, 'allocation' => $port['old']])->log();

            return ['done' => true];
        });
    }

    public function icon(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read-content');

        return $this->answer(function () use ($server): array {
            $files = new ServerFiles($server);
            $picture = in_array(Icon::FILE, $files->in('/'), true) ? (string) $files->text(Icon::FILE) : '';

            return ['icon' => Icon::fits($picture) ? 'data:image/png;base64,'.base64_encode($picture) : null];
        });
    }

    public function putIcon(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server);
        $input = $request->validate(['icon' => ['required', 'string', 'max:'.Icon::LARGEST, 'regex:~^data:image/png;base64,[A-Za-z0-9+/=]+$~D']]);

        return $this->alone($server, fn (): array => $this->swapIcon($server, $user, Icon::clean((string) base64_decode(substr($input['icon'], 22), true))));
    }

    public function dropIcon(Request $request, Server $server): JsonResponse
    {
        $user = $this->mayWrite($request, $server, 'file.delete');

        return $this->alone($server, fn (): array => $this->swapIcon($server, $user, null));
    }

    /** @return array<string, mixed> */
    private function swapIcon(Server $server, User $user, ?string $picture): array
    {
        $files = new ServerFiles($server);
        if ($picture !== null) {
            $files->write(Icon::FILE, $picture);
        } elseif (in_array(Icon::FILE, $files->in('/'), true)) {
            $files->remove(Icon::FILE);
        }
        Change::query()->create(['server_id' => $server->id, 'user_id' => $user->id, 'files' => [], 'needs' => [$server->uuid => in_array(Config\Velocity::FILE, $files->in('/'), true) ? 'reload' : 'restart']]);
        Activity::event('server:network.icon')->subject($server)->log();

        return ['done' => true];
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return array{Draft, list<array{word: string, name: string}>}
     */
    private function draft(User $user, Server $server, array $steps, ?string $renewal = null): array
    {
        $draft = new Draft;
        $net = $this->net($draft, $user, $server) ?? throw new Refused('no_file');
        $net->renewal = $renewal;

        return [$draft, $this->steps($net, $user, $steps)];
    }

    private function waits(User $user, Server $proxy, string $print): string
    {
        return "network:renew:$user->id:$proxy->id:$print";
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array{word: string, name: string}>
     */
    private function steps(Net $net, User $user, array $steps): array
    {
        $net->secret();
        $all = new Steps($net, $user);
        foreach ($steps as $step) {
            $all->take($step);
        }

        return array_values(array_unique($all->notes, SORT_REGULAR));
    }

    /** @param Collection<int, Server>|null $mine */
    private function net(Draft $draft, User $user, Server $proxy, ?Collection $mine = null, bool $fresh = false): ?Net
    {
        if ($this->roles->of($proxy) !== 'proxy') {
            throw new Refused('no_proxy', status: 404);
        }

        return Net::load($draft, $proxy, $this->reach, $mine ?? ($fresh ? new Mine($this->roles) : $this->mine)->servers($user, $proxy));
    }

    /**
     * @param  Collection<array-key, Server>  $servers
     * @return array{array<string, string>, array<string, array{online: int, max: int, version: string, protocol: int}>}
     */
    private function look(Collection $servers): array
    {
        $states = $places = [];
        foreach ($servers->unique('id')->take(self::AT_ONCE) as $server) {
            // Asked from the node each time, not from the panel's memory of 20 seconds: the head of the page follows the server live, and a
            // drawing that says "Online" under a head that says "Starting" is worse than one question more.
            $states[$server->uuid] = rescue(fn (): string => Cache::remember("network:state:$server->uuid", 2,
                fn (): string => ServerState::fromDaemon(Daemon::server($server)->details())->state), 'unknown', false);
            if ($states[$server->uuid] === 'running' && $this->setting('ask', true) && ($place = Reach::fromPanel($server)) !== null) {
                $places[$server->uuid] = $place;
            }
        }
        // Several people look at the same page. The servers are asked once for all of them.
        ksort($places);
        $key = 'network:ping:'.hash('sha256', (string) json_encode($places));

        return [$states, $places === [] ? [] : Cache::remember($key, 8, fn (): array => Ping::all($places))];
    }

    private function may(Request $request, Server $server, string $right, string ...$also): User
    {
        /** @var User $user */
        $user = $request->user();
        foreach (["ext.network.$right", ...$also] as $one) {
            abort_unless($user->can($one, $server), 403);
        }

        return $user;
    }

    private function mayWrite(Request $request, Server $server, string ...$also): User
    {
        $user = $this->may($request, $server, 'change', ...$also);
        abort_unless(Mine::writes($user, $server), 403);

        return $user;
    }

    private function mayHide(User $user): bool
    {
        return $user->root_admin || (bool) $this->setting('private', false);
    }

    private function setting(string $name, mixed $default): mixed
    {
        return $this->extensions->settings('network')->get($name, $default);
    }

    /** One change to a network at a time. @param callable(): array<string, mixed> $work */
    private function alone(Server $server, callable $work): JsonResponse
    {
        return $this->answer(function () use ($server, $work): array {
            $lock = Cache::lock("network:write:$server->id", 60);
            if ($this->restarts->running($server) !== null || ! $lock->get()) {
                throw new Refused('busy');
            }
            try {
                return $work();
            } finally {
                $lock->release();
            }
        });
    }

    /** @param callable(): array<string, mixed> $work */
    private function answer(callable $work): JsonResponse
    {
        try {
            return new JsonResponse($work());
        } catch (Refused $no) {
            return new JsonResponse(['stop' => $no->getMessage(), 'names' => (object) $no->names], $no->status);
        }
    }
}
