<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IUserManager;

/**
 * The ONLY class that touches the Memories database schema.
 *
 * Reads `memories.fileid, datetaken, epoch, exif` (photos only) and restricts rows to what the user can
 * reach: their own files plus, optionally, folders shared with them and external storage, limited to the
 * Memories timeline folder(s) unless the scope is "all".
 *
 * This is an interim coupling until Memories offers a supported extension API. If Memories
 * changes its schema, this is the single place to adapt.
 *
 * A scope is described by "sources": storage id + path prefix inside that storage + the path the prefix
 * has in the user's own file tree ("virtual"), so files of shared folders can be shown with the path the
 * user knows.
 *
 * @psalm-type Source = array{storage:int,prefix:string,virtual:string}
 * @psalm-type Scope = array{mode:string,storage:int,paths:list<string>,sources:list<Source>,shared:int}
 */
final class MemoriesExifRepository {
    private const BATCH = 2000;

    public function __construct(
        private IDBConnection $db,
        private IRootFolder $rootFolder,
        private IConfig $config,
        private IUserMountCache $mountCache,
        private IUserManager $userManager,
    ) {
    }

    /**
     * @return array{mode:string,storage:int,paths:list<string>,sources:list<array{storage:int,prefix:string,virtual:string}>,shared:int,index:bool}
     */
    public function resolveScope(string $uid, string $mode, bool $includeShared = true, bool $useIndex = true): array {
        $folder = $this->rootFolder->getUserFolder($uid);
        $home = $folder->getMountPoint()->getNumericStorageId();
        if ($home === null) {
            throw new \RuntimeException('Cannot resolve the numeric storage id of the user folder.');
        }
        $home = (int)$home;

        $roots = $mode !== 'all' ? $this->timelineRoots($uid) : [];
        $effective = ($mode === 'all' || $roots === []) ? 'all' : 'timeline';

        $sources = [];
        if ($effective === 'all') {
            $sources[] = ['storage' => $home, 'prefix' => 'files', 'virtual' => ''];
        } else {
            foreach ($roots as $r) {
                $sources[] = ['storage' => $home, 'prefix' => 'files/' . $r, 'virtual' => $r];
            }
        }

        $shared = 0;
        if ($includeShared) {
            try {
                foreach ($this->sharedSources($uid, $home, $effective === 'all' ? [] : $roots) as $src) {
                    $sources[] = $src;
                    $shared++;
                }
            } catch (\Throwable) {
                // shared folders / external storage are optional: never fail the whole analysis because of them
            }
        }

        return [
            'mode' => $effective,
            'storage' => $home,
            'paths' => array_map('strval', $roots),
            'sources' => $sources,
            'shared' => $shared,
            // merge the optional EXIF index (table mpt_exif) into the rows, only if it exists
            'index' => $useIndex && $this->db->tableExists(ExifIndexService::TABLE),
        ];
    }

    /**
     * Mounts inside the user's file tree that live in other storages (shares, external storage, group folders),
     * narrowed to the Memories root folder(s) when given.
     *
     * @param list<string> $roots
     * @return list<array{storage:int,prefix:string,virtual:string}>
     */
    private function sharedSources(string $uid, int $home, array $roots): array {
        $user = $this->userManager->get($uid);
        if ($user === null) {
            return [];
        }
        $base = '/' . $uid . '/files/';
        $out = [];
        $seen = [];
        foreach ($this->mountCache->getMountsForUser($user) as $mount) {
            $mountPoint = $mount->getMountPoint();
            if (!str_starts_with($mountPoint, $base)) {
                continue;
            }
            $virtual = trim(substr($mountPoint, strlen($base)), '/');
            $storage = (int)$mount->getStorageId();
            if ($virtual === '' || $storage === $home) {
                continue;
            }
            $internal = trim($mount->getRootInternalPath(), '/');

            $candidates = [];
            if ($roots === []) {
                $candidates[] = [$internal, $virtual];
            } else {
                foreach ($roots as $r) {
                    if ($virtual === $r || str_starts_with($virtual, $r . '/')) {
                        $candidates[] = [$internal, $virtual];          // mount lies inside the Memories root
                    } elseif (str_starts_with($r, $virtual . '/')) {
                        $sub = substr($r, strlen($virtual) + 1);          // Memories root lies inside the mount
                        $candidates[] = [$internal === '' ? $sub : $internal . '/' . $sub, $r];
                    }
                }
            }
            foreach ($candidates as [$prefix, $v]) {
                $key = $storage . '|' . $prefix;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = ['storage' => $storage, 'prefix' => $prefix, 'virtual' => $v];
            }
        }
        return $out;
    }

