<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Shows which lens-related EXIF fields Memories actually stored, per make, and how many photos
 * end up without a recognised lens. Meant to answer "why is my lens not detected?".
 */
final class DiagnosticsService {
    private const MAX_ROWS = 30000;
    private const SAMPLES = 3;
    private const TOP_KEYS = 60;
    /** Olympus Equipment fields that describe the lens when no lens name is written (e.g. E-410) */
    private const SPEC_KEYS = ['MinFocalLength', 'MaxFocalLength', 'MaxApertureAtMinFocal', 'MaxApertureAtMaxFocal', 'MaxAperture'];

    public function __construct(
        private MemoriesExifRepository $repository,
        private ExifNormalizer $normalizer,
        private SettingsService $settingsService,
    ) {
    }

    /** @return array<string,mixed> */
    public function run(string $uid, string $scopeMode): array {
        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared);

        $makes = [];
        $scanned = 0;
        $truncated = false;

        foreach ($this->repository->iterate($scope) as $row) {
            if ($scanned >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }
            $exif = $row['exif'];
            if (is_string($exif)) {
                $exif = json_decode($exif, true);
            }
            if (!is_array($exif) || $exif === []) {
                continue;
            }
            $scanned++;

            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings);
            $mk = $shot->make ?? 'Unknown make';
            $makes[$mk] ??= ['photos' => 0, 'recognized' => 0, 'missing' => 0, 'lens_keys' => [], 'keys' => []];
            $makes[$mk]['photos']++;
            $makes[$mk][$shot->lens === null ? 'missing' : 'recognized']++;

            foreach ($exif as $k => $v) {
                $k = (string)$k;
                $makes[$mk]['keys'][$k] = ($makes[$mk]['keys'][$k] ?? 0) + 1;
                if (stripos($k, 'lens') === false && !in_array($k, self::SPEC_KEYS, true)) {
                    continue;
                }
                $makes[$mk]['lens_keys'][$k] ??= ['count' => 0, 'samples' => []];
                $makes[$mk]['lens_keys'][$k]['count']++;
                if (count($makes[$mk]['lens_keys'][$k]['samples']) < self::SAMPLES) {
                    $sample = $this->sample($v);
                    if (!in_array($sample, $makes[$mk]['lens_keys'][$k]['samples'], true)) {
                        $makes[$mk]['lens_keys'][$k]['samples'][] = $sample;
                    }
                }
            }
        }

        $out = [];
        foreach ($makes as $name => $m) {
            $lensKeys = [];
            foreach ($m['lens_keys'] as $k => $info) {
                $lensKeys[] = ['key' => (string)$k, 'count' => $info['count'], 'samples' => $info['samples']];
            }
            usort($lensKeys, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

            arsort($m['keys']);
            $top = [];
            foreach (array_slice($m['keys'], 0, self::TOP_KEYS, true) as $k => $c) {
                $top[] = ['key' => (string)$k, 'count' => $c];
            }

            $out[] = [
                'make' => (string)$name,
                'photos' => $m['photos'],
                'recognized' => $m['recognized'],
                'missing' => $m['missing'],
                'lens_keys' => $lensKeys,
                'top_keys' => $top,
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['photos'] <=> $a['photos']);

        return ['scanned' => $scanned, 'truncated' => $truncated, 'makes' => $out];
    }

    private function sample(mixed $v): string {
        $s = is_scalar($v) ? (string)$v : (string)json_encode($v, JSON_INVALID_UTF8_SUBSTITUTE);
        return mb_substr(mb_scrub($s), 0, 80);
    }
}
