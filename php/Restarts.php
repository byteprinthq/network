<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionJobProgress;

/** Which servers still run with the old settings, and the work of starting them again one after the other. */
final readonly class Restarts
{
    private const array RIGHTS = ['start' => 'control.start', 'restart' => 'control.restart', 'stop' => 'control.stop', 'reload' => 'control.console'];

    public function __construct(private ExtensionJobProgress $progress) {}

    public static function may(User $user, Server $server, string $how): bool
    {
        return isset(self::RIGHTS[$how]) && $user->can(self::RIGHTS[$how], $server);
    }

    /**
     * @param  Collection<int, Server>  $servers  the servers the person knows, the proxy among them
     * @return list<array{uuid: string, name: string, how: string, proxy: bool}> servers first, the proxy last
     */
    public function waiting(Server $proxy, Collection $servers): array
    {
        $needs = [];
        foreach (Change::query()->where('server_id', $proxy->id)->where('created_at', '>', now()->subDays(60))->latest('id')->limit(50)->get() as $change) {
            foreach ($change->needs as $uuid => $how) {
                if (($change->met[$uuid] ?? 0) === 0) {
                    $needs[$uuid][] = ['how' => $how, 'at' => $change->created_at->getTimestamp()];
                }
            }
        }
        $waiting = [];
        foreach ($servers->whereIn('uuid', array_keys($needs)) as $server) {
            $started = self::startedAt($server);
            // A server that is off reads its settings when it starts.
            $open = $started === null ? [] : array_filter($needs[$server->uuid], fn (array $need): bool => $need['at'] > $started);
            if ($open !== []) {
                $waiting[] = ['uuid' => $server->uuid, 'name' => $server->name, 'how' => in_array('restart', array_column($open, 'how'), true) ? 'restart' : 'reload', 'proxy' => $server->id === $proxy->id];
            }
        }
        usort($waiting, fn (array $a, array $b): int => $a['proxy'] <=> $b['proxy']);

        return $waiting;
    }

    /** @param non-empty-list<array{uuid: string, how: string}> $todo */
    public function start(Server $proxy, User $user, array $todo): string
    {
        $lock = Cache::lock("network:start:$proxy->id", 10);
        if (! $lock->get()) {
            throw new Refused('busy');
        }
        try {
            if ($this->running($proxy) !== null) {
                throw new Refused('busy');
            }
            $job = $this->progress->begin('network', $user, $proxy, 'ext.network.view');
            Cache::put("network:job:$proxy->id", $job->id, 7200);
            Work::dispatch($job->id, $proxy->id, $user->id, $todo, 0, null);

            return $job->id;
        } finally {
            $lock->release();
        }
    }

    public function running(Server $proxy): ?string
    {
        $id = Cache::get("network:job:$proxy->id");
        $job = is_string($id) ? $this->progress->find('network', $id) : null;

        // A worker that died half way must not keep the page busy for good.
        return $job?->status === 'running' && now()->diffInMinutes($job->updatedAt, true) < 10 ? $job->id : null;
    }

    public static function met(Server $proxy, string $uuid): void
    {
        foreach (Change::query()->where('server_id', $proxy->id)->latest('id')->limit(50)->get() as $change) {
            if (isset($change->needs[$uuid])) {
                $change->update(['met' => [...($change->met ?? []), $uuid => time()]]);
            }
        }
    }

    /** Null when it does not run. */
    public static function startedAt(Server $server): ?int
    {
        try {
            $now = json_decode((string) json_encode(Daemon::server($server)->details()), true);
        } catch (DaemonConnectionException) {
            return null;
        }

        return in_array($now['state'] ?? 'offline', ['running', 'starting'], true) ? time() - intdiv((int) ($now['utilization']['uptime'] ?? 0), 1000) : null;
    }
}
