<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\User;

/**
 * One time somebody wrote settings.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property list<array{server: string, path: string, back: string|null, sha: string}> $files
 * @property array<string, string> $needs
 * @property array<string, int>|null $met
 * @property array{server: string, old: int, new: int, notes: string|null, place: string}|null $port
 * @property Carbon|null $undone_at
 * @property Carbon $created_at
 * @property-read User|null $user
 */
final class Change extends Model
{
    protected $table = 'network_changes';

    protected $guarded = ['id'];

    protected $casts = ['files' => 'array', 'needs' => 'array', 'met' => 'array', 'port' => 'array', 'undone_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
