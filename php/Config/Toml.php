<?php

declare(strict_types=1);

namespace Network\Config;

use Network\Refused;

/** Reads a TOML file and changes single values in it. Everything else stays as it is, letter by letter: comments, order, empty lines. */
final class Toml
{
    /** @var list<array{table: string, key: string, from: int, name: int, value: int, end: int, line: int, is: mixed}> */
    private array $entries = [];

    /** @var array<string, int> name of a table => where its head line ends */
    private array $tables = [];

    private int $at = 0;

    private string $eol;

    public function __construct(private string $text)
    {
        $this->eol = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $this->read();
    }

    public function text(): string
    {
        return $this->text;
    }

    public function get(string $table, string $key): mixed
    {
        return $this->entry($table, $key)['is'] ?? null;
    }

    /** @return array<string, mixed> */
    public function all(string $table): array
    {
        $all = [];
        foreach ($this->entries as $entry) {
            if ($entry['table'] === $table) {
                $all[$entry['key']] = $entry['is'];
            }
        }

        return $all;
    }

    /** @param bool|int|string|list<string> $value */
    public function set(string $table, string $key, bool|int|string|array $value): void
    {
        $entry = $this->entry($table, $key);
        if ($entry !== null) {
            if ($entry['is'] !== $value) {
                $this->swap($entry['value'], $entry['end'], $this->write($value));
            }

            return;
        }
        $line = self::key($key).' = '.$this->write($value).$this->eol;
        // Behind the last one of its kind: a new server stands with the servers, not below the list of their order.
        $all = array_filter($this->entries, fn (array $one): bool => $one['table'] === $table);
        $alike = array_filter($all, fn (array $one): bool => is_array($one['is']) === is_array($value));
        $last = ($alike ?: $all);
        $place = $last === [] ? $this->tables[$table] ?? null : $last[array_key_last($last)]['line'];
        if ($place === null) {
            $line = ($this->text === '' ? '' : $this->eol)."[$table]".$this->eol.$line;
            $place = strlen($this->text);
        }
        $open = $place > 0 && $this->text[$place - 1] !== "\n";
        $this->swap($place, $place, ($open ? $this->eol : '').$line);
    }

    public function remove(string $table, string $key): void
    {
        $entry = $this->entry($table, $key);
        if ($entry !== null) {
            $this->swap($entry['from'], $entry['line'], '');
        }
    }

    public function rename(string $table, string $key, string $to): void
    {
        $entry = $this->entry($table, $key);
        if ($entry !== null) {
            $this->swap($entry['from'], $entry['name'], self::key($to));
        }
    }

    /** @return array{table: string, key: string, from: int, name: int, value: int, end: int, line: int, is: mixed}|null */
    private function entry(string $table, string $key): ?array
    {
        foreach ($this->entries as $entry) {
            if ($entry['table'] === $table && $entry['key'] === $key) {
                return $entry;
            }
        }

        return null;
    }

    private function swap(int $from, int $to, string $with): void
    {
        $this->text = substr($this->text, 0, $from).$with.substr($this->text, $to);
        $this->read();
    }

    private static function key(string $key): string
    {
        return preg_match('/^[A-Za-z0-9_-]+$/D', $key) === 1 ? $key : self::quoted($key);
    }

