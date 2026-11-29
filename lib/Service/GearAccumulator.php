<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Collects per-body and per-lens usage over the whole analysed scope.
 */
final class GearAccumulator {
    /** @var array<string,array<string,mixed>> */
    private array $bodies = [];
    /** @var array<string,array<string,mixed>> */
    private array $lenses = [];
    /** @var array<int,int> */
    private array $years = [];
    /** @var array<string,array<string,array<string,int>>> make => model => lens => count */
    private array $tree = [];

    public function add(Shot $s): void {
        $b = $s->body ?? AnalyticsService::UNKNOWN;
        $l = $s->lens ?? AnalyticsService::UNKNOWN;
        $year = $s->year();

        $mk = $s->make ?? AnalyticsService::UNKNOWN;
        $md = $s->model ?? AnalyticsService::UNKNOWN;

        $this->bodies[$b] ??= self::blank();
        $this->bodies[$b]['make'] = $mk;
        $this->bodies[$b]['model'] = $md;
        self::touch($this->bodies[$b], $s, $l, $year);

        $this->tree[$mk][$md][$l] = ($this->tree[$mk][$md][$l] ?? 0) + 1;

        $this->lenses[$l] ??= self::blank();
        self::touch($this->lenses[$l], $s, $b, $year);

        if ($year !== null) {
            $this->years[$year] = ($this->years[$year] ?? 0) + 1;
        }
    }

    /** @return array<string,mixed> */
    public function result(int $total): array {
        ksort($this->years);
        $years = [];
        foreach ($this->years as $y => $c) {
            $years[] = ['year' => $y, 'count' => $c];
        }

        return [
            'bodies' => self::format($this->bodies, $total),
            'lenses' => self::format($this->lenses, $total),
            'years' => $years,
            'makes' => $this->makeTree(),
            'unknown_body' => $this->bodies[AnalyticsService::UNKNOWN]['count'] ?? 0,
            'unknown_lens' => $this->lenses[AnalyticsService::UNKNOWN]['count'] ?? 0,
        ];
    }

    /**
     * make -> model -> lens tree with counts, sorted by usage.
     * The UI derives all cascading dropdown options from this.
     *
     * @return list<array<string,mixed>>
     */
    private function makeTree(): array {
        $byCount = static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcmp($a['key'], $b['key']);

        $makes = [];
        foreach ($this->tree as $mk => $models) {
            $modelRows = [];
            $makeTotal = 0;
            foreach ($models as $md => $lenses) {
                $lensRows = [];
                foreach ($lenses as $ln => $c) {
                    $lensRows[] = ['key' => (string)$ln, 'name' => self::name((string)$ln), 'count' => $c];
                }
                usort($lensRows, $byCount);
                $modelTotal = array_sum($lenses);
                $makeTotal += $modelTotal;
                $modelRows[] = ['key' => (string)$md, 'name' => self::name((string)$md), 'count' => $modelTotal, 'lenses' => $lensRows];
            }
            usort($modelRows, $byCount);
            $makes[] = ['key' => (string)$mk, 'name' => self::name((string)$mk), 'count' => $makeTotal, 'models' => $modelRows];
        }
        usort($makes, $byCount);
        return $makes;
    }

    /** @return array<string,mixed> */
    private static function blank(): array {
        return [
            'make' => null, 'model' => null,
            'count' => 0, 'first' => null, 'last' => null,
            'years' => [], 'peers' => [], 'iso' => [],
            'fmin' => null, 'fmax' => null, 'amin' => null, 'amax' => null,
        ];
    }

    /** @param array<string,mixed> $e */
    private static function touch(array &$e, Shot $s, string $peer, ?int $year): void {
        $e['count']++;
        if ($s->timestamp !== null) {
            $e['first'] = $e['first'] === null ? $s->timestamp : min($e['first'], $s->timestamp);
            $e['last'] = $e['last'] === null ? $s->timestamp : max($e['last'], $s->timestamp);
        }
        if ($year !== null) {
            $e['years'][$year] = ($e['years'][$year] ?? 0) + 1;
        }
        $e['peers'][$peer] = ($e['peers'][$peer] ?? 0) + 1;
        if ($s->focal !== null) {
            $e['fmin'] = $e['fmin'] === null ? $s->focal : min($e['fmin'], $s->focal);
            $e['fmax'] = $e['fmax'] === null ? $s->focal : max($e['fmax'], $s->focal);
        }
        if ($s->aperture !== null) {
            $e['amin'] = $e['amin'] === null ? $s->aperture : min($e['amin'], $s->aperture);
            $e['amax'] = $e['amax'] === null ? $s->aperture : max($e['amax'], $s->aperture);
        }
        if ($s->iso !== null) {
            $i = Scales::nearest(Scales::ISO, (float)$s->iso);
            $e['iso'][$i] = ($e['iso'][$i] ?? 0) + 1;
        }
    }

    /**
     * @param array<string,array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private static function format(array $items, int $total): array {
        uksort($items, static function (string $a, string $b) use ($items): int {
            return ($items[$b]['count'] <=> $items[$a]['count']) ?: strcmp($a, $b);
        });

        $out = [];
        foreach ($items as $key => $e) {
            ksort($e['years']);
            $years = [];
            foreach ($e['years'] as $y => $c) {
                $years[] = ['year' => $y, 'count' => $c];
            }

            $peers = $e['peers'];
            uksort($peers, static fn (string $a, string $b): int => ($peers[$b] <=> $peers[$a]) ?: strcmp($a, $b));
            $related = [];
            foreach (array_slice($peers, 0, 6, true) as $pk => $pc) {
                $related[] = ['key' => (string)$pk, 'name' => self::name((string)$pk), 'count' => $pc];
            }

            $medIso = Scales::median($e['iso']);
            $out[] = [
                'key' => (string)$key,
                'name' => self::name((string)$key),
                'make' => $e['make'],
                'model' => $e['model'],
                'count' => $e['count'],
                'share' => $total > 0 ? round($e['count'] / $total, 4) : 0,
                'first' => $e['first'] !== null ? gmdate('Y-m-d', $e['first']) : null,
                'last' => $e['last'] !== null ? gmdate('Y-m-d', $e['last']) : null,
                'years' => $years,
                'related' => $related,
                'median_iso' => $medIso !== null ? Scales::ISO[$medIso] : null,
                'focal_min' => $e['fmin'],
                'focal_max' => $e['fmax'],
                'aperture_widest' => $e['amin'],
                'aperture_narrowest' => $e['amax'],
            ];
        }
        return $out;
    }

    private static function name(string $key): string {
        return $key === AnalyticsService::UNKNOWN ? 'Unknown / not recorded' : $key;
    }
}
