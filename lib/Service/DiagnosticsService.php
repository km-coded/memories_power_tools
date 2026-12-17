<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Shows which lens-related EXIF fields Memories actually stored, per make, and how many photos
 * end up without a recognised lens. Meant to answer "why is my lens not detected?".
 */
final class DiagnosticsService {
    private const MAX_ROWS = 30000;
    private const SAMPLES = 3;
    private const TOP_KEYS = 60;
    /** examples of photos without a recognised lens per make */
    private const EXAMPLES = 8;
    /** Olympus Equipment fields that describe the lens when no lens name is written (e.g. E-410) */
    private const SPEC_KEYS = ['MinFocalLength', 'MaxFocalLength', 'MaxApertureAtMinFocal', 'MaxApertureAtMaxFocal', 'MaxAperture'];

    public function __construct(
        private MemoriesExifRepository $repository,
        private ExifNormalizer $normalizer,
        private SettingsService $settingsService,
        private FileGroupingService $grouping,
        private IDBConnection $db,
    ) {
    }

    /**
     * Explains what the app does with the files whose name contains $query: which are in the Memories index
     * (and inside the scope), and whether each one is shown, shown with badges or hidden behind a partner.
     *
     * @return array<string,mixed>
     */
    public function explainGrouping(string $uid, string $scopeMode, string $query): array {
        $q = mb_strtolower(trim($query));
        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, $settings->useExifIndex);
        $groups = $this->grouping->build($scope, $settings);

        // files the app can see (indexed by Memories and inside the scope)
        $indexed = [];
        foreach ($this->repository->listPaths($scope) as $row) {
            $path = (string)$row['path'];
            $slash = strrpos($path, '/');
            $name = $slash === false ? $path : substr($path, $slash + 1);
            if (str_contains(mb_strtolower($name), $q)) {
                $indexed[(int)$row['fileid']] = true;
                if (count($indexed) >= 80) {
                    break;
                }
            }
        }

        // everything the file cache knows with that name, so missing files can be told apart
        $storages = array_values(array_unique(array_map(static fn (array $s): int => $s['storage'], $scope['sources'])));
        $qb = $this->db->getQueryBuilder();
        $qb->select('fileid', 'name', 'path', 'storage')
            ->from('filecache')
            ->where($qb->expr()->in('storage', $qb->createNamedParameter($storages, IQueryBuilder::PARAM_INT_ARRAY)))
            ->andWhere($qb->expr()->iLike('name', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($q) . '%')))
            ->orderBy('path', 'ASC')
            ->setMaxResults(80);

        $files = [];
        $result = $qb->executeQuery();
        while (($row = $result->fetch()) !== false) {
            $id = (int)$row['fileid'];
            $name = mb_scrub((string)$row['name']);
            $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            $kind = in_array($ext, FileGroupingService::RAW_EXT, true) ? 'RAW'
                : (in_array($ext, FileGroupingService::JPEG_EXT, true) ? 'JPEG' : 'other');

            if (!isset($indexed[$id])) {
                $status = $kind === 'other'
                    ? 'not a photo for the app'
                    : 'not in the Memories index, or outside the scope';
                $badges = [];
            } elseif ($groups->isHidden($id)) {
                $status = 'hidden: its RAW/JPEG partner is shown instead';
                $badges = [];
            } else {
                $badges = $groups->badges($id);
                $status = $badges === [] ? 'shown' : 'shown with ' . implode(' ', $badges);
            }
            $files[] = [
                'id' => $id,
                'path' => mb_scrub((string)preg_replace('#^files/#', '', (string)$row['path'])),
                'kind' => $kind,
                'indexed' => isset($indexed[$id]),
                'status' => $status,
            ];
        }
        $result->closeCursor();

        return [
            'settings' => [
                'rawMode' => $settings->rawMode,
                'editedMode' => $settings->editedMode,
                'includeShared' => $settings->includeShared,
            ],
            'scope' => ['mode' => $scope['mode'], 'paths' => $scope['paths'], 'shared' => $scope['shared']],
            'hidden_files' => $groups->hiddenCount(),
            'files' => $files,
        ];
    }

    /** @return array<string,mixed> */
    public function run(string $uid, string $scopeMode): array {
        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, $settings->useExifIndex);

        $makes = [];
        $scanned = 0;
        $withIndex = 0;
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

            $memoriesLens = isset($exif['LensModel']) ? $this->sample($exif['LensModel']) : null;
            $indexJson = is_string($row['x_data'] ?? null) && $row['x_data'] !== '' && $row['x_data'] !== '{}' ? $row['x_data'] : null;
            if ($indexJson !== null) {
                $withIndex++;
            }
            $exif = $this->repository->enrich($exif, $row['x_data'] ?? null);
            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings);
            $mk = $shot->make ?? 'Unknown make';
            $makes[$mk] ??= ['photos' => 0, 'recognized' => 0, 'missing' => 0, 'lens_keys' => [], 'keys' => [], 'examples' => []];
            $makes[$mk]['photos']++;
            $makes[$mk][$shot->lens === null ? 'missing' : 'recognized']++;
            if ($shot->lens === null && count($makes[$mk]['examples']) < self::EXAMPLES) {
                $makes[$mk]['examples'][] = [
                    'id' => (int)$row['fileid'],
                    'path' => mb_scrub((string)preg_replace('#^files/#', '', (string)($row['path'] ?? ''))),
                    'memories_lens' => $memoriesLens,
                    'index' => $indexJson !== null ? mb_substr(mb_scrub($indexJson), 0, 300) : null,
                ];
            }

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
                'examples' => $m['examples'],
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['photos'] <=> $a['photos']);

        return ['scanned' => $scanned, 'with_index' => $withIndex, 'truncated' => $truncated, 'makes' => $out];
    }

    private function sample(mixed $v): string {
        $s = is_scalar($v) ? (string)$v : (string)json_encode($v, JSON_INVALID_UTF8_SUBSTITUTE);
        return mb_substr(mb_scrub($s), 0, 80);
    }
}
