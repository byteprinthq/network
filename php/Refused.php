<?php

declare(strict_types=1);

namespace Network;

use RuntimeException;

/** Something cannot be done. The message is the word the page has a sentence for (resources/lang, "stops"). */
final class Refused extends RuntimeException
{
    /** @param array<string, string> $names what the sentence names */
    public function __construct(string $word, public readonly array $names = [], public readonly int $status = 409)
    {
        parent::__construct($word);
    }

    /** A "no" to a person is no failure of the extension: the panel writes nothing down. */
    public function report(): bool
    {
        return true;
    }
}
