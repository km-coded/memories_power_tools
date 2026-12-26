<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;

/**
 * Finds the photos behind a filter / chart bin. The matching id list (sorted by date) is cached
 * per user + filter, so paging does not re-scan the library.
 */
final class PhotoSearchService {
    public const MAX_LIMIT = 120;
    private const CACHE_TTL = 300;
    private const CACHE_VERSION = 'p3';
    private const MAX_CACHED = 60000;

    private ICache $cache;

    public function __construct(
        private MemoriesExifRepository $repository,
        private ExifNormalizer $normalizer,
        private SettingsService $settingsService,
        private FileGroupingService $grouping,
        private LensCorrectionService $lensFix,
        private IDBConnection $db,
        ICacheFactory $cacheFactory,
    ) {
        $this->cache = $cacheFactory->createLocal('memories_power_tools');
    }

    /** @return array<string,mixed> */
    public function search(string $uid, ShotFilter $filter, string $scopeMode, string $sort, int $offset, int $limit): array {
        $t0 = microtime(true);
        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, $settings->useExifIndex);

        $corrections = $this->lensFix->forUser($uid);
        $key = self::CACHE_VERSION . ':' . md5((string)json_encode([$uid, $filter->toArray(), $scopeMode, $settings->analysisArray(), $corrections->fingerprint()]));
        $ids = null;
        $ts = [];
        $comp = [];
        $badges = [];
        $cached = false;
        $hit = $this->cache->get($key);
        if (is_string($hit)) {
            $data = json_decode($hit, true);
            if (is_array($data) && is_array($data['ids'] ?? null) && is_array($data['ts'] ?? null)) {
                $ids = array_map('intval', $data['ids']);
                $ts = array_map('intval', $data['ts']);
                $comp = is_array($data['comp'] ?? null) ? $data['comp'] : [];
                $badges = is_array($data['badges'] ?? null) ? $data['badges'] : [];
                $cached = count($ids) === count($ts);
            }
        }
        if (!$cached) {
            [$ids, $ts, $comp, $badges] = $this->collect($scope, $filter, $settings, $corrections);
            if (count($ids) <= self::MAX_CACHED) {
                $json = json_encode(['ids' => $ids, 'ts' => $ts, 'comp' => $comp, 'badges' => $badges]);
                if ($json !== false) {
                    $this->cache->set($key, $json, self::CACHE_TTL);
                }
            }
        }

        // lists are stored newest first
        if ($sort === 'asc') {
            $ids = array_reverse($ids);
            $ts = array_reverse($ts);
        }

        $total = count($ids);
        $offset = max(0, $offset);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $sliceIds = array_slice($ids, $offset, $limit);
        $sliceTs = array_slice($ts, $offset, $limit);
        $storages = array_values(array_unique(array_map(static fn (array $s): int => $s['storage'], $scope['sources'])));
        $info = $this->describe($sliceIds, $scope, $storages);
        $exif = $this->exifFor($sliceIds, $settings, $storages, $corrections);
        $dayIds = $this->dayIdsFor($sliceIds, $storages);
        $roots = $settings->memoriesRoot !== '' ? [$settings->memoriesRoot] : $this->repository->timelineRoots($uid);

        $items = [];
        foreach ($sliceIds as $i => $id) {
            if (!isset($info[$id])) {
                continue; // deleted or moved since indexing
            }
            $companion = $comp[$id] ?? null;
            $items[] = [
                'id' => $id,
                'preview_id' => ($settings->rawMode === 'raw' && $companion !== null) ? (int)$companion : $id,
                'raw_id' => ($settings->rawMode === 'pair' && $companion !== null) ? (int)$companion : null,
                'badges' => array_values($badges[$id] ?? []),
                'dayid' => $dayIds[$id] ?? ($sliceTs[$i] > 0 ? intdiv($sliceTs[$i], 86400) : null),
                'folder_id' => $info[$id]['parent'],
                'name' => $info[$id]['name'],
                'path' => $info[$id]['path'],
                'rel' => $this->relativeTo($info[$id]['path'], $roots),
                'taken' => $sliceTs[$i] > 0 ? gmdate('Y-m-d H:i', $sliceTs[$i]) : null,
                'exif' => $exif[$id]['display'] ?? [],
            ];
        }

