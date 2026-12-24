<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Support\Collection;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Looks for everything that keeps people out, or lets the wrong ones in. */
final class Checks
{
    /** @var list<array{word: string, level: 'danger'|'wrong'|'note', name: string, names: array<string, string>, repair: array<string, mixed>|null}> */
    private array $found = [];

    public function __construct(private readonly Net $net, private readonly User $user, private readonly bool $private) {}

    /**
     * @param  array<string, string>  $states  uuid => state
     * @param  array<string, array{online: int, max: int, version: string, protocol: int}>  $pings  uuid => answer
     * @param  Collection<int, Server>  $others  other proxies of the person
     * @return list<array{word: string, level: 'danger'|'wrong'|'note', name: string, names: array<string, string>, repair: array<string, mixed>|null}>
     */
    public function all(array $states, array $pings, Collection $others): array
    {
        $config = $this->net->config;
        $known = array_filter($this->net->known(), fn (?Server $server, string|int $name): bool => ! $this->net->isExample((string) $name), ARRAY_FILTER_USE_BOTH);
        $mode = $config->forwarding();
        $listens = $config instanceof Config\Velocity ? $config->listens() : null;
        $ports = $this->net->proxy->allocations->pluck('port')->map(fn ($port): int => (int) $port)->all();
        if ($listens !== null && $ports !== [] && ! in_array($listens, $ports, true)) {
            $this->say('wrong', 'listens_elsewhere', names: ['port' => (string) $listens, 'address' => Reach::typed($this->net->proxy)], repair: ['steps' => [['do' => 'settings', 'bind' => true]]]);
        }
        if (! $config->online()) {
            $this->say('danger', 'proxy_offline', repair: ['steps' => [['do' => 'settings', 'online' => true]]]);
        }
        if ($mode === 'none' && $known !== []) {
            $this->say('wrong', 'no_forwarding', repair: ['steps' => [['do' => 'forwarding', 'mode' => $this->net->velocity() ? 'modern' : 'legacy']]]);
        }
        $this->names($known);
        // Waterfall writes this file of its own beside config.yml. PaperMC has stopped working on it.
        if (! $this->net->velocity() && in_array('waterfall.yml', $this->net->draft->in($this->net->proxy, '/'), true)) {
            $this->say('note', 'waterfall');
        }
        if (($jar = Program::webPage($this->net->proxy)) !== null) {
            $this->say('wrong', Program::canChoose() ? 'web_page' : 'web_page_alone', names: ['file' => $jar]);
        }

        $versions = $open = [];
        $safer = $this->net->velocity();
        foreach ($known as $name => $server) {
            $name = (string) $name;
            if ($server === null) {
                $address = $config->servers()[$name];
                if (Reach::loops(Reach::parts($address)[0])) {
                    $this->say('wrong', 'points_to_itself', $name, ['address' => $address]);
                }

                continue;
            }
            if (! $this->net->reach->leads($config->servers()[$name], $this->net->proxy, $server)) {
                $this->say('wrong', 'address', $name, repair: ['steps' => [['do' => 'address', 'name' => $name]]]);
            }
            if (! Mine::writes($this->user, $server)) {
                continue;
            }
            $behind = Behind::of($this->net->draft, $server);
            if ($behind->kind === 'new') {
                $this->say('note', 'never_started', $name);

                continue;
            }
            $version = Behind::versionIn($pings[$server->uuid]['version'] ?? '') ?? $behind->version();
            if ($version !== null) {
                $versions[$name] = $version;
            }
            $verified = $this->behind($behind, $name, $mode);
            if (! $verified && ! $behind->online() && ! Reach::closed($server)) {
                $open[$name] = $server;
            }
            $safer = $safer && $behind->modern();
        }
        foreach ($open as $name => $server) {
            $this->open($name, $server, $mode, $safer);
        }
        $this->versions($versions, $pings[$this->net->proxy->uuid]['version'] ?? '');
        $this->first($states, $known);
        $this->others($known, $others);
        $weight = fn (array $one): int => (int) array_search($one['level'], ['danger', 'wrong', 'note'], true);
        usort($this->found, fn (array $a, array $b): int => $weight($a) <=> $weight($b));

        // One repair often mends several things. Then only the most serious of them is told.
        return array_values(array_filter($this->found, fn (array $one): bool => $one['repair'] === null
            || ! array_any($this->found, fn (array $other): bool => $other['repair'] === $one['repair'] && $weight($other) < $weight($one))));
    }

    /** @return bool whether the server itself turns away everybody who does not come from the proxy */
    private function behind(Behind $behind, string $name, string $mode): bool
    {
        $has = $behind->forwarding();
        $link = ['steps' => [['do' => 'link', 'name' => $name]]];
        $word = match (true) {
            $mode === 'none' => null,
            $mode === 'modern' && ! $behind->modern() => $behind->kind === 'spigot' ? 'needs_paper' : 'needs_mod',
            $mode === 'modern' && $has !== 'modern', $mode !== 'modern' && $has !== 'legacy' => 'not_linked',
            $mode === 'modern' && ! hash_equals($this->net->secret(), $behind->secret()) => 'secret',
            $behind->online() => 'asks_twice',
            default => null,
        };
        if ($word !== null) {
            $this->say('wrong', $word, $name, repair: str_starts_with($word, 'needs') ? null : $link);
        }

        return $has === 'modern' && $behind->secret() !== '';
    }

