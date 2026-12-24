<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\FilesClient;

/**
 * The files of one server, through its node. The node answers a question about a file or folder that is not there with an error and logs it,
 * so this looks into the folder above first.
 */
final class ServerFiles
{
    private const int LARGEST = 1_000_000;

    private readonly FilesClient $files;

    /** @var array<string, list<string>> */
    private array $seen = [];

    public function __construct(private readonly Server $server, ?FilesClient $files = null)
    {
        $this->files = $files ?? Daemon::server($server)->files();
    }

    /** @return list<string> the names in a folder; empty when it is not there */
    public function in(string $folder): array
    {
        $folder = '/'.trim($folder, '/');

        return $this->seen[$folder] ??= $folder === '/' || $this->has($folder) ? $this->list($folder) : [];
    }

    public function has(string $path): bool
    {
        $path = '/'.trim($path, '/');

        return in_array(basename($path), $this->in(dirname($path)), true);
    }

    public function text(string $path): ?string
    {
        if (! $this->has($path)) {
            return null;
        }
        try {
            return $this->files->getContent($path, self::LARGEST);
        } catch (DaemonConnectionException $problem) {
            return self::missing($problem) ? null : throw $problem;
        }
    }

    public function write(string $path, string $content): void
    {
        $this->files->putContent($path, $content);
        $this->seen = [];
    }

    public function remove(string ...$paths): void
    {
        $this->files->deleteFiles('/', array_values($paths));
        $this->seen = [];
    }

    /** @return list<string> */
    private function list(string $folder): array
    {
        try {
            $names = [];
            Listing::each($this->server, $folder, function (array $file) use (&$names): void {
                $names[] = $file['name'];
            });

            return $names;
        } catch (DaemonConnectionException $problem) {
            return self::missing($problem) ? [] : throw $problem;
        }
    }

    /** It went away between the look and the question. */
    private static function missing(DaemonConnectionException $problem): bool
    {
        return in_array($problem->getStatusCode(), [400, 404], true);
    }
}
