<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Support\Collection;
use Network\Config\Bungee;
use Network\Config\ProxyConfig;
use Network\Config\Velocity;
use Pterodactyl\Models\Server;

/** One proxy with everything behind it, as its files say. */
final class Net
{
    private ?string $secret = null;

    /** The random secret that was made for this preview or change, when one is asked for. */
    public ?string $renewal = null;

    /** @param Collection<int, Server> $mine */
    private function __construct(
        public readonly Draft $draft,
        public readonly Server $proxy,
        public readonly Reach $reach,
        public readonly Collection $mine,
        public readonly ProxyConfig $config,
        private readonly string $file,
    ) {}

    /** @param Collection<int, Server> $mine */
    public static function load(Draft $draft, Server $proxy, Reach $reach, Collection $mine): ?self
    {
        $here = $draft->in($proxy, '/');
        foreach ([Velocity::FILE => Velocity::class, Bungee::FILE => Bungee::class] as $file => $class) {
            if (in_array($file, $here, true)) {
                return new self($draft, $proxy, $reach, $mine->where('id', '!=', $proxy->id)->values(), new $class((string) $draft->read($proxy, $file)), $file);
            }
        }

        return null;
    }

    public function velocity(): bool
    {
        return $this->config instanceof Velocity;
    }

    /** @return array<string, Server|null> name in the network => the server, when the person knows it */
    public function known(): array
    {
        return array_map(fn (string $address): ?Server => $this->mine->first(fn (Server $server): bool => $this->reach->leads($address, $this->proxy, $server))
            ?? $this->mine->first(fn (Server $server): bool => Reach::names($address, $server)), $this->config->servers());
    }

    public function server(string $name): ?Server
    {
        return $this->known()[$name] ?? null;
    }

    public function isExample(string $name): bool
    {
        return $this->config->isExample($name) && $this->server($name) === null;
    }

    public function secret(): string
    {
        if ($this->secret === null) {
            $this->secret = '';
            if ($this->config instanceof Velocity) {
                $file = $this->secretFile();
                $this->secret = $file === null ? $this->config->secret() : trim((string) $this->draft->read($this->proxy, $file));
            }
            $this->draft->hide($this->secret);
        }

        return $this->secret;
    }

    /**
     * A proxy that never started has no secret yet. The same proxy gets the same one until it is written, so that a
     * preview and the change agree. Only for that first time: a renewal is always random, see renewSecret().
     */
    public function makeSecret(): string
    {
        if ($this->secret() !== '' || ! $this->config instanceof Velocity) {
            return $this->secret;
        }
        $this->secret = substr(hash_hmac('sha256', $this->proxy->uuid.$this->draft->read($this->proxy, $this->file), config()->string('app.key')), 0, 32);
        $this->draft->hide($this->secret);
        $file = $this->secretFile();
        $file === null ? $this->config->putSecret($this->secret) : $this->draft->write($this->proxy, $file, $this->secret);

        return $this->secret;
    }

    public function renewSecret(): void
    {
        $this->secret(); // The old one is read first, so that it is never shown either.
        $this->secret = $this->renewal ?? throw new Refused('look_again', status: 409);
        $this->draft->hide($this->secret);
        $this->draft->renewed = true;
        $file = $this->secretFile();
        $file === null ? $this->config->putSecret($this->secret) : $this->draft->write($this->proxy, $file, $this->secret);
    }

    public function save(): void
    {
        $this->draft->write($this->proxy, $this->file, $this->config->text());
    }

    private function secretFile(): ?string
    {
        $file = $this->config instanceof Velocity ? $this->config->secretFile() : null;
        if ($file !== null && (str_starts_with($file, '/') || str_contains($file, '\\') || in_array('..', explode('/', $file), true))) {
            throw new Refused('secret_elsewhere');
        }

        return $file;
    }
}
