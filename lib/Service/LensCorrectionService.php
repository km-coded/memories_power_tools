<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Stores the lens corrections (table mpt_lens_fix), per user.
 */
final class LensCorrectionService {
    public const TABLE = 'mpt_lens_fix';
    private const MAX_RULES = 500;

    public function __construct(private IDBConnection $db) {
    }

    public function tableExists(): bool {
        return $this->db->tableExists(self::TABLE);
    }

    /** @return list<array{id:int,match:string,folder:string,make:string,model:string,name:string}> */
    public function list(string $uid): array {
        if (!$this->tableExists()) {
            return [];
        }
        $withFolder = $this->hasFolderColumn();
        $qb = $this->db->getQueryBuilder();
        $qb->select('id', 'match_label', 'scope_make', 'scope_model', 'new_name')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
            ->orderBy('id', 'ASC')
            ->setMaxResults(self::MAX_RULES);
        if ($withFolder) {
            $qb->addSelect('scope_path');
        }

        $out = [];
        $result = $qb->executeQuery();
        while (($row = $result->fetch()) !== false) {
            $out[] = [
                'id' => (int)$row['id'],
                'match' => (string)$row['match_label'],
                'folder' => $withFolder ? (string)$row['scope_path'] : '*',
                'make' => (string)$row['scope_make'],
                'model' => (string)$row['scope_model'],
                'name' => (string)$row['new_name'],
            ];
        }
        $result->closeCursor();
        return $out;
    }

    public function forUser(string $uid): LensCorrections {
        try {
            return new LensCorrections($this->list($uid));
        } catch (\Throwable) {
            return new LensCorrections(); // a problem with the rules must never break the statistics
        }
    }

    /**
     * Creates or updates a rule. $lens is the detected lens name, or '*' for every photo of the folder
     * (including photos without a lens name).
     *
     * @throws \InvalidArgumentException
     */
    public function save(string $uid, string $lens, string $name, string $folder = '*', string $make = '*', string $model = '*'): void {
        if (!$this->tableExists()) {
            throw new \InvalidArgumentException('The table ' . self::TABLE . ' does not exist. Run "occ upgrade" first.');
        }
        if (!$this->hasFolderColumn()) {
            throw new \InvalidArgumentException('The lens corrections table is outdated. Run "occ upgrade" first.');
        }
        $lens = self::clean($lens, 160);
        $name = self::clean($name, 160);
        if ($lens === '' || $name === '') {
            throw new \InvalidArgumentException('Both the detected lens and the correct name are required.');
        }
        $folder = trim(self::clean($folder, 190), '/');
        if ($folder === '' || $folder === '*') {
            $folder = '*';
        }
        if ($lens === '*' && $folder === '*') {
            throw new \InvalidArgumentException('A correction for all lenses needs a folder.');
        }
        $make = self::clean($make, 48);
        $model = self::clean($model, 64);
        if ($make === '' || $make === '*') {
            $make = '*';
            $model = '*';
        }
        if ($model === '') {
            $model = '*';
        }
        $key = $lens === '*' ? '*' : LensCorrections::key($lens);

        $qb = $this->db->getQueryBuilder();
        $qb->select('id')->from(self::TABLE)
            ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
            ->andWhere($qb->expr()->eq('match_key', $qb->createNamedParameter($key)))
            ->andWhere($qb->expr()->eq('scope_path', $qb->createNamedParameter($folder)))
            ->andWhere($qb->expr()->eq('scope_make', $qb->createNamedParameter($make)))
            ->andWhere($qb->expr()->eq('scope_model', $qb->createNamedParameter($model)));
        $res = $qb->executeQuery();
        $existing = $res->fetch();
        $res->closeCursor();

        $qb = $this->db->getQueryBuilder();
        if ($existing !== false) {
            $qb->update(self::TABLE)
                ->set('match_label', $qb->createNamedParameter($lens))
                ->set('new_name', $qb->createNamedParameter($name))
                ->set('updated_at', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
                ->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$existing['id'], IQueryBuilder::PARAM_INT)));
        } else {
            if (count($this->list($uid)) >= self::MAX_RULES) {
                throw new \InvalidArgumentException('Too many lens corrections (maximum ' . self::MAX_RULES . ').');
            }
            $qb->insert(self::TABLE)->values([
                'uid' => $qb->createNamedParameter($uid),
                'match_key' => $qb->createNamedParameter($key),
                'match_label' => $qb->createNamedParameter($lens),
                'scope_path' => $qb->createNamedParameter($folder),
                'scope_make' => $qb->createNamedParameter($make),
                'scope_model' => $qb->createNamedParameter($model),
                'new_name' => $qb->createNamedParameter($name),
                'updated_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
            ]);
        }
        $qb->executeStatement();
    }

    /** The column `scope_path` exists (migration of 0.11.0). */
    private function hasFolderColumn(): bool {
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->select('scope_path')->from(self::TABLE)->setMaxResults(1);
            $qb->executeQuery()->closeCursor();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function delete(string $uid, int $id): bool {
        if (!$this->tableExists()) {
            return false;
        }
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('uid', $qb->createNamedParameter($uid)));
        return $qb->executeStatement() > 0;
    }

    /** printable text without control characters and repeated spaces, cut to $max characters */
    public static function clean(string $s, int $max): string {
        $s = mb_scrub($s);
        $s = (string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s);
        $s = trim((string)preg_replace('/\s+/u', ' ', $s));
        return mb_substr($s, 0, $max);
    }
}