    /**
     * Path of a file in the user's own file tree. Files of shared folders / external storage live in another
     * storage under a different internal path; the matching source maps its prefix back to where it is mounted.
     *
     * @param array{sources:list<array{storage:int,prefix:string,virtual:string}>} $scope
     */
    public function virtualPath(array $scope, int $storage, string $path): string {
        $best = null;
        foreach ($scope['sources'] as $s) {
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
     * The user's Memories root folder(s) (setting `timelinePath`, ';' separated, no leading slash).
     *
     * @return list<string>
     */
    public function timelineRoots(string $uid): array {
        $roots = [];
        $raw = (string)$this->config->getUserValue($uid, 'memories', 'timelinePath', 'Photos');
        foreach (explode(';', $raw) as $p) {
            $p = trim(trim($p), '/');
            if ($p !== '') {
                $roots[$p] = true;
            }
        }
        return array_map('strval', array_keys($roots));
    }

    /**
     * Photos with their EXIF JSON, path and storage.
     *
     * @param array{mode:string,storage:int,paths:list<string>,sources:list<array{storage:int,prefix:string,virtual:string}>,shared:int} $scope
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterate(array $scope): \Generator {
        yield from $this->stream($scope, ['m.fileid', 'm.datetaken', 'm.epoch', 'm.exif', 'f.path', 'f.storage'], true, (bool)($scope['index'] ?? false));
    }

    /**
     * Photos with what the EXIF index already knows (x_fileid, x_mtime, x_size) and the file's current mtime / size.
     *
     * @param array{mode:string,storage:int,paths:list<string>,sources:list<array{storage:int,prefix:string,virtual:string}>,shared:int} $scope
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateForIndex(array $scope, bool $withVersion = false): \Generator {
        yield from $this->stream($scope, ['m.fileid', 'm.exif', 'f.mtime', 'f.size'], false, false, true, $withVersion);
    }

    /**
     * Merges fields from the optional EXIF index over the Memories EXIF (only the known enrichment keys).
     *
     * @param array<string,mixed> $exif
     * @return array<string,mixed>
     */
    public function enrich(array $exif, mixed $json): array {
        if (!is_string($json) || $json === '') {
            return $exif;
        }
        $extra = json_decode($json, true);
        if (!is_array($extra)) {
            return $exif;
        }
        foreach (ExifIndexService::KEYS as $key) {
            if (isset($extra[$key]) && $extra[$key] !== '') {
                $exif[$key] = $extra[$key];
            }
        }
        return $exif;
    }

    /**
     * Index data for a few file ids (used for the EXIF line of the photo viewer).
     *
     * @param list<int> $ids
     * @return array<int,string> file id => JSON
     */
    public function indexData(array $ids): array {
        if ($ids === [] || !$this->db->tableExists(ExifIndexService::TABLE)) {
            return [];
        }
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->select('fileid', 'data')->from(ExifIndexService::TABLE)
                ->where($qb->expr()->in('fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
            $out = [];
            $result = $qb->executeQuery();
            while (($row = $result->fetch()) !== false) {
                if (is_string($row['data'])) {
                    $out[(int)$row['fileid']] = $row['data'];
                }
            }
            $result->closeCursor();
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Only file id, path, storage and date (epoch) of every indexed photo (cheap; used to pair RAW and JPEG files).
     *
     * @param array{mode:string,storage:int,paths:list<string>,sources:list<array{storage:int,prefix:string,virtual:string}>,shared:int} $scope
     * @return \Generator<int,array<string,mixed>>
     */
    public function listPaths(array $scope): \Generator {
        yield from $this->stream($scope, ['m.fileid', 'f.path', 'f.storage', 'm.epoch'], false);
    }

    /**
     * @param array{mode:string,storage:int,paths:list<string>,sources:list<array{storage:int,prefix:string,virtual:string}>,shared:int} $scope
     * @param list<string> $columns
     * @return \Generator<int,array<string,mixed>>
     */
    private function stream(array $scope, array $columns, bool $needExif, bool $joinData = false, bool $joinState = false, bool $stateVersion = false): \Generator {
        if ($scope['sources'] === []) {
            return;
        }
        $last = 0;
        while (true) {
            $qb = $this->db->getQueryBuilder();

            $or = [];
            foreach ($scope['sources'] as $src) {
                $cond = [$qb->expr()->eq('f.storage', $qb->createNamedParameter($src['storage'], IQueryBuilder::PARAM_INT))];
                if ($src['prefix'] !== '') {
                    $cond[] = $qb->expr()->orX(
                        $qb->expr()->eq('f.path', $qb->createNamedParameter($src['prefix'])),
                        $qb->expr()->like('f.path', $qb->createNamedParameter($this->db->escapeLikeParameter($src['prefix']) . '/%')),
                    );
                }
                $or[] = $qb->expr()->andX(...$cond);
            }

            $qb->select(...$columns)
                ->from('memories', 'm')
                ->innerJoin('m', 'filecache', 'f', $qb->expr()->eq('f.fileid', 'm.fileid'))
                ->where($qb->expr()->eq('m.isvideo', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
                ->andWhere($qb->expr()->gt('m.fileid', $qb->createNamedParameter($last, IQueryBuilder::PARAM_INT)))
                ->andWhere($qb->expr()->orX(...$or));

            if ($joinData || $joinState) {
                $qb->leftJoin('m', ExifIndexService::TABLE, 'x', $qb->expr()->eq('x.fileid', 'm.fileid'));
            }
            if ($joinData) {
                $qb->selectAlias('x.data', 'x_data');
            }
            if ($joinState) {
                $qb->selectAlias('x.fileid', 'x_fileid')->selectAlias('x.mtime', 'x_mtime')->selectAlias('x.size', 'x_size');
                if ($stateVersion) {
                    $qb->selectAlias('x.extractor_version', 'x_version');
                }
            }

            if ($needExif) {
                $qb->andWhere($qb->expr()->isNotNull('m.exif'));
            }

            $qb->orderBy('m.fileid', 'ASC')->setMaxResults(self::BATCH);

            $result = $qb->executeQuery();
            $n = 0;
            while (($row = $result->fetch()) !== false) {
                $n++;
                $last = (int)$row['fileid'];
                yield $row;
            }
            $result->closeCursor();

            if ($n < self::BATCH) {
                return;
            }
        }
    }
}
