<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * Which address leads from one server to another.
 *
 * On the same node Wings puts all containers into one Docker network and names each after the UUID of its server. Docker answers
 * for that name inside the network, also after a restart, when the container has another address. Where that does not work (a network
 * without talk between containers, or eggs that force an outgoing address) the port on the node is used. A port on 127.0.0.1
 * is bound by Wings to the address of that network ("docker.network.interface" in its settings), which only containers of the node reach.
 */
final readonly class Reach
{
    public function __construct(private string $way = 'name', private string $gateway = '172.18.0.1') {}

    public function address(Server $proxy, Server $server): string
    {
        return $this->ways($proxy, $server)[0] ?? throw new Refused('closed_elsewhere', ['name' => $server->name]);
    }

    /** Whether an address in the settings of the proxy leads to this server, however it is written. */
    public function leads(string $address, Server $proxy, Server $server): bool
    {
        return in_array(strtolower(trim($address)), array_map(strtolower(...), $this->ways($proxy, $server)), true);
    }

    /** The server an address means, even if its port is no longer right. */
    public static function names(string $address, Server $server): bool
    {
        return strcasecmp(self::parts($address)[0], $server->uuid) === 0;
    }

    /** Without the proxy nobody outside gets there: the port is only bound inside the node. */
    public static function closed(Server $server): bool
    {
        return self::loops($server->allocation->ip);
    }

    /** Where the panel can ask the server how many people are on. @return array{string, int}|null */
    public static function fromPanel(Server $server): ?array
    {
        $ip = $server->allocation->ip;
        if (self::loops($ip)) {
            return null;
        }

        return [self::everywhere($ip) ? $server->node->fqdn : $ip, $server->allocation->port];
    }

    /** What people type into the game. */
    public static function typed(Server $server): string
    {
        $place = $server->allocation;

        return self::join($place->ip_alias ?: (self::everywhere($place->ip) ? $server->node->fqdn : $place->ip), $place->port);
    }

    public static function loops(string $host): bool
    {
        return preg_match('/^(127\.\d+\.\d+\.\d+|localhost|::1)$/iD', $host) === 1;
    }

    /** @return array{string, int} */
    public static function parts(string $address): array
    {
        if (preg_match('/^\[([^\]]+)\](?::(\d+))?$/D', trim($address), $found) === 1 || preg_match('/^([^:]*)(?::(\d+))?$/D', trim($address), $found) === 1) {
            return [$found[1], (int) ($found[2] ?? 25565)];
        }

        return [trim($address), 25565];
    }

    /** @return list<string> the best first */
    private function ways(Server $proxy, Server $server): array
    {
        /** @var Allocation $place */
        $place = $server->allocation;
        $near = $proxy->node_id === $server->node_id;
        $ways = [];
        if ($near) {
            if (! $proxy->egg->force_outgoing_ip && ! $server->egg->force_outgoing_ip) {
                $ways[] = "$server->uuid:$place->port";
            }
            $port = self::join(self::loops($place->ip) || self::everywhere($place->ip) ? $this->gateway : $place->ip, $place->port);
            $ways = $this->way === 'port' ? [$port, ...$ways] : [...$ways, $port];
        } elseif (self::loops($place->ip)) {
            return [];
        }
        // From another node the public address counts. A private one with a name beside it stands behind a router.
        $outside = array_filter([self::everywhere($place->ip) ? $server->node->fqdn : $place->ip, $place->ip_alias]);
        if (! self::everywhere($place->ip) && $place->ip_alias && filter_var($place->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            $outside = array_reverse($outside);
        }
        foreach ($outside as $host) {
            if (! self::loops($host)) {
                $ways[] = self::join($host, $place->port);
            }
        }

        return array_values(array_unique($ways));
    }

    private static function everywhere(string $ip): bool
    {
        return in_array($ip, ['0.0.0.0', '::'], true);
    }

    private static function join(string $host, int $port): string
    {
        return (str_contains($host, ':') ? "[$host]" : $host).":$port";
    }
}
