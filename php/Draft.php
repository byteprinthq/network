<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Models\Server;

/** The files a change touches, read once and changed only here. Nothing is written before somebody has seen it. */
final class Draft
{
    private const string DOTS = '••••••••';

    /** @var array<string, array{server: Server, path: string, was: string|null, now: string|null}> */
    private array $files = [];

    /** @var array<string, ServerFiles> */
    private array $disks = [];

    /** A new secret is among the changes. */
    public bool $renewed = false;

    /** @var list<string> never shown */
    private array $secrets = [];

    public function read(Server $server, string $path): ?string
    {
        $key = "$server->uuid/$path";
        if (! isset($this->files[$key])) {
            $text = $this->disk($server)->text($path);
            if ($text !== null && ! mb_check_encoding($text, 'UTF-8')) {
                throw new Refused('unreadable', ['line' => '1']);
            }
            $this->files[$key] = ['server' => $server, 'path' => $path, 'was' => $text, 'now' => $text];
        }

        return $this->files[$key]['now'];
    }

    public function write(Server $server, string $path, string $text): void
    {
        $this->read($server, $path);
        $this->files["$server->uuid/$path"]['now'] = $text;
    }

    /** @return list<string> */
    public function in(Server $server, string $folder): array
    {
        return $this->disk($server)->in($folder);
    }

    private function disk(Server $server): ServerFiles
    {
        return $this->disks[$server->uuid] ??= new ServerFiles($server);
    }

    public function hide(string $secret): void
    {
        if (strlen($secret) > 3) {
            $this->secrets[] = $secret;
        }
    }

    /** @return list<array{server: Server, path: string, was: string|null, now: string}> */
    public function changed(): array
    {
        return array_values(array_filter($this->files, fn (array $file): bool => $file['now'] !== $file['was'] && $file['now'] !== null));
    }

    /** Stands for exactly this change to exactly these files. */
    public function print(): string
    {
        $all = array_map(fn (array $file): array => [$file['server']->uuid, $file['path'], $file['was'] === null ? null : hash('sha256', $file['was']), hash('sha256', $file['now'])], $this->changed());
        sort($all);

        return hash('sha256', (string) json_encode($all));
    }

    /** @return list<array{server: string, path: string, new: bool, lines: list<array{string, int, string}>}> */
    public function shown(): array
    {
        return array_map(fn (array $file): array => [
            'server' => $file['server']->name,
            'path' => $file['path'],
            'new' => $file['was'] === null,
            'lines' => array_map(fn (array $line): array => [$line[0], $line[1], self::cover(str_replace($this->secrets, self::DOTS, $line[2]))], Difference::between((string) $file['was'], $file['now'])),
        ], $this->changed());
    }

    /** Lines beside a change can hold a secret too: that of another proxy, or the password of the remote console. */
    public static function cover(string $line): string
    {
        return (string) preg_replace('/^(\s*[\w.-]*(?:secret|password|token)\s*[:=]\s*)(?!\s|\'\'|"")\S.*$/i', '$1'.self::DOTS, $line);
    }
}
