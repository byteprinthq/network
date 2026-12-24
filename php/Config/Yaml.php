<?php

declare(strict_types=1);

namespace Network\Config;

use Network\Refused;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml as Parser;

/**
 * Reads a YAML file and changes single values in it, line by line, so that comments and foreign settings stay.
 * After every change the file is read again and has to say exactly what it said before, except for the one value.
 */
final class Yaml
{
    /** @var array<array-key, mixed> */
    private array $data;

    private readonly string $eol;

    public function __construct(private string $text)
    {
        $this->eol = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $this->data = self::parse($text);
    }

    public function text(): string
    {
        return $this->text;
    }

    /** @param list<int|string> $path */
    public function get(array $path): mixed
    {
        $here = $this->data;
        foreach ($path as $key) {
            if (! is_array($here) || ! array_key_exists($key, $here)) {
                return null;
            }
            $here = $here[$key];
        }

        return $here;
    }

    /** @param non-empty-list<int|string> $path */
    public function set(array $path, mixed $value): void
    {
        if ($this->get($path) === $value) {
            return;
        }
        $lines = $this->text === '' ? [] : explode("\n", str_replace("\r\n", "\n", $this->text));
        $wanted = self::with($this->data, $path, $value);
        [$from, $to, $indent] = [0, count($lines), 0];
        foreach ($path as $depth => $key) {
            $found = is_int($key) ? $this->item($lines, $from, $to, $key) : $this->key($lines, $from, $to, $indent, $key);
            if ($found === null) {
                if (is_int($key)) {
                    throw new Refused('unwritable');
                }
                // The rest of the way is not there yet. It goes behind the last line of what is.
                $new = $value;
                foreach (array_reverse(array_slice($path, $depth + 1)) as $name) {
                    $new = [$name => $new];
                }
                while ($to > $from && trim($lines[$to - 1]) === '') {
                    $to--;
                }
                array_splice($lines, $to, 0, self::render($key, $new, $indent, ''));
                $this->take(implode("\n", $lines), $wanted);

                return;
            }
            if ($depth === count($path) - 1) {
                if (is_int($key)) {
                    throw new Refused('unwritable');
                }
                [$line, $end] = $found;
                $dash = preg_match('/^(\s*- )/', $lines[$line], $start) === 1 ? $start[1] : '';
                $comment = preg_match('/^[^#"\']*:\s+(?:"[^"]*"|\'[^\']*\'|[^#"\']*?)(\s+#.*)$/', $lines[$line], $rest) === 1 ? $rest[1] : '';
                $new = self::render($key, $value, $indent, $comment);
                if ($dash !== '') {
                    $new[0] = $dash.ltrim($new[0]);
                }
                while ($end > $line + 1 && (trim($lines[$end - 1]) === '' || str_starts_with(ltrim($lines[$end - 1]), '#'))) {
                    $end--;
                }
                array_splice($lines, $line, $end - $line, $new);
                $this->take(implode("\n", $lines), $wanted);

                return;
            }
            [$line, $end, $inner] = $found;
            if (! is_int($key) && preg_match('/:\s+(?!#)\S/', $lines[$line]) === 1 && ! is_array($this->get(array_slice($path, 0, $depth + 1)))) {
                throw new Refused('unwritable');
            }
            // An empty map written in one line ("servers: {}") has to be opened before something goes into it.
            if (! is_int($key) && preg_match('/^(.*?:)\s+(\{\s*\}|\[\s*\]|\{.*\}|\[.*\]|~|null)\s*$/', $lines[$line], $flat) === 1) {
                $now = (array) $this->get(array_slice($path, 0, $depth + 1));
                $new = self::render($key, self::with($now, array_slice($path, $depth + 1), $value), $indent, '');
                if (preg_match('/^(\s*- )/', $lines[$line], $start) === 1) {
                    $new[0] = $start[1].ltrim($new[0]);
                }
                array_splice($lines, $line, 1, $new);
                $this->take(implode("\n", $lines), $wanted);

                return;
            }
            [$from, $to, $indent] = is_int($key) ? [$line, $end, $inner] : [$line + 1, $end, $inner];
        }
    }

