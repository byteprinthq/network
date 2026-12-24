<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/** Once a day. The way back from a change can hold an old secret, so it goes after a month even when nobody changes anything any more. */
#[AsCommand('network:tidy')]
final class TidyCommand extends Command
{
    protected $signature = 'network:tidy';

    protected $description = 'Forget how to undo changes that are older than a month.';

    public function handle(): int
    {
        Change::query()->where('created_at', '<', now()->subDays(Writer::DAYS))->update(['files' => '[]', 'port' => null]);
        Change::query()->where('created_at', '<', now()->subDays(3 * Writer::DAYS))->delete();

        return self::SUCCESS;
    }
}
