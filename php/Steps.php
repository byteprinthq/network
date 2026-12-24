<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What can be done to a network. Each step only changes the draft; writing it is somebody else's work. */
final class Steps
{
    private const string NAME = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,29}$/D';

    private const string HOST = '/^(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$/D';

    private const int MOST = 60;

    /** @var list<array{word: string, name: string}> what the person should know besides the changed lines */
    public array $notes = [];

    public function __construct(private readonly Net $net, private readonly User $user) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'steps' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'steps.*' => ['required', 'array'],
            'steps.*.do' => ['required', 'string', Rule::in(['add', 'remove', 'rename', 'order', 'hosts', 'forwarding', 'link', 'address', 'clean', 'settings', 'secret'])],
        ];
    }

    /** @param array<string, mixed> $step */
    public function take(array $step): void
    {
        $name = ['required', 'string', 'max:255'];
        $rules = match ($step['do']) {
            'add' => ['server' => ['required', 'uuid'], 'name' => ['required', 'string', 'regex:'.self::NAME, 'not_in:try'], 'join' => ['required', 'boolean:strict']],
            'remove' => ['name' => $name, 'direct' => ['required', 'boolean:strict']],
            'rename' => ['name' => $name, 'to' => ['required', 'string', 'regex:'.self::NAME, 'not_in:try']],
            'order' => ['names' => ['required', 'array', 'list', 'max:'.self::MOST], 'names.*' => [...$name, 'distinct:strict']],
            'hosts' => ['name' => $name, 'hosts' => ['present', 'array', 'list', 'max:20'], 'hosts.*' => ['required', 'string', 'lowercase', 'regex:'.self::HOST, 'distinct:strict']],
            'forwarding' => ['mode' => ['required', Rule::in(['modern', 'legacy'])]],
            'link', 'address' => ['name' => $name],
            'settings' => [
                // The game shows two lines. A control character would only be able to do harm.
                'motd' => ['sometimes', 'string', 'max:1000', 'not_regex:/[\x00-\x09\x0B-\x1F\x7F]/', 'not_regex:/\n.*\n/s'],
                'max' => ['sometimes', 'integer:strict', 'between:0,1000000'],
                'announce' => ['sometimes', 'boolean:strict'], 'log' => ['sometimes', 'boolean:strict'], 'online' => ['sometimes', 'boolean:strict'],
                // Which port is not asked: it is always the server's own.
                'bind' => ['sometimes', 'accepted'],
            ],
            default => [],
        };
        $input = Validator::make(array_diff_key($step, ['do' => 0]), $rules)->validate();
        if (in_array($step['do'], ['remove', 'rename', 'hosts', 'link', 'address'], true) && ! isset($this->net->config->servers()[$input['name']])) {
            throw new Refused('not_there', ['name' => $input['name']]);
        }
        match ($step['do']) {
            'add' => $this->add($input['server'], $input['name'], $input['join']),
            'remove' => $this->remove($input['name'], $input['direct']),
            'rename' => $this->rename($input['name'], $input['to']),
            'order' => $this->order($input['names']),
            'hosts' => $this->hosts($input['name'], $input['hosts']),
            'forwarding' => $this->forwarding($input['mode']),
            'link' => $this->link($input['name']),
            'address' => $this->net->config->putServer($input['name'], $this->net->reach->address($this->net->proxy, $this->mine($input['name']))),
            'clean' => $this->clean(),
            'secret' => $this->renew(),
            'settings' => $this->net->config->putSettings(isset($input['bind']) ? ['bind' => $this->net->proxy->allocation->port] + $input : $input),
        };
        $this->net->save();
    }

    private function add(string $uuid, string $name, bool $join): void
    {
        $config = $this->net->config;
        $server = $this->net->mine->firstWhere('uuid', $uuid);
        if ($server === null || ! Mine::writes($this->user, $server)) {
            throw new Refused('not_yours', status: 404);
        }
        foreach ($config->servers() as $old => $_) {
            if ($this->net->isExample((string) $old)) {
                $this->forget((string) $old);
            }
        }
        $this->free($name);
        foreach ($this->net->known() as $old => $one) {
            if ($one?->uuid === $uuid) {
                throw new Refused('twice', ['name' => $server->name, 'as' => (string) $old]);
            }
        }
        if (count($config->servers()) >= self::MOST) {
            throw new Refused('full');
        }
        // Plans: a proxy may be given fewer. Those that are there stay; only one more is refused.
        $most = (int) Allowed::limit($this->net->proxy, 'servers', 0);
        if ($most > 0 && count($config->servers()) >= $most) {
            throw new Refused('limit', ['num' => (string) $most]);
        }
        // Writing to a server where Network is closed would use it there all the same.
        if (! Allowed::open($server)) {
            throw new Refused('closed_there', ['name' => $server->name]);
        }
        if ($config->forwarding() === 'none') {
            $this->forwarding($this->net->velocity() ? 'modern' : 'legacy');
        }
        $this->tie($server, $config->forwarding(), $this->net->makeSecret());
        $config->putServer($name, $this->net->reach->address($this->net->proxy, $server));
        // The first server is where people arrive: without one the proxy could send nobody anywhere.
        if ($join || $config->order() === []) {
            $config->putOrder([...$config->order(), $name]);
        }
    }

    private function remove(string $name, bool $direct): void
    {
        $server = $this->net->server($name);
        $this->forget($name);
        if ($this->net->config->order() === [] && ($rest = array_keys($this->net->config->servers())) !== []) {
            $this->net->config->putOrder([(string) $rest[0]]);
        }
        if ($direct && $server !== null) {
            if (! Mine::writes($this->user, $server)) {
                throw new Refused('locked', ['name' => $name]);
            }
            $behind = Behind::of($this->net->draft, $server);
            if ($behind->kind === 'fabric') {
                $this->notes[] = ['word' => 'fabric_mod', 'name' => $server->name];
            }
            $behind->free();
        }
    }

    private function forget(string $name): void
    {
        $config = $this->net->config;
        $config->putOrder(array_values(array_diff($config->order(), [$name])));
        $config->putHosts(array_filter(array_map(fn (array $names): array => array_values(array_diff($names, [$name])), $config->hosts())));
        $config->dropServer($name);
    }

    private function rename(string $name, string $to): void
    {
        if ($name === $to) {
            return;
        }
        if (strcasecmp($name, $to) !== 0) {
            $this->free($to);
        }
        $config = $this->net->config;
        $swap = fn (array $names): array => array_map(fn (string $one): string => $one === $name ? $to : $one, $names);
        $config->renameServer($name, $to);
        $config->putOrder($swap($config->order()));
        $config->putHosts(array_map($swap, $config->hosts()));
    }

    /** @param list<string> $names */
    private function order(array $names): void
    {
        foreach ($names as $name) {
            if (! isset($this->net->config->servers()[$name])) {
                throw new Refused('not_there', ['name' => $name]);
            }
        }
        $this->net->config->putOrder($names);
    }

    /** @param list<string> $wanted */
    private function hosts(string $name, array $wanted): void
    {
        $hosts = [];
        foreach ($this->net->config->hosts() as $host => $names) {
            if (in_array($name, $names, true) && ! in_array((string) $host, $wanted, true)) {
                $names = array_values(array_diff($names, [$name]));
            }
            if ($names !== []) {
                $hosts[$host] = $names;
            }
        }
        foreach ($wanted as $host) {
            if (! in_array($name, $hosts[$host] ?? [], true)) {
                $hosts[$host] = [$name];
            }
        }
        $this->net->config->putHosts($hosts);
    }

    /** The proxy and everything behind it have to speak the same way, so all of them change together. */
    private function forwarding(string $mode): void
    {
        if (! $this->net->velocity() && $mode === 'modern') {
            throw new Refused('only_velocity');
        }
        $this->net->config->putForwarding($mode);
        $secret = $mode === 'modern' ? $this->net->makeSecret() : '';
        foreach ($this->net->known() as $name => $server) {
            if ($server === null || ! Mine::writes($this->user, $server)) {
                if (! $this->net->isExample((string) $name)) {
                    $this->notes[] = ['word' => 'by_hand', 'name' => (string) $name];
                }

                continue;
            }
            $this->tie($server, $mode, $secret);
        }
    }

    private function link(string $name): void
    {
        $mode = $this->net->config->forwarding();
        if ($mode === 'none') {
            $this->forwarding($this->net->velocity() ? 'modern' : 'legacy');

            return;
        }
        $this->tie($this->mine($name), $mode, $mode === 'legacy' ? '' : $this->net->makeSecret());
    }

    /** The secret of the proxy lies in the files of each server behind it. Whoever is about to put it there is told. */
    private function tie(Server $server, string $mode, string $secret): void
    {
        $behind = Behind::of($this->net->draft, $server);
        if ($mode === 'modern' && ! hash_equals($secret, $behind->secret()) && ! array_any($this->notes, fn (array $note): bool => $note['word'] === 'secret' && $note['name'] === $server->name)) {
            $this->notes[] = ['word' => 'secret', 'name' => $server->name, 'count' => Mine::readers($this->user, $server)];
        }
        $behind->link($mode, $secret, $this->net->config->online());
    }

    /** A new secret, for when the old one went to somebody it should not have. */
    private function renew(): void
    {
        if ($this->net->config->forwarding() !== 'modern') {
            throw new Refused('only_velocity');
        }
        $this->net->renewSecret();
        $this->forwarding('modern');
    }

    /** Takes out names nobody answers to. */
    private function clean(): void
    {
        $config = $this->net->config;
        $names = array_map(strval(...), array_keys($config->servers()));
        $order = array_values(array_unique(array_intersect($config->order(), $names)));
        $config->putOrder($order === [] ? array_slice($names, 0, 1) : $order);
        $config->putHosts(array_filter(array_map(fn (array $all): array => array_values(array_intersect($all, $names)), $config->hosts())));
    }

    private function mine(string $name): Server
    {
        $server = $this->net->server($name);
        if ($server === null || ! Mine::writes($this->user, $server)) {
            throw new Refused('locked', ['name' => $name]);
        }

        return $server;
    }

    /** Proxies do not tell upper and lower case apart. */
    private function free(string $name): void
    {
        foreach ($this->net->config->servers() as $old => $_) {
            if (strcasecmp((string) $old, $name) === 0) {
                throw new Refused('name_taken', ['name' => (string) $old]);
            }
        }
    }
}
