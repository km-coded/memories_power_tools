<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Equipment / time filters plus "drill-down" bins that mirror the statistics charts exactly
 * (same bucketing as StatsAccumulator), so a click on a chart bar selects the photos behind it.
 */
final class ShotFilter {
    public function __construct(
        public readonly ?string $make = null,
        public readonly ?string $model = null,
        public readonly ?string $lens = null,
        public readonly ?int $year = null,
        public readonly ?int $focal = null,
        public readonly ?int $focal35 = null,
        public readonly ?int $aperture = null,
        public readonly ?int $iso = null,
        public readonly ?int $shutter = null,
        public readonly ?int $ev = null,
        public readonly ?int $hour = null,
        public readonly ?int $weekday = null,
        public readonly ?int $month = null,
        public readonly ?string $folder = null,
    ) {
    }

    public function matches(Shot $s, ?string $path = null): bool {
        if ($this->folder !== null && ($path === null || !LensCorrections::under($path, $this->folder))) {
            return false;
        }
        if ($this->make !== null && ($s->make ?? AnalyticsService::UNKNOWN) !== $this->make) {
            return false;
        }
        if ($this->model !== null && ($s->model ?? AnalyticsService::UNKNOWN) !== $this->model) {
            return false;
        }
        if ($this->lens !== null && ($s->lens ?? AnalyticsService::UNKNOWN) !== $this->lens) {
            return false;
        }

        $ts = $s->timestamp;
        if ($this->year !== null && ($ts === null || (int)gmdate('Y', $ts) !== $this->year)) {
            return false;
        }
        if ($this->hour !== null && ($ts === null || (int)gmdate('G', $ts) !== $this->hour)) {
            return false;
        }
        if ($this->weekday !== null && ($ts === null || (int)gmdate('N', $ts) - 1 !== $this->weekday)) {
            return false;
        }
        if ($this->month !== null && ($ts === null || (int)gmdate('n', $ts) - 1 !== $this->month)) {
            return false;
        }

        if ($this->focal !== null && ($s->focal === null || Scales::focalBucket($s->focal) !== $this->focal)) {
            return false;
        }
        if ($this->focal35 !== null && ($s->focal35 === null || Scales::focalBucket($s->focal35) !== $this->focal35)) {
            return false;
        }
        if ($this->aperture !== null
            && ($s->aperture === null || Scales::nearest(Scales::APERTURE, $s->aperture) !== $this->aperture)) {
            return false;
        }
        if ($this->iso !== null
            && ($s->iso === null || Scales::nearest(Scales::ISO, (float)$s->iso) !== $this->iso)) {
            return false;
        }
        if ($this->shutter !== null
            && ($s->shutter === null || Scales::nearest(Scales::SHUTTER, $s->shutter) !== $this->shutter)) {
            return false;
        }
        if ($this->ev !== null) {
            $ev = $s->ev100();
            if ($ev === null || max(-4, min(22, (int)round($ev))) !== $this->ev) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,mixed> */
    public function toArray(): array {
        return [
            'make' => $this->make, 'model' => $this->model, 'lens' => $this->lens, 'year' => $this->year,
            'focal' => $this->focal, 'focal35' => $this->focal35, 'aperture' => $this->aperture,
            'iso' => $this->iso, 'shutter' => $this->shutter, 'ev' => $this->ev,
            'hour' => $this->hour, 'weekday' => $this->weekday, 'month' => $this->month, 'folder' => $this->folder,
        ];
    }
}
