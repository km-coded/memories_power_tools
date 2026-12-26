<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Folders that contain photos, for the folder filter. A folder counts every photo in it and below it.
 */
final class FolderService {
    private const CACHE_TTL = 300;
    private const LIMIT = 30;

    private ICache $cache;

    public function __construct(
        private MemoriesExifRepository $repository,
        private SettingsService $settingsService,
        ICacheFactory $cacheFactory,
    ) {
        $this->cache = $cacheFactory->createLocal('memories_power_tools');
    }

    /** @return list<array{path:string,count:int}> folders whose path contains $query, biggest first */
    public function search(string $uid, string $scopeMode, string $query): array {
        $settings = $this->settingsService->get($uid);
        $key = 'folders:' . md5((string)json_encode([$uid, $scopeMode, $settings->includeShared]));

        $counts = null;
        $hit = $this->cache->get($key);
        if (is_string($hit)) {
            $counts = json_decode($hit, true);
        }
        if (!is_array($counts)) {
            $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, false);
            $counts = [];
            foreach ($this->repository->listPaths($scope) as $row) {
                $path = $this->repository->virtualPath($scope, (int)$row['storage'], (string)$row['path']);
                $parts = explode('/', $path);
                array_pop($parts); // the file name
                $folder = '';
                foreach ($parts as $part) {
                    $folder = $folder === '' ? $part : $folder . '/' . $part;
                    $counts[$folder] = ($counts[$folder] ?? 0) + 1;
                }
            }
            $json = json_encode($counts, JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json !== false) {
                $this->cache->set($key, $json, self::CACHE_TTL);
            }
        }

        $q = mb_strtolower(trim($query));
        $out = [];
        foreach ($counts as $path => $count) {
            $path = (string)$path; // a folder named "2020" becomes an integer array key
            if ($q === '' || str_contains(mb_strtolower($path), $q)) {
                $out[] = ['path' => $path, 'count' => (int)$count];
            }
        }
        usort($out, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcmp($a['path'], $b['path']));
        return array_slice($out, 0, self::LIMIT);
    }
}
