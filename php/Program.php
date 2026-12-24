<?php

declare(strict_types=1);

namespace Network;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** The jar a proxy starts. An egg whose download does not follow a redirect saves a web page under its name, and such a proxy never starts. */
final class Program
{
    /** The name of the jar when it is a web page, else null. */
    public static function webPage(Server $server): ?string
    {
        if (preg_match('/-jar\s+["\']?(\{\{SERVER_JARFILE\}\}|[\w.+-]+\.jar)/', $server->startup, $found) !== 1) {
            return null;
        }
        $file = $found[1];
        if ($file === '{{SERVER_JARFILE}}') {
            $variable = $server->variables->firstWhere('env_variable', 'SERVER_JARFILE');
            $file = (string) ($variable?->server_value ?? $variable?->default_value);
        }
        if (preg_match('/^[\w+-][\w.+-]*$/', $file) !== 1 || ! (new ServerFiles($server))->has($file)) {
            return null;
        }
        $begins = rescue(function () use ($server, $file): string {
            $body = DaemonConnection::forNode($server->node)->request('GET', "/api/servers/$server->uuid/files/contents", ['query' => ['file' => "/$file"], 'stream' => true])->toPsrResponse()->getBody();
            $head = $body->read(512);
            $body->close();

            return $head;
        }, '', false);

        return preg_match('/^(\xEF\xBB\xBF)?\s*<(!doctype html|html|head)\b/i', $begins) === 1 ? $file : null;
    }

    /** With the extension Versions there is a page that fetches the right program. */
    public static function canChoose(): bool
    {
        return app(ExtensionRepository::class)->discovered()->has('versions');
    }
}
