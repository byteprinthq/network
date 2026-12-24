<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Contracts\Servers\ReadsServerLogs;
use Pterodactyl\Contracts\Servers\SendsServerCommands;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionJobProgress;
use Throwable;

/** One look at one server. The next one follows after a few seconds, so no worker waits for a slow start. */
final class Work implements ShouldQueue
{
    use Dispatchable;

    private const int PATIENCE = 420;

    public int $tries = 1;

    public int $timeout = 60;

    public string $queue = 'standard';

    public mixed $delay = null;

    /** @param list<array{uuid: string, how: string}> $todo */
    public function __construct(private readonly string $job, private readonly int $proxy, private readonly int $user, private readonly array $todo, private readonly int $place, private readonly ?int $since, private readonly string $before = '') {}

    public function handle(ExtensionJobProgress $progress, SendsServerPower $power, SendsServerCommands $commands, ReadsServerLogs $logs): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        if ($progress->find('network', $this->job)?->status !== 'running') {
            return;
        }
        $proxy = Server::query()->find($this->proxy);
        $one = $this->todo[$this->place];
        $server = Server::query()->where('uuid', $one['uuid'])->first();
        if ($proxy === null || $server === null) {
            $this->tell($progress, '', 'failed');

            return;
        }
        try {
            if ($this->since === null) {
                // A long time can lie between the press and this server. The right may be gone by now.
                $user = User::query()->find($this->user);
                if ($user === null || ! $user->can('ext.network.change', $proxy) || ! Restarts::may($user, $server, $one['how'])) {
                    $this->tell($progress, $server->name, 'failed', 'right');

                    return;
                }
                $this->tell($progress, $server->name);
                $before = '';
                if ($one['how'] === 'reload') {
                    $before = (string) collect($logs->read($server))->last();
                    $commands->send($server, 'velocity reload');
                } else {
                    $power->send($server, $one['how']);
                    Activity::event($one['how'] === 'stop' ? 'server:network.stop' : 'server:network.restart')->actor($user)->subject($server)->property(['proxy' => $proxy->name])->log();
                }
                $this->next($this->place, time(), $before);

                return;
            }
            if (match ($one['how']) { 'reload' => $this->reloaded($logs, $server), 'stop' => $this->stopped($server), default => $this->started($server) }) {
                if ($one['how'] === 'reload') {
                    Restarts::met($proxy, $server->uuid);
                }
                if (isset($this->todo[$this->place + 1])) {
                    $this->next($this->place + 1, null);
                } else {
                    $this->tell($progress, '', 'completed');
                }

                return;
            }
            if (time() - $this->since > ($one['how'] === 'reload' ? 20 : self::PATIENCE)) {
                $this->tell($progress, $server->name, 'failed');

                return;
            }
            // Shows that somebody still looks after it.
            $this->tell($progress, $server->name);
            $this->next($this->place, $this->since, $this->before);
        } catch (Throwable $problem) {
            report($problem);
            $this->tell($progress, $server->name, 'failed');
        }
    }

    private function next(int $place, ?int $since, string $before = ''): void
    {
        $job = new self($this->job, $this->proxy, $this->user, $this->todo, $place, $since, $before);
        $job->delay = $since === null ? null : 2;
        dispatch($job);
    }

    /** Running, and only since we asked for it. */
    private function started(Server $server): bool
    {
        $now = json_decode((string) json_encode(Daemon::server($server)->details()), true);

        return ($now['state'] ?? '') === 'running' && intdiv((int) ($now['utilization']['uptime'] ?? 0), 1000) <= time() - $this->since + 1;
    }

    private function stopped(Server $server): bool
    {
        return (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '') === 'offline';
    }

    private function reloaded(ReadsServerLogs $logs, Server $server): bool
    {
        $lines = $logs->read($server);
        // Only what the console said after the command counts.
        $from = $this->before === '' ? false : array_search($this->before, array_reverse($lines, true), true);

        return array_any($from === false ? $lines : array_slice($lines, $from + 1), fn (string $line): bool => str_contains($line, 'configuration successfully reloaded'));
    }

    /** @param 'running'|'completed'|'failed' $status */
    private function tell(ExtensionJobProgress $progress, string $name, string $status = 'running', string $why = ''): void
    {
        $progress->update('network', $this->job, (int) (100 * $this->place / count($this->todo)), (string) json_encode(['name' => $name, 'how' => $this->todo[$this->place]['how'], 'why' => $why, 'done' => $this->place, 'of' => count($this->todo)]), $status);
    }
}
