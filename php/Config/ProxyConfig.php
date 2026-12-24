<?php

declare(strict_types=1);

namespace Network\Config;

/** The settings file of a proxy, whichever program it belongs to. */
interface ProxyConfig
{
    public function text(): string;

    /** @return array<string, string> name in the network => address */
    public function servers(): array;

    /** Whether the program itself wrote this server into its new file, to show how it is done. Nothing runs there. */
    public function isExample(string $name): bool;

    /** @return list<string> the names people are sent to, first to last */
    public function order(): array;

    /** @return array<string, list<string>> address people type => names */
    public function hosts(): array;

    /** @return 'none'|'legacy'|'bungeeguard'|'modern' */
    public function forwarding(): string;

    /** Whether the proxy asks Mojang who somebody is. */
    public function online(): bool;

    /** @return array{motd: string, max: int, announce: bool|null, log: bool} */
    public function settings(): array;

    public function putServer(string $name, string $address): void;

    public function dropServer(string $name): void;

    public function renameServer(string $name, string $to): void;

    /** @param list<string> $names */
    public function putOrder(array $names): void;

    /** @param array<string, list<string>> $hosts */
    public function putHosts(array $hosts): void;

    public function putForwarding(string $mode): void;

    /** @param array{motd?: string, max?: int, announce?: bool, log?: bool, online?: bool} $settings */
    public function putSettings(array $settings): void;
}
