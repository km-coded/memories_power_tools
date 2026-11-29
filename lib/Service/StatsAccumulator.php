<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Collects exposure / time statistics for the (filtered) set of photos.
 */
final class StatsAccumulator {
    private int $total = 0;
    /** @var array<string,int> */
    private array $coverage = ['focal' => 0, 'focal35' => 0, 'aperture' => 0, 'iso' => 0, 'shutter' => 0, 'ev' => 0, 'time' => 0];

    /** @var array<int,int> */
    private array $focal = [];
    /** @var array<int,int> */
    private array $focal35 = [];
    /** @var array<int,int> */
    private array $topFocal = [];
    /** @var array<int,int> */
    private array $topFocal35 = [];
    /** @var array<int,int> */
    private array $aperture = [];
    /** @var array<int,int> */
    private array $iso = [];
    /** @var array<int,int> */
    private array $shutter = [];
    /** @var array<int,int> */
    private array $ev = [];
    /** @var array<int,int> */
    private array $years = [];
    /** @var list<int> */
    private array $hour;
    /** @var list<int> */
    private array $weekday;
    /** @var list<int> */
    private array $month;
    private ?int $first = null;
    private ?int $last = null;

    public function __construct() {
        $this->hour = array_fill(0, 24, 0);
        $this->weekday = array_fill(0, 7, 0);
        $this->month = array_fill(0, 12, 0);
    }

    public function add(Shot $s): void {
        $this->total++;

        if ($s->focal !== null) {
            $this->coverage['focal']++;
            self::bump($this->focal, Scales::focalBucket($s->focal));
            self::bump($this->topFocal, (int)round($s->focal));
        }
        if ($s->focal35 !== null) {
            $this->coverage['focal35']++;
            self::bump($this->focal35, Scales::focalBucket($s->focal35));
            self::bump($this->topFocal35, (int)round($s->focal35));
        }
        if ($s->aperture !== null) {
            $this->coverage['aperture']++;
            self::bump($this->aperture, Scales::nearest(Scales::APERTURE, $s->aperture));
        }
        if ($s->iso !== null) {
            $this->coverage['iso']++;
            self::bump($this->iso, Scales::nearest(Scales::ISO, (float)$s->iso));
        }
        if ($s->shutter !== null) {
            $this->coverage['shutter']++;
            self::bump($this->shutter, Scales::nearest(Scales::SHUTTER, $s->shutter));
        }
        $ev = $s->ev100();
        if ($ev !== null) {
            $this->coverage['ev']++;
            self::bump($this->ev, max(-4, min(22, (int)round($ev))));
        }

        $ts = $s->timestamp;
        if ($ts !== null) {
            $this->coverage['time']++;
            $this->first = $this->first === null ? $ts : min($this->first, $ts);
            $this->last = $this->last === null ? $ts : max($this->last, $ts);
            $this->hour[(int)gmdate('G', $ts)]++;
            $this->weekday[(int)gmdate('N', $ts) - 1]++;
            $this->month[(int)gmdate('n', $ts) - 1]++;
            self::bump($this->years, (int)gmdate('Y', $ts));
        }
    }

    /** @return array<string,mixed> */
    public function result(): array {
        $mA = Scales::median($this->aperture);
        $mI = Scales::median($this->iso);
        $mS = Scales::median($this->shutter);
        $topF = Scales::top($this->topFocal, 12);

        return [
            'total' => $this->total,
            'coverage' => $this->coverage,
            'summary' => [
                'first' => $this->first !== null ? gmdate('Y-m-d', $this->first) : null,
                'last' => $this->last !== null ? gmdate('Y-m-d', $this->last) : null,
                'median_focal' => Scales::median($this->topFocal),
                'median_focal35' => Scales::median($this->topFocal35),
                'favorite_focal' => $topF[0]['value'] ?? null,
                'median_aperture' => $mA !== null ? Scales::apertureLabel(Scales::APERTURE[$mA]) : null,
                'median_iso' => $mI !== null ? Scales::ISO[$mI] : null,
                'median_shutter' => $mS !== null ? Scales::shutterLabel(Scales::SHUTTER[$mS]) : null,
                'median_ev' => Scales::median($this->ev),
            ],
            'focal' => Scales::bars($this->focal, static fn (int $i): string => Scales::focalLabel($i)),
            'focal35' => Scales::bars($this->focal35, static fn (int $i): string => Scales::focalLabel($i)),
            'top_focal' => $topF,
            'top_focal35' => Scales::top($this->topFocal35, 12),
            'aperture' => Scales::bars($this->aperture, static fn (int $i): string => Scales::apertureLabel(Scales::APERTURE[$i])),
            'iso' => Scales::bars($this->iso, static fn (int $i): string => (string)Scales::ISO[$i]),
            'shutter' => Scales::bars($this->shutter, static fn (int $i): string => Scales::shutterLabel(Scales::SHUTTER[$i])),
            'ev' => Scales::bars($this->ev, static fn (int $i): string => 'EV ' . $i),
            'hour' => $this->hour,
            'weekday' => $this->weekday,
            'month' => $this->month,
            'years' => Scales::bars($this->years, static fn (int $i): string => (string)$i),
        ];
    }

    /** @param array<int,int> $a */
    private static function bump(array &$a, int $key): void {
        $a[$key] = ($a[$key] ?? 0) + 1;
    }
}
