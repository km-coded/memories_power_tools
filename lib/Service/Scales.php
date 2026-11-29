<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Photographic scales (1/3 stops) and bucketing helpers.
 */
final class Scales {
    public const APERTURE = [
        1.0, 1.2, 1.4, 1.6, 1.8, 2.0, 2.2, 2.5, 2.8, 3.2, 3.5, 4.0, 4.5, 5.0, 5.6, 6.3, 7.1,
        8.0, 9.0, 10.0, 11.0, 13.0, 14.0, 16.0, 18.0, 20.0, 22.0, 25.0, 29.0, 32.0, 45.0, 64.0,
    ];

    public const ISO = [
        50, 64, 80, 100, 125, 160, 200, 250, 320, 400, 500, 640, 800, 1000, 1250, 1600, 2000,
        2500, 3200, 4000, 5000, 6400, 8000, 10000, 12800, 16000, 20000, 25600, 32000, 40000,
        51200, 64000, 80000, 102400,
    ];

    public const SHUTTER = [
        1 / 8000, 1 / 6400, 1 / 5000, 1 / 4000, 1 / 3200, 1 / 2500, 1 / 2000, 1 / 1600, 1 / 1250,
        1 / 1000, 1 / 800, 1 / 640, 1 / 500, 1 / 400, 1 / 320, 1 / 250, 1 / 200, 1 / 160, 1 / 125,
        1 / 100, 1 / 80, 1 / 60, 1 / 50, 1 / 40, 1 / 30, 1 / 25, 1 / 20, 1 / 15, 1 / 13, 1 / 10,
        1 / 8, 1 / 6, 1 / 5, 1 / 4, 1 / 3, 0.4, 0.5, 0.6, 0.8, 1.0, 1.3, 1.6, 2.0, 2.5, 3.2, 4.0,
        5.0, 6.0, 8.0, 10.0, 13.0, 15.0, 20.0, 25.0, 30.0,
    ];

    /** Upper bounds (mm) of the focal length buckets; the last bucket is open-ended. */
    public const FOCAL_EDGES = [10, 14, 18, 24, 28, 35, 50, 70, 85, 105, 135, 200, 300, 400, 600];

    /** Index of the scale value closest to $x (log distance). */
    public static function nearest(array $scale, float $x): int {
        $n = count($scale);
        if ($x <= $scale[0]) {
            return 0;
        }
        if ($x >= $scale[$n - 1]) {
            return $n - 1;
        }
        $lo = 0;
        $hi = $n - 1;
        while ($hi - $lo > 1) {
            $mid = ($lo + $hi) >> 1;
            if ($scale[$mid] <= $x) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }
        return log($x / $scale[$lo]) <= log($scale[$hi] / $x) ? $lo : $hi;
    }

    public static function focalBucket(float $mm): int {
        foreach (self::FOCAL_EDGES as $i => $edge) {
            if ($mm <= $edge) {
                return $i;
            }
        }
        return count(self::FOCAL_EDGES);
    }

    public static function focalLabel(int $i): string {
        $e = self::FOCAL_EDGES;
        if ($i <= 0) {
            return '≤' . $e[0];
        }
        if ($i >= count($e)) {
            return '>' . $e[count($e) - 1];
        }
        return ($e[$i - 1] + 1) . '–' . $e[$i];
    }

    public static function apertureLabel(float $v): string {
        return 'f/' . rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }

    public static function shutterLabel(float $s): string {
        if ($s >= 0.4) {
            return rtrim(rtrim(number_format($s, 1, '.', ''), '0'), '.') . '"';
        }
        return '1/' . (int)round(1 / $s);
    }

    /**
     * @param array<int,int> $counts key => count
     * @param callable(int):string $label
     * @return list<array{key:int,label:string,count:int}> gaps between min and max key are filled with 0
     */
    public static function bars(array $counts, callable $label): array {
        if ($counts === []) {
            return [];
        }
        ksort($counts);
        $keys = array_keys($counts);
        $min = $keys[0];
        $max = $keys[count($keys) - 1];
        $out = [];
        for ($i = $min; $i <= $max; $i++) {
            $out[] = ['key' => $i, 'label' => $label($i), 'count' => $counts[$i] ?? 0];
        }
        return $out;
    }

    /** Median key of a key => count histogram. */
    public static function median(array $counts): ?int {
        if ($counts === []) {
            return null;
        }
        ksort($counts);
        $half = array_sum($counts) / 2;
        $acc = 0;
        foreach ($counts as $key => $count) {
            $acc += $count;
            if ($acc >= $half) {
                return (int)$key;
            }
        }
        return null;
    }

    /** @return list<array{value:int,count:int}> */
    public static function top(array $counts, int $n): array {
        $pairs = [];
        foreach ($counts as $k => $c) {
            $pairs[] = [(int)$k, (int)$c];
        }
        usort($pairs, static fn (array $a, array $b): int => ($b[1] <=> $a[1]) ?: ($a[0] <=> $b[0]));
        return array_map(
            static fn (array $p): array => ['value' => $p[0], 'count' => $p[1]],
            array_slice($pairs, 0, $n),
        );
    }
}
