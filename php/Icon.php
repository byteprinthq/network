<?php

declare(strict_types=1);

namespace Network;

/** The picture beside the name in the server list: a PNG of 64 by 64. */
final class Icon
{
    public const string FILE = 'server-icon.png';

    public const int LARGEST = 100_000;

    public static function fits(string $bytes): bool
    {
        $facts = str_starts_with($bytes, "\x89PNG\r\n\x1a\n") && strlen($bytes) < self::LARGEST ? @getimagesizefromstring($bytes) : false;

        return $facts !== false && $facts[0] === 64 && $facts[1] === 64 && $facts['mime'] === 'image/png';
    }

    /** Drawn anew, so that only the picture itself is left of what was sent. */
    public static function clean(string $bytes): string
    {
        $picture = self::fits($bytes) ? @imagecreatefromstring($bytes) : false;
        if ($picture === false) {
            throw new Refused('no_icon', status: 422);
        }
        imagepalettetotruecolor($picture);
        imagealphablending($picture, false);
        imagesavealpha($picture, true);
        ob_start();
        imagepng($picture, null, 9);

        return (string) ob_get_clean();
    }
}
