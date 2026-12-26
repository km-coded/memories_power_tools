<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class PhotoFixService {
    public const TABLE = 'mpt_photo_fix';
    private const MAX_IDS = 500;

    public function __construct(private IDBConnection $db) {
    }

    public function tableExists(): bool {
        return $this->db->tableExists(self::TABLE);
    }

    public function forUser(string $uid): PhotoFixes {
        if (!$this->tableExists()) {
            return new PhotoFixes();
        }
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->select('fileid', 'lens', 'focal_min', 'focal_max', 'aperture')->from(self::TABLE)
                ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)));
            $out = [];
            $res = $qb->executeQuery();
            while (($row = $res->fetch()) !== false) {
                $out[(int)$row['fileid']] = [
                    'lens' => (string)$row['lens'],
                    'focal_min' => (float)$row['focal_min'],
                    'focal_max' => (float)$row['focal_max'],
                    'aperture' => (float)$row['aperture'],
                ];
            }
            $res->closeCursor();
            return new PhotoFixes($out);
        } catch (\Throwable) {
            return new PhotoFixes();
        }
    }

    /**
     * Sets the correction for several photos at once.
     *
     * @param list<int> $ids
     * @throws \InvalidArgumentException
     */
    public function save(string $uid, array $ids, string $lens, float $focalMin, float $focalMax, float $aperture): int {
        if (!$this->tableExists()) {
            throw new \InvalidArgumentException('The table ' . self::TABLE . ' does not exist. Run "occ upgrade" first.');
        }
        $lens = LensCorrectionService::clean($lens, 160);
        if ($lens === '' && $focalMin <= 0 && $aperture <= 0) {
            throw new \InvalidArgumentException('Enter a lens name, a focal length or an aperture.');
        }
        if ($focalMin < 0 || $focalMax < 0 || $focalMin > 3000 || $focalMax > 3000 || $focalMax < $focalMin) {
            throw new \InvalidArgumentException('Focal length range is invalid.');
        }
        if ($aperture < 0 || $aperture > 128) {
            throw new \InvalidArgumentException('Aperture is invalid.');
        }
        $ids = array_values(array_unique(array_filter($ids, static fn (int $i): bool => $i > 0)));
        if ($ids === [] || count($ids) > self::MAX_IDS) {
            throw new \InvalidArgumentException('Select between 1 and ' . self::MAX_IDS . ' photos.');
        }
        $now = time();
        foreach ($ids as $id) {
            $qb = $this->db->getQueryBuilder();
            $qb->select('id')->from(self::TABLE)
                ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
                ->andWhere($qb->expr()->eq('fileid', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
            $res = $qb->executeQuery();
            $exists = $res->fetch() !== false;
            $res->closeCursor();

            $qb = $this->db->getQueryBuilder();
            if ($exists) {
                $qb->update(self::TABLE)
                    ->set('lens', $qb->createNamedParameter($lens))
                    ->set('focal_min', $qb->createNamedParameter($focalMin))
                    ->set('focal_max', $qb->createNamedParameter($focalMax))
                    ->set('aperture', $qb->createNamedParameter($aperture))
                    ->set('updated_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
                    ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
                    ->andWhere($qb->expr()->eq('fileid', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
            } else {
                $qb->insert(self::TABLE)->values([
                    'uid' => $qb->createNamedParameter($uid),
                    'fileid' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT),
                    'lens' => $qb->createNamedParameter($lens),
                    'focal_min' => $qb->createNamedParameter($focalMin),
                    'focal_max' => $qb->createNamedParameter($focalMax),
                    'aperture' => $qb->createNamedParameter($aperture),
                    'updated_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
                ]);
            }
            $qb->executeStatement();
        }
        return count($ids);
    }

    /** @param list<int> $ids */
    public function remove(string $uid, array $ids): int {
        if (!$this->tableExists() || $ids === []) {
            return 0;
        }
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
            ->andWhere($qb->expr()->in('fileid', $qb->createNamedParameter(array_map('intval', $ids), IQueryBuilder::PARAM_INT_ARRAY)));
        return $qb->executeStatement();
    }
}
