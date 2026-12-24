<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Network\Config\Properties;

/**
 * The way back from a file as it is now to what it was before. Only the lines that were taken out are kept, encrypted with the key of the panel:
 * everything else, such as a secret nobody changed, still stands in the file itself.
 */
final class Back
{
    public static function keep(string $was, string $now): string
    {
        $steps = [];
        foreach (Difference::steps(explode("\n", $was), explode("\n", $now)) as [$kind, , $line]) {
            $last = array_key_last($steps);
            if ($kind === 'out') {
                $steps[] = $line;
            } elseif ($last !== null && is_int($steps[$last]) && ($steps[$last] > 0) === ($kind === 'same')) {
                $steps[$last] += $kind === 'same' ? 1 : -1;
            } else {
                $steps[] = $kind === 'same' ? 1 : -1;
            }
        }

        // Not as JSON: a file in another encoding has to come back byte by byte.
        return Crypt::encryptString(serialize($steps));
    }

    /**
     * The settings a change has set in a .properties file, each with what stood there before; null is "not in the file".
     * A Java server writes such a file anew at every start, with another date and in its own order: then the file is not the same
     * as the one that was written, and only its settings can say whether somebody has changed what was set.
     */
    public static function settings(string $was, string $now): string
    {
        [$old, $new] = [self::read($was), self::read($now)];
        $changed = [];
        foreach (array_keys($old + $new) as $key) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $changed[$key] = [$old[$key] ?? null, $new[$key] ?? null];
            }
        }

        return Crypt::encryptString(serialize($changed));
    }

    /** The file as it is now with those settings as before. Null when one of them is another by now, or the panel's key is. */
    public static function reset(string $kept, string $now): ?string
    {
        try {
            $changed = unserialize(Crypt::decryptString($kept), ['allowed_classes' => false]);
        } catch (DecryptException) {
            return null;
        }
        $is = self::read($now);
        foreach ($changed as $key => [$old, $new]) {
            if (($is[$key] ?? null) !== $new) {
                return null;
            }
            $key = (string) $key;
            $now = $old === null
                ? (string) preg_replace('/^[ \t]*'.preg_quote($key, '/').'[ \t]*[=:].*(\n|$)/m', '', $now)
                : Properties::set($now, $key, $old);
        }

        return $now;
    }

    /** @return array<array-key, string> */
    private static function read(string $text): array
    {
        preg_match_all('/^[ \t]*([^#!\s=:][^\s=:]*)[ \t]*[=:][ \t]*(.*?)\r?$/m', $text, $found);

        return array_combine($found[1], $found[2]);
    }

    /** Null when it cannot be read, because the panel has another key by now. */
    public static function take(string $kept, string $now): ?string
    {
        try {
            $steps = unserialize(Crypt::decryptString($kept), ['allowed_classes' => false]);
        } catch (DecryptException) {
            return null;
        }
        $lines = explode("\n", $now);
        $at = 0;
        $was = [];
        foreach ($steps as $step) {
            if (is_string($step)) {
                $was[] = $step;
            } else {
                if ($step > 0) {
                    array_push($was, ...array_slice($lines, $at, $step));
                }
                $at += abs($step);
            }
        }

        return implode("\n", $was);
    }
}