    /** @param non-empty-list<string|int> $path */
    public function remove(array $path): void
    {
        $parent = array_slice($path, 0, -1);
        $all = $this->get($parent);
        $key = $path[count($path) - 1];
        if (! is_array($all) || ! array_key_exists($key, $all) || $parent === []) {
            return;
        }
        unset($all[$key]);
        $this->set($parent, $all);
    }

    /**
     * @param  list<string>  $lines
     * @return array{int, int, int}|null the line, the end of what belongs to it, the indent of what is inside
     */
    private function key(array $lines, int $from, int $to, int $indent, string $key): ?array
    {
        $name = '(?:'.preg_quote($key, '~').'|"'.preg_quote($key, '~').'"|\''.preg_quote($key, '~').'\')';
        for ($n = $from; $n < $to; $n++) {
            // The first setting of a list item stands behind its dash.
            $line = $n === $from ? (string) preg_replace('/^(\s*)- /', '$1  ', $lines[$n]) : $lines[$n];
            if (preg_match("~^ {{$indent}}$name\s*:(\s|$)~", $line) !== 1) {
                continue;
            }
            $end = $n + 1;
            $inner = $indent + 2;
            $first = true;
            for (; $end < $to; $end++) {
                if (trim($lines[$end]) === '' || str_starts_with(ltrim($lines[$end]), '#')) {
                    continue;
                }
                $deep = strspn($lines[$end], ' ');
                if ($deep < $indent || ($deep === $indent && ! str_starts_with(ltrim($lines[$end]), '- '))) {
                    break;
                }
                $inner = $first ? $deep : $inner;
                $first = false;
            }

            return [$n, $end, $inner];
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{int, int, int}|null
     */
    private function item(array $lines, int $from, int $to, int $number): ?array
    {
        $dash = null;
        $start = null;
        for ($n = $from; $n < $to; $n++) {
            if (preg_match('/^( *)- /', $lines[$n], $found) !== 1 || ($dash !== null && strlen($found[1]) !== $dash)) {
                continue;
            }
            $dash ??= strlen($found[1]);
            if ($start !== null) {
                return [$start, $n, $dash + 2];
            }
            if ($number-- === 0) {
                $start = $n;
            }
        }

        return $start === null ? null : [$start, $to, $dash + 2];
    }

    /** @return list<string> */
    private static function render(string $key, mixed $value, int $indent, string $comment): array
    {
        $space = str_repeat(' ', $indent);
        $name = rtrim(substr(Parser::dump([$key => 0]), 0, -2));
        if (! is_array($value) || $value === []) {
            // An empty list of names is a list, every other empty thing here is a map.
            return [$space.$name.' '.($value === [] ? ($key === 'priorities' ? '[]' : '{}') : Parser::dump($value)).$comment];
        }
        $inside = explode("\n", rtrim(Parser::dump($value, 9, 2)));

        return [$space.$name.$comment, ...array_map(fn (string $line): string => $space.'  '.$line, $inside)];
    }

    /** @param array<array-key, mixed> $wanted */
    private function take(string $text, array $wanted): void
    {
        try {
            $now = self::parse($text);
        } catch (Refused) {
            throw new Refused('unwritable');
        }
        if (self::sorted($now) !== self::sorted($wanted)) {
            throw new Refused('unwritable');
        }
        $this->data = $now;
        $this->text = $this->eol === "\n" ? $text : str_replace("\n", "\r\n", $text);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<int|string>  $path
     * @return array<array-key, mixed>
     */
    private static function with(array $data, array $path, mixed $value): array
    {
        $key = array_shift($path);
        $data[$key] = $path === [] ? $value : self::with((array) ($data[$key] ?? []), $path, $value);

        return $data;
    }

    /** Two files say the same when only the order of their settings differs. */
    private static function sorted(mixed $data): mixed
    {
        if (is_array($data)) {
            ksort($data);
            $data = array_map(self::sorted(...), $data);
        }

        return $data;
    }

    /** @return array<array-key, mixed> */
    private static function parse(string $text): array
    {
        try {
            return (array) Parser::parse($text);
        } catch (ParseException $problem) {
            throw new Refused('unreadable', ['line' => (string) max(1, $problem->getParsedLine())]);
        }
    }
}
