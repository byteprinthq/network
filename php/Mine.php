<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Database\Eloquent\Collection;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

/** The servers somebody may connect here. Servers of others are never in it, not even their names. */
final class Mine
{
    /** What the page does with files, so nobody gets more here than in the file manager. */
    public const array FILES = ['file.read', 'file.read-content', 'file.create', 'file.update'];

    private const int MOST = 200;

    /** @var array<string, Collection<int, Server>> */
    private array $known = [];

    public function __construct(private readonly Roles $roles) {}

    /** @return Collection<int, Server> */
    public function servers(User $user, Server $proxy): Collection
    {
        return $this->all($user, $proxy)->filter(fn (Server $server): bool => $this->roles->of($server) === 'server')->values();
    }

    /** @return Collection<int, Server> */
    public function proxies(User $user, Server $server): Collection
    {
        return $this->all($user, $server)->filter(fn (Server $one): bool => $this->roles->of($one) === 'proxy' && $this->looks($user, $one))->values();
    }

    public function looks(User $user, Server $server): bool
    {
        return $user->can('ext.network.view', $server) && $user->can('file.read-content', $server);
    }

    public static function writes(User $user, Server $server): bool
    {
        foreach (self::FILES as $right) {
            if (! $user->can($right, $server)) {
                return false;
            }
        }

        return $server->status === null;
    }

    /** How many others may read its files, or null when that is not for this person to know. */
    public static function readers(User $user, Server $server): ?int
    {
        if (! $user->can('user.read', $server)) {
            return null;
        }

        return $server->subusers()->where('user_id', '!=', $user->id)->get()->filter(fn (Subuser $one): bool => in_array('file.read-content', $one->permissions ?? [], true))->count() + ($server->owner_id === $user->id ? 0 : 1);
    }

    /** @return Collection<int, Server> */
    private function all(User $user, Server $near): Collection
    {
        return $this->known["$user->id/$near->owner_id"] ??= Server::query()
            ->with(['egg', 'allocation', 'node'])
            ->where(function ($query) use ($user, $near): void {
                $query->whereIn('id', $user->accessibleServers()->pluck('id'));
                // An administrator helps somebody: the servers of that person count, not those of everybody.
                if ($user->root_admin) {
                    $query->orWhere('owner_id', $near->owner_id);
                }
            })
            ->whereNotNull('allocation_id')
            ->orderBy('name')
            ->limit(self::MOST)
            ->get();
    }
}
