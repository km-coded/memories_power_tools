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
    private const CACHE_VERSION = 'p1';
    private const MAX_CACHED = 60000;

    private ICache $cache;

    public function __construct(
        private MemoriesExifRepository $repository,
        private ExifNormalizer $normalizer,
        private SettingsService $settingsService,
        private IDBConnection $db,
        ICacheFactory $cacheFactory,
    ) {
        $this->cache = $cacheFactory->createLocal('memories_power_tools');
    }

    /** @return array<string,mixed> */
    public function search(string $uid, ShotFilter $filter, string $scopeMode, string $sort, int $offset, int $limit): array {
        $t0 = microtime(true);
        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode);

        $key = self::CACHE_VERSION . ':' . md5((string)json_encode([$uid, $filter->toArray(), $scopeMode, $settings->toArray()]));
        $ids = null;
        $ts = [];
        $cached = false;
        $hit = $this->cache->get($key);
        if (is_string($hit)) {
            $data = json_decode($hit, true);
            if (is_array($data) && is_array($data['ids'] ?? null) && is_array($data['ts'] ?? null)) {
                $ids = array_map('intval', $data['ids']);
                $ts = array_map('intval', $data['ts']);
                $cached = count($ids) === count($ts);
            }
        }
        if (!$cached) {
            [$ids, $ts] = $this->collect($scope, $filter, $settings);
            if (count($ids) <= self::MAX_CACHED) {
                $json = json_encode(['ids' => $ids, 'ts' => $ts]);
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
        $info = $this->describe($sliceIds, $scope['storage']);

        $items = [];
        foreach ($sliceIds as $i => $id) {
            if (!isset($info[$id])) {
                continue; // deleted or moved since indexing
            }
            $items[] = [
                'id' => $id,
                'name' => $info[$id]['name'],
                'path' => $info[$id]['path'],
                'taken' => $sliceTs[$i] > 0 ? gmdate('Y-m-d H:i', $sliceTs[$i]) : null,
            ];
        }

        $next = $offset + count($sliceIds);
        return [
            'total' => $total,
            'offset' => $offset,
            'next_offset' => $next,
            'done' => $next >= $total,
            'items' => $items,
            'meta' => ['cached' => $cached, 'duration_ms' => (int)round((microtime(true) - $t0) * 1000)],
        ];
    }

    /**
     * @param array{mode:string,storage:int,paths:list<string>} $scope
     * @return array{0:list<int>,1:list<int>} ids and timestamps, newest first
     */
    private function collect(array $scope, ShotFilter $filter, UserSettings $settings): array {
        $ids = [];
        $ts = [];
        foreach ($this->repository->iterate($scope) as $row) {
            $exif = $row['exif'];
            if (is_string($exif)) {
                $exif = json_decode($exif, true);
            }
            if (!is_array($exif) || $exif === []) {
                continue;
            }
            $shot = $this->normalizer->fromExif($exif, $row['datetaken'] ?? null, $row['epoch'] ?? null, $settings);
            if ($shot->device === DeviceClassifier::SMARTPHONE && $settings->excludeSmartphones) {
                continue;
            }
            if ($shot->device === DeviceClassifier::ACTION && $settings->excludeActionCams) {
                continue;
            }
            if (!$filter->matches($shot)) {
                continue;
            }
            $ids[] = (int)$row['fileid'];
            $ts[] = $shot->timestamp ?? 0;
        }
        if ($ids !== []) {
            array_multisort($ts, SORT_DESC, SORT_NUMERIC, $ids, SORT_DESC, SORT_NUMERIC);
        }
        return [$ids, $ts];
    }

    /**
     * File names for one page of ids, restricted to the user's own storage.
     *
     * @param list<int> $ids
     * @return array<int,array{name:string,path:string}>
     */
    private function describe(array $ids, int $storage): array {
        if ($ids === []) {
            return [];
        }
        $qb = $this->db->getQueryBuilder();
        $qb->select('fileid', 'name', 'path')
            ->from('filecache')
            ->where($qb->expr()->eq('storage', $qb->createNamedParameter($storage, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->in('fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

        $out = [];
        $result = $qb->executeQuery();
        while (($row = $result->fetch()) !== false) {
            $path = (string)preg_replace('#^files/#', '', (string)$row['path']);
            $out[(int)$row['fileid']] = [
                'name' => mb_scrub((string)$row['name']),
                'path' => mb_scrub($path),
            ];
        }
        $result->closeCursor();
        return $out;
    }
}