    /** People could go around the proxy and call themselves whatever they like. */
    private function open(string $name, Server $server, string $mode, bool $safer): void
    {
        $place = ['address' => Reach::typed($server)];
        if ($safer) {
            $this->say('danger', 'open', $name, $place, ['steps' => [$mode === 'modern' ? ['do' => 'link', 'name' => $name] : ['do' => 'forwarding', 'mode' => 'modern']]]);
        } elseif ($this->private && PrivatePort::may($this->user, $server) && $server->node_id === $this->net->proxy->node_id && PrivatePort::free($server) !== null) {
            $this->say('danger', 'open_port', $name, $place, ['private' => $name]);
        } else {
            $this->say('danger', 'open_host', $name, $place);
        }
    }

    /** @param array<string|int, Server|null> $known */
    private function names(array $known): void
    {
        $config = $this->net->config;
        $names = array_map(strval(...), array_keys($config->servers()));
        $lost = array_unique(array_diff([...$config->order(), ...array_merge(...array_values($config->hosts()), ...[[]])], $names));
        $clean = ['steps' => [['do' => 'clean']]];
        if ($lost !== []) {
            $this->say('wrong', 'unknown_names', names: ['list' => implode(', ', array_slice($lost, 0, 5))], repair: $clean);
        } elseif ($known !== [] && $config->order() === []) {
            $this->say('wrong', 'no_order', repair: $clean);
        }
    }

    /** @param array<string|int, string> $versions */
    private function versions(array $versions, string $proxy): void
    {
        $range = preg_match('/(\d+\.\d+(?:\.\d+)?)-(\d+\.\d+(?:\.\d+)?)/', $proxy, $found) === 1 ? [$found[1], $found[2]] : null;
        foreach ($range === null ? [] : $versions as $name => $version) {
            if (version_compare($version, $range[1], '>') || version_compare($version, $range[0], '<')) {
                $this->say('wrong', 'proxy_version', (string) $name, ['version' => $version, 'from' => $range[0], 'to' => $range[1]]);
            }
        }
        if (count(array_unique($versions)) > 1 && ! $this->translates()) {
            $this->say('note', 'versions', names: ['list' => implode(', ', array_map(fn (string|int $name): string => "$name $versions[$name]", array_keys(array_slice($versions, 0, 6, true))))]);
        }
    }

    /** ViaVersion lets one game version join servers of another. */
    private function translates(): bool
    {
        foreach ($this->net->draft->in($this->net->proxy, '/plugins') as $file) {
            if (preg_match('/^viaversion.*\.jar$/i', $file) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $states
     * @param  array<string|int, Server|null>  $known
     */
    private function first(array $states, array $known): void
    {
        $on = fn (string $name): bool => isset($known[$name]) && ($states[$known[$name]->uuid] ?? '') === 'running';
        $order = $this->net->config->order();
        $first = $order[0] ?? null;
        if ($first === null || ! isset($known[$first]) || ($states[$known[$first]->uuid] ?? '') !== 'offline') {
            return;
        }
        $next = array_values(array_filter($order, $on));
        $this->say('note', $next === [] ? 'all_off' : 'first_off', $first, ['next' => $next[0] ?? ''], Restarts::may($this->user, $known[$first], 'start') ? ['start' => $known[$first]->uuid] : null);
    }

    /**
     * @param  array<string|int, Server|null>  $known
     * @param  Collection<int, Server>  $others
     */
    private function others(array $known, Collection $others): void
    {
        foreach ($others as $proxy) {
            try {
                $net = Net::load($this->net->draft, $proxy, $this->net->reach, $this->net->mine);
            } catch (Refused) {
                continue;
            }
            $there = array_map(fn (?Server $server): ?string => $server?->uuid, $net?->known() ?? []);
            foreach ($known as $name => $server) {
                if ($server !== null && in_array($server->uuid, $there, true)) {
                    $this->say('wrong', 'two_proxies', (string) $name, ['other' => $proxy->name], ['steps' => [['do' => 'remove', 'name' => (string) $name, 'direct' => false]]]);
                }
            }
        }
    }

    /**
     * @param  'danger'|'wrong'|'note'  $level
     * @param  array<string, string>  $names
     * @param  array<string, mixed>|null  $repair
     */
    private function say(string $level, string $word, string $name = '', array $names = [], ?array $repair = null): void
    {
        $this->found[] = ['word' => $word, 'level' => $level, 'name' => $name, 'names' => $names, 'repair' => $repair];
    }
}
