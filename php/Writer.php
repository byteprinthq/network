<?php

declare(strict_types=1);

namespace Network;

use Closure;
use Illuminate\Support\Facades\DB;
use Network\Config\Velocity;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Writes a draft, keeps the way back, and takes a change back. */
final class Writer
{
    /** For so long a change can be taken back, and only the last one. */
    public const int DAYS = 30;

    public function __construct(private readonly PrivatePort $ports) {}

    /** @param array{server: string, old: int, new: int, notes: string|null, place: string}|null $port a port that was changed for this */
    public function write(Draft $draft, Server $proxy, User $user, ?array $port = null): Change
    {
        $changed = $draft->changed();
        $files = [];
        foreach ($changed as $file) {
            $files[] = ['server' => $file['server']->uuid, 'path' => $file['path'], 'back' => $file['was'] === null ? null : Back::keep($file['was'], $file['now']), 'sha' => hash('sha256', $file['now'])]
                + ($draft->renewed ? ['renewed' => true] : [])
                + ($file['was'] !== null && str_ends_with($file['path'], '.properties') ? ['settings' => Back::settings($file['was'], $file['now'])] : []);
        }

        return $this->put($changed, fn (): Change => DB::transaction(fn (): Change => $this->remember($proxy, $user, $files, self::needs($proxy, $changed, $port), array_column($changed, 'server'), 'change', $port)));
    }

    /** The files of the last change as they were before it, and the port. Refuses when somebody has changed one of them since. */
    public function undo(Change $change, Server $proxy, User $user, Mine $mine, bool $mayHide): Change
    {
        $servers = $mine->servers($user, $proxy)->push($proxy)->keyBy('uuid');
        $draft = new Draft;
        $back = [];
        foreach ($change->files as $file) {
            $server = $servers[$file['server']] ?? null;
            if ($server === null || ! Mine::writes($user, $server)) {
                throw new Refused('locked', ['name' => $server->name ?? $file['path']]);
            }
            $now = $draft->read($server, $file['path']);
            $same = $now !== null && hash_equals($file['sha'], hash('sha256', $now));
            $reset = ! $same && $now !== null && isset($file['settings']) ? Back::reset($file['settings'], $now) : null;
            if (! $same && $reset === null) {
                throw new Refused('changed_since', ['name' => $server->name, 'file' => $file['path']]);
            }
            $old = $reset ?? ($file['back'] === null ? null : Back::take($file['back'], $now) ?? throw new Refused('no_way_back'));
            $back[] = ['server' => $server, 'path' => $file['path'], 'was' => $now, 'now' => $old];
        }
        $port = $change->port;
        $moved = $port === null ? null : $servers[$port['server']] ?? throw new Refused('locked', ['name' => $port['place']]);
        if ($moved !== null) {
            if (! $mayHide || ! PrivatePort::may($user, $moved)) {
                throw new Refused('no_ports', ['name' => $moved->name], 403);
            }
            $this->ports->back($moved, $port);
        }
        try {
            return $this->put($back, fn (): Change => DB::transaction(function () use ($change, $proxy, $user, $back, $port): Change {
                $change->forceFill(['undone_at' => now()])->save();

                return $this->remember($proxy, $user, [], self::needs($proxy, $back, $port), array_column($back, 'server'), 'undo');
            }));
        } catch (Throwable $problem) {
            if ($moved !== null) {
                rescue(fn () => $this->ports->again($moved, $port));
            }
            throw $problem;
        }
    }

    /**
     * All of them or none, and the note about them: half a change would lock people out, and one nobody knows of could not be undone.
     *
     * @param  list<array{server: Server, path: string, was: string|null, now: string|null}>  $files
     * @param  Closure(): Change  $then
     */
    private function put(array $files, Closure $then): Change
    {
        $set = fn (Server $server, string $path, ?string $text) => $text === null ? (new ServerFiles($server))->remove($path) : (new ServerFiles($server))->write($path, $text);
        $done = [];
        try {
            foreach ($files as $file) {
                $done[] = $file;
                $set($file['server'], $file['path'], $file['now']);
            }

            return $then();
        } catch (Throwable $problem) {
            foreach ($done as $file) {
                rescue(fn () => $set($file['server'], $file['path'], $file['was']));
            }
            throw $problem;
        }
    }

    /**
     * @param  list<array{server: Server, path: string, was: string|null, now: string|null}>  $files
     * @param  array{server: string}|null  $port
     * @return array<string, string>
     */
    private static function needs(Server $proxy, array $files, ?array $port): array
    {
        $needs = [];
        foreach ($files as $file) {
            $uuid = $file['server']->uuid;
            $needs[$uuid] = ($needs[$uuid] ?? '') === 'restart' ? 'restart' : self::need($proxy, $file);
        }

        // Wings only binds another port when the container is made again.
        return $port === null ? $needs : [...$needs, $port['server'] => 'restart'];
    }

    public static function lastOf(Server $proxy): ?Change
    {
        $last = Change::query()->with('user:id,username')->where('server_id', $proxy->id)->latest('id')->first();

        return $last !== null && $last->files !== [] && $last->undone_at === null ? $last : null;
    }

    /** Velocity takes most of its settings over while people play. Everything else is only read at the start. */
    private static function need(Server $proxy, array $file): string
    {
        if ($file['server']->id !== $proxy->id || $file['path'] !== Velocity::FILE || $file['was'] === null || $file['now'] === null) {
            return 'restart';
        }

        return (new Velocity($file['was']))->needsRestart() === (new Velocity($file['now']))->needsRestart() ? 'reload' : 'restart';
    }

    /**
     * @param  list<array{server: string, path: string, back: string|null, sha: string}>  $files
     * @param  array<string, string>  $needs
     * @param  list<Server>  $servers
     * @param  array{server: string, old: int, new: int, notes: string|null, place: string}|null  $port
     */
    private function remember(Server $proxy, User $user, array $files, array $needs, array $servers, string $event, ?array $port = null): Change
    {
        // Only the last change can be taken back, so nothing is kept of the ones before.
        Change::query()->where('server_id', $proxy->id)->update(['files' => '[]', 'port' => null]);
        $change = Change::query()->create(['server_id' => $proxy->id, 'user_id' => $user->id, 'files' => $files, 'needs' => $needs, 'port' => $port]);
        foreach (collect($servers)->unique('id') as $server) {
            Activity::event("server:network.$event")->subject($server)->property(['proxy' => $proxy->name])->log();
        }

        return $change;
    }
}
