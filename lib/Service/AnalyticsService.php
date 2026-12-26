<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * One streaming pass over the user's Memories EXIF index:
 *  - equipment overview is always computed for the whole scope (so filter lists stay complete)
 *  - statistics are computed for the photos matching the filters
 */
final class AnalyticsService {
    public const UNKNOWN = '__unknown__';
    private const CACHE_TTL = 300;
    private const CACHE_VERSION = 'v4';

    private ICache $cache;

    public function __construct(
        private MemoriesExifRepository $repository,
        private ExifNormalizer $normalizer,
        private SettingsService $settingsService,
        private FileGroupingService $grouping,
        private LensCorrectionService $lensFix,
        private PhotoFixService $photoFix,
        ICacheFactory $cacheFactory,
    ) {
        $this->cache = $cacheFactory->createLocal('memories_power_tools');
    }

    /**
     * @param array{make:?string,model:?string,lens:?string,year:?int,folder?:?string} $filters
     * @return array<string,mixed>
     */
    public function analyze(string $uid, array $filters, string $scopeMode, bool $refresh): array {
        $settings = $this->settingsService->get($uid);
        $corrections = $this->lensFix->forUser($uid);
        $photos = $this->photoFix->forUser($uid);
        $key = self::CACHE_VERSION . ':' . md5((string)json_encode([$uid, $filters, $scopeMode, $settings->analysisArray(), $corrections->fingerprint(), $photos->fingerprint()]));
        if (!$refresh) {
            $hit = $this->cache->get($key);
            if (is_string($hit)) {
                $data = json_decode($hit, true);
                if (is_array($data)) {
                    $data['meta']['cached'] = true;
                    return $data;
                }
            }
        }

        $t0 = microtime(true);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, $settings->useExifIndex);
        $groups = $this->grouping->build($scope, $settings);
        $gear = new GearAccumulator();
        $stats = new StatsAccumulator();
        $analyzed = 0;
        $skipped = 0;
        $devices = [DeviceClassifier::CAMERA => 0, DeviceClassifier::SMARTPHONE => 0, DeviceClassifier::ACTION => 0];
        $excluded = [DeviceClassifier::SMARTPHONE => 0, DeviceClassifier::ACTION => 0];
        $folder = $filters['folder'] ?? null;
        $needPath = $folder !== null || $corrections->usesPaths();

        foreach ($this->repository->iterate($scope) as $row) {
            if ($groups->isHidden((int)$row['fileid'])) {
                continue; // represented by its RAW/JPEG partner
            }
            $vpath = null;
            if ($needPath) {
                $vpath = $this->repository->virtualPath($scope, (int)$row['storage'], (string)$row['path']);
                if ($folder !== null && !LensCorrections::under($vpath, $folder)) {
                    continue; // outside the selected folder: neither equipment nor statistics
                }
            }
            $exif = $row['exif'];
            if (is_string($exif)) {
                $exif = json_decode($exif, true);
            }
            if (!is_array($exif) || $exif === []) {
                $skipped++;
                continue;
            }

            $exif = $this->repository->enrich($exif, $row['x_data'] ?? null);
            $exif = $photos->apply($exif, (int)$row['fileid']);
            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings, $photos->has((int)$row['fileid']) ? null : $corrections, $vpath);
            $devices[$shot->device]++;
            if ($shot->device === DeviceClassifier::SMARTPHONE && $settings->excludeSmartphones) {
                $excluded[DeviceClassifier::SMARTPHONE]++;
                continue;
            }
            if ($shot->device === DeviceClassifier::ACTION && $settings->excludeActionCams) {
                $excluded[DeviceClassifier::ACTION]++;
                continue;
            }
            $analyzed++;
            $gear->add($shot);
            if ($this->matches($shot, $filters)) {
                $stats->add($shot);
            }
        }

        $result = [
            'meta' => [
                'analyzed' => $analyzed,
                'skipped_no_exif' => $skipped,
                'devices' => $devices,
                'excluded' => $excluded,
                'grouped_files' => $groups->hiddenCount(),
                'settings' => $settings->toArray(),
                'scope' => ['mode' => $scope['mode'], 'paths' => $scope['paths'], 'shared' => $scope['shared']],
                'filters' => $filters,
                'generated_at' => gmdate('c'),
                'duration_ms' => (int)round((microtime(true) - $t0) * 1000),
                'cached' => false,
            ],
            'gear' => $gear->result($analyzed),
            'stats' => $stats->result(),
        ];

        $json = json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json !== false) {
            $this->cache->set($key, $json, self::CACHE_TTL);
        }
        return $result;
    }

    /** @param array{make:?string,model:?string,lens:?string,year:?int,folder?:?string} $f */
    private function matches(Shot $s, array $f): bool {
        if ($f['make'] !== null && ($s->make ?? self::UNKNOWN) !== $f['make']) {
            return false;
        }
        if ($f['model'] !== null && ($s->model ?? self::UNKNOWN) !== $f['model']) {
            return false;
        }
        if ($f['lens'] !== null && ($s->lens ?? self::UNKNOWN) !== $f['lens']) {
            return false;
        }
        if ($f['year'] !== null && $s->year() !== $f['year']) {
            return false;
        }
        return true;
    }
}
