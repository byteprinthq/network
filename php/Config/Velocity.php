<?php

declare(strict_types=1);

namespace Network\Config;

final class Velocity implements ProxyConfig
{
    public const string FILE = 'velocity.toml';

    private const array EXAMPLES = ['lobby' => '127.0.0.1:30066', 'factions' => '127.0.0.1:30067', 'minigames' => '127.0.0.1:30068'];

    private readonly Toml $file;

    public function __construct(string $text)
    {
        $this->file = new Toml($text);
    }

    public function text(): string
    {
        return $this->file->text();
    }

    public function servers(): array
    {
        return array_filter(array_diff_key($this->file->all('servers'), ['try' => 0]), is_string(...));
    }

    public function isExample(string $name): bool
    {
        return (self::EXAMPLES[$name] ?? null) === ($this->servers()[$name] ?? '');
    }

    public function order(): array
    {
        return self::names($this->file->get('servers', 'try'));
    }

    public function hosts(): array
    {
        return array_map(self::names(...), $this->file->all('forced-hosts'));
    }

    public function forwarding(): string
    {
        $mode = strtolower((string) $this->file->get('', 'player-info-forwarding-mode'));

        return in_array($mode, ['legacy', 'bungeeguard', 'modern'], true) ? $mode : 'none';
    }

    public function online(): bool
    {
        return $this->file->get('', 'online-mode') !== false;
    }

    /** Where the secret is kept. Null: an old file that holds it itself. */
    public function secretFile(): ?string
    {
        $file = $this->file->get('', 'forwarding-secret-file');

        return is_string($file) && $file !== '' ? $file : ($this->file->get('', 'forwarding-secret') === null ? 'forwarding.secret' : null);
    }

    public function secret(): string
    {
        return (string) $this->file->get('', 'forwarding-secret');
    }

    public function putSecret(string $secret): void
    {
        $this->file->set('', 'forwarding-secret', $secret);
    }

    public function settings(): array
    {
        return [
            'motd' => (string) $this->file->get('', 'motd'),
            'max' => (int) ($this->file->get('', 'show-max-players') ?? 500),
            'announce' => $this->file->get('advanced', 'announce-proxy-commands') !== false,
            'log' => $this->file->get('advanced', 'log-command-executions') === true,
        ];
    }

    public function putServer(string $name, string $address): void
    {
        $this->file->set('servers', $name, $address);
    }

    public function dropServer(string $name): void
    {
        $this->file->remove('servers', $name);
    }

    public function renameServer(string $name, string $to): void
    {
        $this->file->rename('servers', $name, $to);
    }

    public function putOrder(array $names): void
    {
        $this->file->set('servers', 'try', $names);
    }

    public function putHosts(array $hosts): void
    {
        foreach ($this->hosts() as $host => $_) {
            if (! isset($hosts[$host])) {
                $this->file->remove('forced-hosts', (string) $host);
            }
        }
        foreach ($hosts as $host => $names) {
            $this->file->set('forced-hosts', (string) $host, $names);
        }
    }

    public function putForwarding(string $mode): void
    {
        $this->file->set('', 'player-info-forwarding-mode', $mode);
    }

    /** The port it listens on. A server whose software became Velocity still has the one Velocity writes by itself. */
    public function listens(): ?int
    {
        return preg_match('/:(\d+)$/', (string) $this->file->get('', 'bind'), $found) === 1 ? (int) $found[1] : null;
    }

    public function putSettings(array $settings): void
    {
        if (isset($settings['bind'])) {
            $this->file->set('', 'bind', '0.0.0.0:'.(int) $settings['bind']);
        }
        foreach (['motd' => ['', 'motd'], 'max' => ['', 'show-max-players'], 'online' => ['', 'online-mode'], 'announce' => ['advanced', 'announce-proxy-commands'], 'log' => ['advanced', 'log-command-executions']] as $key => [$table, $name]) {
            if (isset($settings[$key])) {
                $this->file->set($table, $name, $settings[$key]);
            }
        }
    }

    /** What `velocity reload` does not take over. Two files that agree in this need no restart. @return list<mixed> */
    public function needsRestart(): array
    {
        return [$this->forwarding(), $this->online(), $this->file->get('', 'bind'), $this->secretFile()];
    }

    /** @return list<string> */
    private static function names(mixed $names): array
    {
        return array_values(array_filter((array) ($names ?? []), is_string(...)));
    }
}
