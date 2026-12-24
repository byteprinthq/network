<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Contracts\Servers\UpdatesServerBuild;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Gives a server a port on 127.0.0.1 instead of its public one. Wings binds it inside the node, where only the proxy finds it. */
final readonly class PrivatePort
{
    public function __construct(private UpdatesServerBuild $build) {}

    public static function free(Server $server): ?Allocation
    {
        return Allocation::query()->where('node_id', $server->node_id)->whereNull('server_id')->where('ip', '127.0.0.1')->orderBy('port')->first();
    }

    public static function may(User $user, Server $server): bool
    {
        return $user->can('allocation.create', $server) && $user->can('allocation.update', $server) && $user->can('allocation.delete', $server);
    }

    /** @return array{server: string, old: int, new: int, notes: string|null, place: string} what it takes to go back */
    public function take(Server $server): array
    {
        $free = self::free($server) ?? throw new Refused('no_private_port');
        $was = ['server' => $server->uuid, 'old' => (int) $server->allocation_id, 'new' => $free->id, 'notes' => $server->allocation?->notes, 'place' => Reach::typed($server)];
        $this->swap($server, $was['old'], $was['new'], null);

        return $was;
    }

    /** @param array{server: string, old: int, new: int, notes: string|null, place: string} $was */
    public function check(Server $server, array $was): void
    {
        if ((int) $server->allocation_id !== $was['new']) {
            throw new Refused('port_moved', ['name' => $server->name]);
        }
        if (! Allocation::query()->whereKey($was['old'])->where('node_id', $server->node_id)->whereNull('server_id')->exists()) {
            throw new Refused('port_gone', ['name' => $server->name, 'address' => $was['place']]);
        }
    }

    /** @param array{server: string, old: int, new: int, notes: string|null, place: string} $was */
    public function back(Server $server, array $was): void
    {
        $server->refresh();
        $this->check($server, $was);
        $this->swap($server, $was['new'], $was['old'], $was['notes']);
    }

    /** @param array{server: string, old: int, new: int, notes: string|null, place: string} $was */
    public function again(Server $server, array $was): void
    {
        $this->swap($server->refresh(), $was['old'], $was['new'], null);
    }

    private function swap(Server $server, int $from, int $to, ?string $notes): void
    {
        // The action looks once more whether the port is free, in one step with taking it, and tells the node.
        $this->build->update($server, [
            'allocation_id' => $to,
            'add_allocations' => [$to],
            'remove_allocations' => [$from],
            // Limits that are left out would be cleared.
            'database_limit' => $server->database_limit,
            'allocation_limit' => $server->allocation_limit,
            'backup_limit' => $server->backup_limit,
        ]);
        if ($notes !== null) {
            Allocation::query()->whereKey($to)->where('server_id', $server->id)->update(['notes' => $notes]);
        }
        $server->unsetRelation('allocation');
    }
}
