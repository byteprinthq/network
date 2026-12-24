<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** Which eggs are proxies and which are servers that can stand behind one. */
final class Roles
{
    public const array ALL = ['proxy', 'server', 'none'];

    /** @var array<int, string> */
    private array $known = [];

    public function __construct(private readonly ExtensionRepository $extensions) {}

    /** @return 'proxy'|'server'|'none' */
    public function of(Server $server): string
    {
        return $this->known[$server->egg_id] ??= $this->find($server->egg);
    }

    private function find(Egg $egg): string
    {
        $said = $this->extensions->settings('network')->fields($egg)->get('role');

        return in_array($said, self::ALL, true) ? $said : self::guess($egg->name, (string) $egg->inherit_config_files, (string) $egg->startup, (array) $egg->inherit_features);
    }

    /**
     * What an egg says about itself, for owners who set nothing.
     *
     * @param  array<array-key, mixed>  $features
     */
    public static function guess(string $name, string $files, string $startup, array $features): string
    {
        if (str_contains($files, 'velocity.toml') || preg_match('/velocity|waterfall|bungee|travertine|flamecord/i', $name) === 1) {
            return 'proxy';
        }

        return str_contains($files, 'server.properties') || (in_array('eula', $features, true) && str_contains($startup, 'java')) ? 'server' : 'none';
    }
}
