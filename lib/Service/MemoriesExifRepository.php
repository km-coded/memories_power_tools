<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IDBConnection;

/**
 * The ONLY class that touches the Memories database schema.
 *
 * Reads `memories.fileid, datetaken, epoch, exif` (photos only) and restricts rows to the
 * user's own storage and, by default, to the user's Memories timeline folder(s).
 *
 * This is an interim coupling until Memories offers a supported extension API. If Memories
 * changes its schema, this is the single place to adapt.
 */
final class MemoriesExifRepository {
    private const BATCH = 2000;

    public function __construct(
        private IDBConnection $db,
        private IRootFolder $rootFolder,
        private IConfig $config,
    ) {
    }

    /**
     * @return array{mode:string,storage:int,paths:list<string>}
     */
    public function resolveScope(string $uid, string $mode): array {
        $folder = $this->rootFolder->getUserFolder($uid);
        $storage = $folder->getMountPoint()->getNumericStorageId();
        if ($storage === null) {
            throw new \RuntimeException('Cannot resolve the numeric storage id of the user folder.');
        }

        $paths = $mode !== 'all' ? $this->timelineRoots($uid) : [];

        return [
            'mode' => ($mode === 'all' || $paths === []) ? 'all' : 'timeline',
            'storage' => (int)$storage,
            'paths' => array_map('strval', $paths),
        ];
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
     * @param array{mode:string,storage:int,paths:list<string>} $scope
     * @return \Generator<int,array{fileid:mixed,datetaken:mixed,epoch:mixed,exif:mixed}>
     */
    public function iterate(array $scope): \Generator {
        $last = 0;
        while (true) {
            $qb = $this->db->getQueryBuilder();
            $qb->select('m.fileid', 'm.datetaken', 'm.epoch', 'm.exif')
                ->from('memories', 'm')
                ->innerJoin('m', 'filecache', 'f', $qb->expr()->eq('f.fileid', 'm.fileid'))
                ->where($qb->expr()->eq('f.storage', $qb->createNamedParameter($scope['storage'], IQueryBuilder::PARAM_INT)))
                ->andWhere($qb->expr()->eq('m.isvideo', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
                ->andWhere($qb->expr()->isNotNull('m.exif'))
                ->andWhere($qb->expr()->gt('m.fileid', $qb->createNamedParameter($last, IQueryBuilder::PARAM_INT)))
                ->andWhere($qb->expr()->like('f.path', $qb->createNamedParameter('files/%')));

            if ($scope['mode'] === 'timeline' && $scope['paths'] !== []) {
                $or = [];
                foreach ($scope['paths'] as $p) {
                    $or[] = $qb->expr()->like(
                        'f.path',
                        $qb->createNamedParameter('files/' . $this->db->escapeLikeParameter($p) . '/%'),
                    );
                }
                $qb->andWhere($qb->expr()->orX(...$or));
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