    private static function quoted(string $text): string
    {
        $text = strtr($text, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']);

        return '"'.preg_replace_callback('/[\x00-\x1F\x7F]/', fn (array $x): string => sprintf('\\u%04X', ord($x[0])), $text).'"';
    }

    /** @param bool|int|string|list<string> $value */
    private function write(bool|int|string|array $value): string
    {
        if (is_array($value)) {
            $all = array_map(self::quoted(...), $value);

            return count($all) < 2 ? '['.implode('', $all).']' : '['.$this->eol.'    '.implode(','.$this->eol.'    ', $all).$this->eol.']';
        }

        return is_string($value) ? self::quoted($value) : (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
    }

    private function read(): void
    {
        $this->entries = $this->tables = [];
        $this->at = str_starts_with($this->text, "\xEF\xBB\xBF") ? 3 : 0;
        $table = '';
        $this->tables[''] = $this->at;
        while (true) {
            $this->space(true);
            if ($this->at >= strlen($this->text)) {
                return;
            }
            $from = $this->at;
            if ($this->text[$from] === '[') {
                $double = ($this->text[$from + 1] ?? '') === '[';
                $this->at += $double ? 2 : 1;
                $table = implode('.', $this->keys()).($double ? '[]' : '');
                $this->expect($double ? ']]' : ']');
                $this->line();
                // Comments right below the head belong to it.
                preg_match('/\G(?:[ \t]*#[^\n]*(?:\n|$))*/', $this->text, $comments, 0, $this->at);
                $this->tables[$table] ??= $this->at + strlen($comments[0] ?? '');

                continue;
            }
            $keys = $this->keys();
            $name = $this->at;
            $this->space(false);
            $this->expect('=');
            $this->space(false);
            $value = $this->at;
            $is = $this->value();
            $end = $this->at;
            $this->line();
            $key = array_pop($keys);
            $this->entries[] = ['table' => implode('.', array_filter([$table, ...$keys], fn (string $x): bool => $x !== '')), 'key' => $key,
                'from' => $from, 'name' => $name, 'value' => $value, 'end' => $end, 'line' => $this->at, 'is' => $is];
        }
    }

    /** @return non-empty-list<string> */
    private function keys(): array
    {
        $keys = [];
        do {
            $this->space(false);
            $sign = $this->text[$this->at] ?? '';
            if ($sign === '"' || $sign === "'") {
                $keys[] = $this->string();
            } elseif (preg_match('/\G[A-Za-z0-9_-]+/', $this->text, $found, 0, $this->at) === 1) {
                $keys[] = $found[0];
                $this->at += strlen($found[0]);
            } else {
                $this->broken();
            }
            $end = $this->at;
            $this->space(false);
            $more = ($this->text[$this->at] ?? '') === '.';
            $this->at = $more ? $this->at + 1 : $end;
        } while ($more);

        return $keys;
    }

    private function value(): mixed
    {
        $sign = $this->text[$this->at] ?? '';
        if ($sign === '"' || $sign === "'") {
            return $this->string();
        }
        if ($sign === '[') {
            $this->at++;
            $all = [];
            while (true) {
                $this->space(true);
                if (($this->text[$this->at] ?? '') === ']') {
                    $this->at++;

                    return $all;
                }
                $all[] = $this->value();
                $this->space(true);
                if (($this->text[$this->at] ?? '') === ',') {
                    $this->at++;
                } elseif (($this->text[$this->at] ?? '') !== ']') {
                    $this->broken();
                }
            }
        }
        if ($sign === '{') {
            $this->at++;
            $all = [];
            while (true) {
                $this->space(true);
                if (($this->text[$this->at] ?? '') === '}') {
                    $this->at++;

                    return $all;
                }
                $key = implode('.', $this->keys());
                $this->space(false);
                $this->expect('=');
                $this->space(false);
                $all[$key] = $this->value();
                $this->space(true);
                if (($this->text[$this->at] ?? '') === ',') {
                    $this->at++;
                }
            }
        }
        if (preg_match('/\G[^\s,\]}#]+/', $this->text, $found, 0, $this->at) !== 1) {
            $this->broken();
        }
        $this->at += strlen($found[0]);

        return match (true) {
            $found[0] === 'true' => true,
            $found[0] === 'false' => false,
            preg_match('/^[+-]?\d[\d_]*$/D', $found[0]) === 1 => (int) str_replace('_', '', $found[0]),
            default => $found[0],
        };
    }

    private function string(): string
    {
        $sign = $this->text[$this->at];
        if (substr($this->text, $this->at, 3) === str_repeat($sign, 3)) {
            $pattern = $sign === '"' ? '/\G"""((?:[^\\\\]|\\\\.)*?"{0,2})"""(?!")/s' : "/\\G'''(.*?)'''(?!')/s";
        } else {
            $pattern = $sign === '"' ? '/\G"((?:[^"\\\\\r\n]|\\\\.)*)"/' : "/\\G'([^'\r\n]*)'/";
        }
        if (preg_match($pattern, $this->text, $found, 0, $this->at) !== 1) {
            $this->broken();
        }
        $many = str_starts_with($found[0], str_repeat($sign, 3)) && strlen($found[0]) > 5;
        $this->at += strlen($found[0]);
        $text = $many ? (string) preg_replace('/^\r?\n/', '', $found[1]) : $found[1];
        if ($sign === "'") {
            return $text;
        }

        return (string) preg_replace_callback('/\\\\(u[0-9A-Fa-f]{4}|U[0-9A-Fa-f]{8}|\s+|.)/s', fn (array $x): string => match (true) {
            strlen($x[1]) > 4 && in_array($x[1][0], ['u', 'U'], true) => (string) mb_chr((int) hexdec(substr($x[1], 1)), 'UTF-8'),
            trim($x[1]) === '' => '',
            default => ['n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 'f' => "\f", 'e' => "\x1B"][$x[1]] ?? $x[1],
        }, $text);
    }

    private function space(bool $lines): void
    {
        preg_match($lines ? '/\G(?:\s+|#[^\n]*)*/' : '/\G[ \t]*/', $this->text, $found, 0, $this->at);
        $this->at += strlen($found[0] ?? '');
    }

    /** The rest of a line may only hold a comment. */
    private function line(): void
    {
        if (preg_match('/\G[ \t]*(?:#[^\n]*)?(?:\r?\n|$)/D', $this->text, $found, 0, $this->at) !== 1) {
            $this->broken();
        }
        $this->at += strlen($found[0]);
    }

    private function expect(string $sign): void
    {
        $this->space(false);
        if (substr($this->text, $this->at, strlen($sign)) !== $sign) {
            $this->broken();
        }
        $this->at += strlen($sign);
    }

    private function broken(): never
    {
        throw new Refused('unreadable', ['line' => (string) (substr_count($this->text, "\n", 0, min($this->at, strlen($this->text))) + 1)]);
    }
}
