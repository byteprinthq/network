<?php

declare(strict_types=1);

namespace Network;

/** What is different between two texts, line by line, with a little of what stands around it. */
final class Difference
{
    private const int AROUND = 2;

    private const int MOST = 400;

    /** @return list<array{'same'|'out'|'in'|'gap', int, string}> kind, number of the line, line */
    public static function between(string $was, string $now): array
    {
        return self::near(self::steps(self::lines($was), self::lines($now)));
    }

    /**
     * Every line of both.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{'same'|'out'|'in', int, string}>
     */
    public static function steps(array $a, array $b): array
    {
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $end = 0;
        while ($end < count($a) - $start && $end < count($b) - $start && $a[count($a) - 1 - $end] === $b[count($b) - 1 - $end]) {
            $end++;
        }
        $all = [];
        for ($n = 0; $n < $start; $n++) {
            $all[] = ['same', $n + 1, $b[$n]];
        }
        array_push($all, ...self::middle(array_slice($a, $start, count($a) - $start - $end), array_slice($b, $start, count($b) - $start - $end), $start));
        for ($n = count($b) - $end; $n < count($b); $n++) {
            $all[] = ['same', $n + 1, $b[$n]];
        }

        return $all;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{'same'|'out'|'in', int, string}>
     */
    private static function middle(array $a, array $b, int $before): array
    {
        [$x, $y] = [count($a), count($b)];
        $long = $x > self::MOST || $y > self::MOST;
        $same = array_fill(0, $x + 1, array_fill(0, $long ? 1 : $y + 1, 0));
        for ($i = $x - 1; $i >= 0 && ! $long; $i--) {
            for ($j = $y - 1; $j >= 0; $j--) {
                $same[$i][$j] = $a[$i] === $b[$j] ? $same[$i + 1][$j + 1] + 1 : max($same[$i + 1][$j], $same[$i][$j + 1]);
            }
        }
        $all = [];
        $i = $j = 0;
        while ($i < $x || $j < $y) {
            if (! $long && $i < $x && $j < $y && $a[$i] === $b[$j]) {
                $all[] = ['same', $before + ++$j, $b[$j - 1]];
                $i++;
            } elseif ($i < $x && ($long || $j >= $y || $same[$i + 1][$j] >= $same[$i][$j + 1])) {
                $all[] = ['out', $before + ++$i, $a[$i - 1]];
            } else {
                $all[] = ['in', $before + ++$j, $b[$j - 1]];
            }
        }

        return $all;
    }

    /**
     * @param  list<array{'same'|'out'|'in', int, string}>  $all
     * @return list<array{'same'|'out'|'in'|'gap', int, string}>
     */
    private static function near(array $all): array
    {
        $keep = [];
        foreach ($all as $n => $line) {
            if ($line[0] !== 'same') {
                for ($m = $n - self::AROUND; $m <= $n + self::AROUND; $m++) {
                    $keep[$m] = true;
                }
            }
        }
        $shown = [];
        $last = -1;
        foreach ($all as $n => $line) {
            if (isset($keep[$n])) {
                if ($shown !== [] && $last !== $n - 1) {
                    $shown[] = ['gap', 0, ''];
                }
                $shown[] = $line;
                $last = $n;
            }
        }

        return $shown;
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return $text === '' ? [] : explode("\n", str_replace("\r\n", "\n", rtrim($text, "\n")));
    }
}
