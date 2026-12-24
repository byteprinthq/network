<?php

declare(strict_types=1);

namespace Network\Config;

/** BungeeCord and Waterfall. They write their file anew at every start, so there are no comments to keep. */
final class Bungee implements ProxyConfig
{
    public const string FILE = 'config.yml';

    private readonly Yaml $file;

    public function __construct(string $text)
    {
        $this->file = new Yaml($text);
    }

    public function text(): string
    {
        return $this->file->text();
    }

    public function servers(): array
    {
        $all = [];
        foreach ((array) $this->file->get(['servers']) as $name => $server) {
            $all[(string) $name] = (string) (is_array($server) ? $server['address'] ?? '' : '');
        }

        return $all;
    }

    public function isExample(string $name): bool
    {
        $server = $this->file->get(['servers', $name]);

        // Eggs put the address of the node in place of "localhost".
        return $name === 'lobby' && is_array($server) && str_ends_with((string) ($server['address'] ?? ''), ':25565')
            && preg_match('/^&1Just another \w+ - Forced Host$/', (string) ($server['motd'] ?? '')) === 1;
    }

    public function order(): array
    {
        return array_values(array_map(strval(...), (array) $this->file->get(['listeners', 0, 'priorities'])));
    }

    public function hosts(): array
    {
        $hosts = array_map(fn (mixed $name): array => [(string) $name], (array) $this->file->get(['listeners', 0, 'forced_hosts']));
        // An example again, and its server is not even in the file.
        if (($hosts['pvp.md-5.net'] ?? null) === ['pvp'] && ! isset($this->servers()['pvp'])) {
            unset($hosts['pvp.md-5.net']);
        }

        return $hosts;
    }

    public function forwarding(): string
    {
        return $this->file->get(['ip_forward']) === true ? 'legacy' : 'none';
    }

    public function online(): bool
    {
        return $this->file->get(['online_mode']) !== false;
    }

    public function settings(): array
    {
        return [
            'motd' => (string) $this->file->get(['listeners', 0, 'motd']),
            'max' => (int) $this->file->get(['listeners', 0, 'max_players']),
            'announce' => null,
            'log' => $this->file->get(['log_commands']) === true,
        ];
    }

    public function putServer(string $name, string $address): void
    {
        $old = $this->file->get(['servers', $name]);
        if (is_array($old)) {
            $this->file->set(['servers', $name, 'address'], $address);

            return;
        }
        $this->file->set(['servers'], (array) $this->file->get(['servers']) + [$name => ['motd' => $name, 'address' => $address, 'restricted' => false]]);
    }

    public function dropServer(string $name): void
    {
        $this->file->remove(['servers', $name]);
    }

    public function renameServer(string $name, string $to): void
    {
        $all = [];
        foreach ((array) $this->file->get(['servers']) as $key => $server) {
            $all[(string) $key === $name ? $to : $key] = $server;
        }
        $this->file->set(['servers'], $all);
    }

    public function putOrder(array $names): void
    {
        $this->file->set(['listeners', 0, 'priorities'], $names);
    }

    public function putHosts(array $hosts): void
    {
        $this->file->set(['listeners', 0, 'forced_hosts'], array_map(fn (array $names): string => $names[0], array_filter($hosts)));
    }

    public function putForwarding(string $mode): void
    {
        $this->file->set(['ip_forward'], $mode !== 'none');
    }

    public function putSettings(array $settings): void
    {
        foreach (['motd' => ['listeners', 0, 'motd'], 'max' => ['listeners', 0, 'max_players'], 'online' => ['online_mode'], 'log' => ['log_commands']] as $key => $path) {
            if (isset($settings[$key])) {
                $this->file->set($path, $settings[$key]);
            }
        }
    }
}
