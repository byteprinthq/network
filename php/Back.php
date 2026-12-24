<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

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
