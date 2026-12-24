<?php

declare(strict_types=1);

namespace Network\Config;

/** server.properties: one value per line. */
final class Properties
{
    public static function get(string $text, string $key): ?string
    {
        return preg_match('/^[ \t]*'.preg_quote($key, '/').'[ \t]*[=:][ \t]*(.*?)\r?$/m', $text, $found) === 1 ? $found[1] : null;
    }

    public static function set(string $text, string $key, string $value): string
    {
        $count = 0;
        $new = (string) preg_replace_callback('/^([ \t]*'.preg_quote($key, '/').'[ \t]*[=:][ \t]*).*?(\r?)$/m', fn (array $x): string => $x[1].$value.$x[2], $text, 1, $count);
        if ($count === 1) {
            return $new;
        }
        $eol = str_contains($text, "\r\n") ? "\r\n" : "\n";

        return $text.($text === '' || str_ends_with($text, "\n") ? '' : $eol)."$key=$value$eol";
    }
}
