<?php

declare(strict_types=1);

namespace Network;

use Network\Config\Properties;
use Network\Config\Toml;
use Network\Config\Yaml;
use Pterodactyl\Models\Server;

/** A server behind a proxy: what its files say about who may come in, and how that is changed. */
final readonly class Behind
{
    private const string GAME = 'server.properties';

    private const array BUNGEE = ['proxies', 'bungee-cord', 'enabled'];

    private const string PAPER = 'config/paper-global.yml';

    private const string OLD_PAPER = 'paper.yml';

    private const string SPIGOT = 'spigot.yml';

    private const string FABRIC = 'config/FabricProxy-Lite.toml';

    /** @param 'paper'|'old_paper'|'fabric'|'spigot'|'new'|'other' $kind */
    private function __construct(private Draft $draft, public Server $server, public string $kind) {}

    public static function of(Draft $draft, Server $server): self
    {
        $here = $draft->in($server, '/');
        $config = in_array('config', $here, true) ? $draft->in($server, '/config') : [];

        return new self($draft, $server, match (true) {
            ! in_array(self::GAME, $here, true) => 'new',
            in_array('paper-global.yml', $config, true) => 'paper',
            in_array(self::OLD_PAPER, $here, true) => 'old_paper',
            in_array('FabricProxy-Lite.toml', $config, true) => 'fabric',
            in_array(self::SPIGOT, $here, true) => 'spigot',
            default => 'other',
        });
    }

    /** Whether it can check that somebody really comes from the proxy. */
    public function modern(): bool
    {
        return in_array($this->kind, ['paper', 'old_paper', 'fabric'], true) && ! $this->tooOld();
    }

    public function legacy(): bool
    {
        return in_array($this->kind, ['paper', 'old_paper', 'spigot'], true);
    }

    /** @return 'modern'|'legacy'|'none' */
    public function forwarding(): string
    {
        $modern = match ($this->kind) {
            'paper' => $this->yaml(self::PAPER)->get(['proxies', 'velocity', 'enabled']) === true,
            'old_paper' => $this->yaml(self::OLD_PAPER)->get(['settings', 'velocity-support', 'enabled']) === true,
            'fabric' => $this->secret() !== '',
            default => false,
        };
        if ($modern) {
            return 'modern';
        }

        return $this->legacy() && ($this->moved() ? $this->yaml(self::PAPER)->get(self::BUNGEE) : $this->yaml(self::SPIGOT)->get(['settings', 'bungeecord'])) === true ? 'legacy' : 'none';
    }

    /** Paper 26 has the switch for the BungeeCord way in its own file and writes no spigot.yml any more. */
    private function moved(): bool
    {
        return $this->kind === 'paper' && $this->yaml(self::PAPER)->get(self::BUNGEE) !== null;
    }

    public function secret(): string
    {
        $secret = match ($this->kind) {
            'paper' => $this->yaml(self::PAPER)->get(['proxies', 'velocity', 'secret']),
            'old_paper' => $this->yaml(self::OLD_PAPER)->get(['settings', 'velocity-support', 'secret']),
            'fabric' => (new Toml((string) $this->draft->read($this->server, self::FABRIC)))->get('', 'secret'),
            default => '',
        };
        $secret = is_scalar($secret) ? (string) $secret : '';
        $this->draft->hide($secret);

        return $secret;
    }

    /** Whether it asks Mojang itself who somebody is. Behind a proxy it cannot, the proxy has done it. */
    public function online(): bool
    {
        // A mod for this keeps the setting as it is and still lets the proxy in.
        return $this->kind !== 'fabric' && strtolower((string) Properties::get((string) $this->draft->read($this->server, self::GAME), 'online-mode')) !== 'false';
    }

    /** The Minecraft version, as far as Paper wrote it down. */
    public function version(): ?string
    {
        if (! in_array('version_history.json', $this->draft->in($this->server, '/'), true)) {
            return null;
        }
        $text = (string) $this->draft->read($this->server, 'version_history.json');

        return preg_match('/"currentVersion"\s*:\s*"([^"]+)"/', $text, $found) === 1 ? self::versionIn($found[1]) : null;
    }

    /** "git-Paper-794 (MC: 1.20.1)", "26.4.1-12-abc (MC: 26.4.1)", "Paper 1.21.4", "26.4.1" */
    public static function versionIn(string $text): ?string
    {
        return preg_match('/MC: (\d+\.\d+(?:\.\d+)?)/', $text, $found) === 1 || preg_match('/^(?:[A-Za-z][\w-]* )?(\d+\.\d+(?:\.\d+)?)(?:\D|$)/', $text, $found) === 1 ? $found[1] : null;
    }

    private function tooOld(): bool
    {
        $version = $this->version();

        return $version !== null && version_compare($version, '1.13', '<');
    }

    public function link(string $mode, string $secret, bool $online): void
    {
        if ($this->kind === 'new') {
            throw new Refused('never_started', ['name' => $this->server->name]);
        }
        if ($mode === 'modern' && ! $this->modern()) {
            throw new Refused($this->tooOld() ? 'too_old' : ($this->kind === 'spigot' ? 'needs_paper' : 'needs_mod'), ['name' => $this->server->name]);
        }
        if ($mode !== 'modern' && ! $this->legacy()) {
            throw new Refused('needs_spigot', ['name' => $this->server->name]);
        }
        $this->modernTo($mode === 'modern', $secret, $online);
        $this->legacyTo($mode !== 'modern', $online);
        if ($this->kind !== 'fabric') {
            $this->onlineTo(false);
        }
    }

    /** People join it directly again, and Mojang is asked who they are. */
    public function free(): void
    {
        $this->modernTo(false, '', true);
        $this->legacyTo(false, true);
        if ($this->kind !== 'fabric') {
            $this->onlineTo(true);
        }
    }

    private function modernTo(bool $on, string $secret, bool $online): void
    {
        [$file, $path] = match ($this->kind) {
            'paper' => [self::PAPER, ['proxies', 'velocity']],
            'old_paper' => [self::OLD_PAPER, ['settings', 'velocity-support']],
            default => ['', []],
        };
        if ($file !== '') {
            $yaml = $this->yaml($file);
            if ($on || $yaml->get([...$path, 'enabled']) === true) {
                $yaml->set([...$path, 'enabled'], $on);
            }
            if ($on) {
                $yaml->set([...$path, 'online-mode'], $online);
                $yaml->set([...$path, 'secret'], $secret);
            }
            $this->draft->write($this->server, $file, $yaml->text());
        } elseif ($this->kind === 'fabric' && $on) {
            $toml = new Toml((string) $this->draft->read($this->server, self::FABRIC));
            $toml->set('', 'secret', $secret);
            $this->draft->write($this->server, self::FABRIC, $toml->text());
        }
    }

    private function legacyTo(bool $on, bool $online): void
    {
        if ($this->moved()) {
            $yaml = $this->yaml(self::PAPER);
            if ($on || $yaml->get(self::BUNGEE) === true) {
                $yaml->set(self::BUNGEE, $on);
                if ($on) {
                    $yaml->set(['proxies', 'bungee-cord', 'online-mode'], $online);
                }
                $this->draft->write($this->server, self::PAPER, $yaml->text());
            }
        }
        if (! $this->legacy() || ! in_array(self::SPIGOT, $this->draft->in($this->server, '/'), true)) {
            return;
        }
        $yaml = $this->yaml(self::SPIGOT);
        if ($on || $yaml->get(['settings', 'bungeecord']) === true) {
            $yaml->set(['settings', 'bungeecord'], $on);
            $this->draft->write($this->server, self::SPIGOT, $yaml->text());
        }
    }

    private function onlineTo(bool $on): void
    {
        $this->draft->write($this->server, self::GAME, Properties::set((string) $this->draft->read($this->server, self::GAME), 'online-mode', $on ? 'true' : 'false'));
    }

    private function yaml(string $file): Yaml
    {
        return new Yaml((string) $this->draft->read($this->server, $file));
    }
}