        $next = $offset + count($sliceIds);
        return [
            'total' => $total,
            'offset' => $offset,
            'next_offset' => $next,
            'done' => $next >= $total,
            'items' => $items,
            'meta' => [
                'cached' => $cached,
                'duration_ms' => (int)round((microtime(true) - $t0) * 1000),
                'memories_roots' => $roots,
            ],
        ];
    }

    /**
     * @param array{mode:string,storage:int,paths:list<string>} $scope
     * @return array{0:list<int>,1:list<int>,2:array<int,int>,3:array<int,list<string>>} ids, timestamps (newest first), companions, badges
     */
    private function collect(array $scope, ShotFilter $filter, UserSettings $settings, LensCorrections $corrections): array {
        $ids = [];
        $ts = [];
        $comp = [];
        $badges = [];
        $groups = $this->grouping->build($scope, $settings);
        foreach ($this->repository->iterate($scope) as $row) {
            if ($groups->isHidden((int)$row['fileid'])) {
                continue; // represented by its RAW/JPEG partner
            }
            $exif = $row['exif'];
            if (is_string($exif)) {
                $exif = json_decode($exif, true);
            }
            if (!is_array($exif) || $exif === []) {
                continue;
            }
            $exif = $this->repository->enrich($exif, $row['x_data'] ?? null);
            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings, $corrections);
            if ($shot->device === DeviceClassifier::SMARTPHONE && $settings->excludeSmartphones) {
                continue;
            }
            if ($shot->device === DeviceClassifier::ACTION && $settings->excludeActionCams) {
                continue;
            }
            if (!$filter->matches($shot)) {
                continue;
            }
            $id = (int)$row['fileid'];
            $ids[] = $id;
            $ts[] = $shot->timestamp ?? 0;
            $c = $groups->companion($id);
            if ($c !== null) {
                $comp[$id] = $c;
            }
            $b = $groups->badges($id);
            if ($b !== []) {
                $badges[$id] = $b;
            }
        }
        if ($ids !== []) {
            array_multisort($ts, SORT_DESC, SORT_NUMERIC, $ids, SORT_DESC, SORT_NUMERIC);
        }
        return [$ids, $ts, $comp, $badges];
    }

    /**
     * Path of a file in the user's own file tree. Files of shared folders / external storage live in another
     * storage under a different internal path; the matching source maps its prefix back to where it is mounted.
     *
     * @param list<array{storage:int,prefix:string,virtual:string}> $sources
     */
    private function virtualPath(int $storage, string $path, array $sources): string {
        $best = null;
        foreach ($sources as $s) {
            if ($s['storage'] !== $storage) {
                continue;
            }
            $pre = $s['prefix'];
            if ($pre === '' || $path === $pre || str_starts_with($path, $pre . '/')) {
                if ($best === null || strlen($pre) > strlen($best['prefix'])) {
                    $best = $s;
                }
            }
        }
        if ($best === null) {
            return (string)preg_replace('#^files/#', '', $path);
        }
        $rest = $best['prefix'] === '' ? $path : substr($path, strlen($best['prefix']) + 1);
        if ($best['virtual'] === '') {
            return $rest;
        }
        return $rest === '' ? $best['virtual'] : $best['virtual'] . '/' . $rest;
    }

    /**
     * Path relative to the Memories root folder (Memories addresses folders relative to it).
     * The longest matching root wins; photos outside every root keep their full path.
     *
     * @param list<string> $roots
     */
    private function relativeTo(string $path, array $roots): string {
        $best = null;
        foreach ($roots as $root) {
            if (str_starts_with($path, $root . '/') && ($best === null || strlen($root) > strlen($best))) {
                $best = $root;
            }
        }
        return $best === null ? $path : substr($path, strlen($best) + 1);
    }

    /**
     * Memories' own day id per photo (memories.dayid = days since 1970-01-01 of the date taken). It is what
     * Memories puts in its viewer link (#v/<dayid>/<fileid>). Optional: on any problem the caller computes it.
     *
     * @param list<int> $ids
     * @return array<int,int>
     */
    private function dayIdsFor(array $ids, array $storages): array {
        if ($ids === []) {
            return [];
        }
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->select('m.fileid', 'm.dayid')
                ->from('memories', 'm')
                ->innerJoin('m', 'filecache', 'f', $qb->expr()->eq('f.fileid', 'm.fileid'))
                ->where($qb->expr()->in('f.storage', $qb->createNamedParameter($storages, IQueryBuilder::PARAM_INT_ARRAY)))
                ->andWhere($qb->expr()->in('m.fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
            $out = [];
            $result = $qb->executeQuery();
            while (($row = $result->fetch()) !== false) {
                if ($row['dayid'] !== null && (int)$row['dayid'] > 0) {
                    $out[(int)$row['fileid']] = (int)$row['dayid'];
                }
            }
            $result->closeCursor();
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Ready-to-show EXIF strings for one page of ids (camera, lens, focal, aperture, shutter, iso, date).
     *
     * @param list<int> $ids
     * @return array<int,array{display:array<string,string>}>
     */
    private function exifFor(array $ids, UserSettings $settings, array $storages, LensCorrections $corrections): array {
        if ($ids === []) {
            return [];
        }
        $qb = $this->db->getQueryBuilder();
        $qb->select('m.fileid', 'm.datetaken', 'm.epoch', 'm.exif')
            ->from('memories', 'm')
            ->innerJoin('m', 'filecache', 'f', $qb->expr()->eq('f.fileid', 'm.fileid'))
            ->where($qb->expr()->in('f.storage', $qb->createNamedParameter($storages, IQueryBuilder::PARAM_INT_ARRAY)))
            ->andWhere($qb->expr()->in('m.fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

        $indexData = $settings->useExifIndex ? $this->repository->indexData($ids) : [];

        $out = [];
        $result = $qb->executeQuery();
        while (($row = $result->fetch()) !== false) {
            $exif = $row['exif'];
            if (is_string($exif)) {
                $exif = json_decode($exif, true);
            }
            if (!is_array($exif) || $exif === []) {
                continue;
            }
            $exif = $this->repository->enrich($exif, $indexData[(int)$row['fileid']] ?? null);
            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings, $corrections);
            $out[(int)$row['fileid']] = ['display' => $this->display($shot)];
        }
        $result->closeCursor();
        return $out;
    }

    /** @return array<string,string> only the fields that are known for this photo */
    private function display(Shot $s): array {
        $mm = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . ' mm';

        $focal = null;
        if ($s->focal !== null) {
            $focal = $mm($s->focal);
            if ($s->focal35 !== null && abs($s->focal35 - $s->focal) >= 0.5) {
                $focal .= ' (' . $mm($s->focal35) . ' eq.)';
            }
        }

        $shutter = null;
        if ($s->shutter !== null) {
            $shutter = $s->shutter >= 0.4
                ? rtrim(rtrim(number_format($s->shutter, 1, '.', ''), '0'), '.') . ' s'
                : '1/' . (int)round(1 / $s->shutter) . ' s';
        }

        $fields = [
            'camera' => $s->body,
            'lens' => $s->lens,
            'focal' => $focal,
            'aperture' => $s->aperture !== null ? Scales::apertureLabel($s->aperture) : null,
            'shutter' => $shutter,
            'iso' => $s->iso !== null ? 'ISO ' . $s->iso : null,
            'date' => $s->timestamp !== null ? gmdate('Y-m-d H:i', $s->timestamp) : null,
        ];
        return array_filter($fields, static fn (?string $v): bool => $v !== null && $v !== '');
    }

    /**
     * File names for one page of ids, restricted to the user's own storage.
     *
     * @param list<int> $ids
     * @return array<int,array{name:string,path:string,parent:int}>
     */
    private function describe(array $ids, array $scope, array $storages): array {
        if ($ids === []) {
            return [];
        }
        $qb = $this->db->getQueryBuilder();
        $qb->select('fileid', 'name', 'path', 'parent', 'storage')
            ->from('filecache')
            ->where($qb->expr()->in('storage', $qb->createNamedParameter($storages, IQueryBuilder::PARAM_INT_ARRAY)))
            ->andWhere($qb->expr()->in('fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

        $out = [];
        $result = $qb->executeQuery();
        while (($row = $result->fetch()) !== false) {
            $path = $this->virtualPath((int)$row['storage'], (string)$row['path'], $scope['sources']);
            $out[(int)$row['fileid']] = [
                'name' => mb_scrub((string)$row['name']),
                'path' => mb_scrub($path),
                'parent' => (int)$row['parent'],
            ];
        }
        $result->closeCursor();
        return $out;
    }
}
