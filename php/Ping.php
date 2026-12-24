<?php

declare(strict_types=1);

namespace Network;

/** Asks game servers what the server list of the game asks: how many people are on, and which version runs. Several at once. */
final class Ping
{
    private const int LARGEST = 300_000;

    /**
     * @template K of array-key
     *
     * @param  array<K, array{string, int}>  $places
     * @return array<K, array{online: int, max: int, version: string, protocol: int}> only those that answered
     */
    public static function all(array $places, float $seconds = 1.5): array
    {
        $open = $answers = $said = [];
        foreach ($places as $key => [$host, $port]) {
            $name = str_contains($host, ':') ? "[$host]" : $host;
            $socket = @stream_socket_client("tcp://$name:$port", $code, $text, $seconds, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
            if ($socket !== false) {
                stream_set_blocking($socket, false);
                $open[$key] = $socket;
            }
        }
        $until = microtime(true) + $seconds;
        while ($open !== [] && ($left = $until - microtime(true)) > 0) {
            $read = array_intersect_key($open, $said);
            $write = array_diff_key($open, $said);
            $none = null;
            if (@stream_select($read, $write, $none, 0, (int) ($left * 1_000_000)) === false) {
                break;
            }
            foreach ($write as $key => $socket) {
                [$host, $port] = $places[$key];
                $said[$key] = '';
                if (@fwrite($socket, self::question($host, $port)) === false) {
                    unset($open[$key]);
                }
            }
            foreach ($read as $key => $socket) {
                $piece = @fread($socket, 65536);
                $said[$key] .= (string) $piece;
                $answer = self::answer($said[$key]);
                if ($answer !== null) {
                    $answers[$key] = $answer;
                }
                if ($answer !== null || $piece === false || ($piece === '' && feof($socket)) || strlen($said[$key]) > self::LARGEST) {
                    fclose($socket);
                    unset($open[$key]);
                }
            }
        }

        return $answers;
    }

    public static function question(string $host, int $port): string
    {
        // Protocol -1: "I only want to know who you are."
        $hello = "\x00".self::number(0xFFFFFFFF).self::number(strlen($host)).$host.pack('n', $port)."\x01";

        return self::number(strlen($hello)).$hello."\x01\x00";
    }

    /** @return array{online: int, max: int, version: string, protocol: int}|null null while something is missing */
    public static function answer(string $bytes): ?array
    {
        $at = 0;
        $size = self::take($bytes, $at);
        if ($size === null || $size > self::LARGEST || strlen($bytes) < $at + $size || self::take($bytes, $at) !== 0) {
            return null;
        }
        $length = self::take($bytes, $at);
        $data = json_decode(substr($bytes, $at, (int) $length), true, 32);
        if (! is_array($data)) {
            return null;
        }
        $whole = fn (mixed $x): int => is_int($x) ? max(0, min($x, 10_000_000)) : 0;
        $name = $data['version']['name'] ?? '';

        return [
            'online' => $whole($data['players']['online'] ?? 0),
            'max' => $whole($data['players']['max'] ?? 0),
            'version' => is_string($name) ? mb_substr((string) preg_replace('/§.|[^\P{C}]/u', '', $name), 0, 60) : '',
            'protocol' => $whole($data['version']['protocol'] ?? 0),
        ];
    }

    private static function number(int $value): string
    {
        $bytes = '';
        do {
            $low = $value & 127;
            $value >>= 7;
            $bytes .= chr($low | ($value > 0 ? 128 : 0));
        } while ($value > 0);

        return $bytes;
    }

    private static function take(string $bytes, int &$at): ?int
    {
        $value = 0;
        for ($n = 0; $n < 5; $n++) {
            if (! isset($bytes[$at])) {
                return null;
            }
            $byte = ord($bytes[$at++]);
            $value |= ($byte & 127) << (7 * $n);
            if ($byte < 128) {
                return $value;
            }
        }

        return null;
    }
}
