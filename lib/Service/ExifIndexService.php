<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IDBConnection;

/**
 * Optional EXIF index in the table `mpt_exif` (one row per file id).
 *
 * Memories keeps only a fixed set of EXIF fields, so e.g. the lens of older Olympus bodies, which is written
 * only in the maker notes, is missing. This service reads exactly those missing "enrichment" fields from the
 * files with exiftool, stores them, and the analysis merges them over the Memories data.
 * Only local storage is read (no downloading of remote files).
 */
final class ExifIndexService {
    public const TABLE = 'mpt_exif';

    /**
     * Version of the list of fields that is read. Raise it when the list changes: rows with an older version
     * are read again by the next run (no --mode=all or --force needed).
     */
    public const EXTRACTOR_VERSION = 2;

    /** exiftool arguments: names come print-converted, numbers raw (#) */
    private const TAG_ARGS = [
        '-LensModel', '-LensID', '-LensType', '-LensType2', '-LensType3', '-LensSpec', '-Lens', '-LensInfo#',
        '-MinFocalLength#', '-MaxFocalLength#', '-MaxApertureAtMinFocal#', '-MaxApertureAtMaxFocal#',
        '-FocalLengthIn35mmFormat#', '-ScaleFactor35efl#', '-FocalPlaneDiagonal#',
    ];

    /** keys that may be stored and merged into the Memories EXIF */
    public const KEYS = [
        'LensModel', 'LensID', 'LensType', 'LensType2', 'LensType3', 'LensSpec', 'Lens', 'LensInfo',
        'MinFocalLength', 'MaxFocalLength', 'MaxApertureAtMinFocal', 'MaxApertureAtMaxFocal',
        'FocalLengthIn35mmFormat', 'ScaleFactor35efl', 'FocalPlaneDiagonal',
    ];

    private const BATCH = 40;

    private string|null|false $exiftool = false;
    private ?string $version = null;
    private ?bool $versionColumn = null;

    public function __construct(
        private IDBConnection $db,
        private IRootFolder $rootFolder,
        private IConfig $config,
        private MemoriesExifRepository $repository,
        private SettingsService $settingsService,
    ) {
    }

    public function tableExists(): bool {
        return $this->db->tableExists(self::TABLE);
    }

    /** The column `extractor_version` exists (added by the migration of 0.9.2). */
    public function hasVersionColumn(): bool {
        if ($this->versionColumn !== null) {
            return $this->versionColumn;
        }
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->select('extractor_version')->from(self::TABLE)->setMaxResults(1);
            $qb->executeQuery()->closeCursor();
            $this->versionColumn = true;
        } catch (\Throwable) {
            $this->versionColumn = false;
        }
        return $this->versionColumn;
    }

    /** exiftool executable: app setting `exiftool`, then common locations, then PATH. */
    public function exiftoolPath(): ?string {
        if ($this->exiftool !== false) {
            return $this->exiftool;
        }
        $candidates = array_values(array_filter(
            [trim((string)$this->config->getAppValue('memories_power_tools', 'exiftool', '')), '/usr/bin/exiftool', '/usr/local/bin/exiftool', 'exiftool'],
            static fn (string $p): bool => $p !== '',
        ));
        foreach ($candidates as $p) {
            [$code, $out] = $this->run([$p, '-ver'], 10);
            if ($code === 0 && preg_match('/^\d+\.\d+/', trim($out)) === 1) {
                $this->exiftool = $p;
                $this->version = trim($out);
                return $p;
            }
        }
        $this->exiftool = null;
        return null;
    }

    /** @return array<string,mixed> */
    public function stats(): array {
        $path = $this->exiftoolPath();
        $out = [
            'table' => $this->tableExists(),
            'rows' => 0,
            'with_data' => 0,
            'last_indexed' => null,
            'outdated' => 0,
            'exiftool' => $path,
            'exiftool_version' => $this->version,
        ];
        if (!$out['table']) {
            return $out;
        }

        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'cnt'))->from(self::TABLE);
        $res = $qb->executeQuery();
        $out['rows'] = (int)($res->fetch()['cnt'] ?? 0);
        $res->closeCursor();

        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'cnt'))->from(self::TABLE)
            ->where($qb->expr()->eq('status', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
        $res = $qb->executeQuery();
        $out['with_data'] = (int)($res->fetch()['cnt'] ?? 0);
        $res->closeCursor();

        if ($this->hasVersionColumn()) {
            $qb = $this->db->getQueryBuilder();
            $qb->select($qb->func()->count('*', 'cnt'))->from(self::TABLE)
                ->where($qb->expr()->lt('extractor_version', $qb->createNamedParameter(self::EXTRACTOR_VERSION, IQueryBuilder::PARAM_INT)));
            $res = $qb->executeQuery();
            $out['outdated'] = (int)($res->fetch()['cnt'] ?? 0);
            $res->closeCursor();
        }

        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->max('indexed_at'), 'last')->from(self::TABLE);
        $res = $qb->executeQuery();
        $last = $res->fetch()['last'] ?? null;
        $res->closeCursor();
        $out['last_indexed'] = ($last !== null && (int)$last > 0) ? gmdate('c', (int)$last) : null;

        return $out;
    }

    /**
     * Reads the wanted fields for the user's photos that need it.
     *
     * @param string $mode 'gaps' = only photos where Memories has no lens name, 'all' = every photo (also fills the 35mm values, which Memories never keeps)
     * @param bool $force also read again every file that already has a row, even if it counts as up to date
     * @return array<string,int>
     */
    public function indexUser(string $uid, string $mode, string $scopeMode, int $limit, bool $dryRun, bool $force = false): array {
        $res = [
            'scanned' => 0, 'up_to_date' => 0, 'refresh' => 0, 'candidates' => 0, 'processed' => 0,
            'indexed' => 0, 'empty' => 0, 'failed' => 0, 'skipped_not_local' => 0, 'skipped_no_access' => 0,
        ];
        if (!$this->tableExists()) {
            throw new \RuntimeException('The table ' . self::TABLE . ' does not exist. Run "occ upgrade" first.');
        }
        $exiftool = $this->exiftoolPath();
        if (!$dryRun && $exiftool === null) {
            throw new \RuntimeException('exiftool was not found. Install it (e.g. apt install libimage-exiftool-perl) or set its path: occ config:app:set memories_power_tools exiftool --value=/path/to/exiftool');
        }

        $settings = $this->settingsService->get($uid);
        $scope = $this->repository->resolveScope($uid, $scopeMode, $settings->includeShared, false);

        $withVersion = $this->hasVersionColumn();

        /** @var array<int,array{0:int,1:int}> $candidates */
        $candidates = [];
        foreach ($this->repository->iterateForIndex($scope, $withVersion) as $row) {
            $res['scanned']++;
            $id = (int)$row['fileid'];
            $mtime = (int)$row['mtime'];
            $size = (int)$row['size'];

            if ($row['x_fileid'] !== null) {
                // a row exists: read again when the file changed, the field list is newer, or --force was given
                $current = (int)$row['x_mtime'] === $mtime
                    && (int)$row['x_size'] === $size
                    && (!$withVersion || (int)$row['x_version'] >= self::EXTRACTOR_VERSION);
                if ($current && !$force) {
                    $res['up_to_date']++;
                    continue;
                }
                $res['refresh']++;
            } elseif ($mode === 'gaps' && !$this->hasGap($row['exif'] ?? null)) {
                continue;
            }
            $res['candidates']++;
            if (count($candidates) < $limit) {
                $candidates[$id] = [$mtime, $size];
            }
        }
        if ($dryRun || $candidates === []) {
            return $res;
        }

        $userFolder = $this->rootFolder->getUserFolder($uid);
        foreach (array_chunk($candidates, self::BATCH, true) as $chunk) {
            /** @var array<string,int> $paths local path => file id */
            $paths = [];
            foreach ($chunk as $id => $_) {
                $nodes = $userFolder->getById($id);
                if ($nodes === []) {
                    $res['skipped_no_access']++;
                    continue;
                }
                $node = $nodes[0];
                $storage = $node->getStorage();
                $local = $storage->isLocal() ? $storage->getLocalFile($node->getInternalPath()) : false;
                if (!is_string($local) || $local === '') {
                    $res['skipped_not_local']++;
                    continue;
                }
                $paths[$local] = $id;
            }
            if ($paths === []) {
                continue;
            }

            $read = $this->readTags((string)$exiftool, array_keys($paths));
            foreach ($paths as $local => $id) {
                $res['processed']++;
                $tags = $read[$local] ?? null;
                if ($tags === null) {
                    $res['failed']++; // not stored, so it is tried again next time
                    continue;
                }
                [$mtime, $size] = $chunk[$id];
                $this->upsert($id, $mtime, $size, $tags);
                if ($tags === []) {
                    $res['empty']++;
                } else {
                    $res['indexed']++;
                }
            }
        }
        return $res;
    }

    /** Memories has no lens name for this photo. */
    private function hasGap(mixed $json): bool {
        $exif = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($exif) || $exif === []) {
            return true;
        }
        return !(isset($exif['LensModel']) && is_string($exif['LensModel']) && trim($exif['LensModel']) !== '');
    }

    /**
     * @param list<string> $files
     * @return array<string,array<string,mixed>> source file => wanted fields (possibly empty)
     */
    private function readTags(string $exiftool, array $files): array {
        $cmd = array_merge(
            [$exiftool, '-json', '-charset', 'filename=UTF8', '-q', '-q', '-m', '-fast'],
            self::TAG_ARGS,
            $files,
        );
        [, $out] = $this->run($cmd, 180);
        $decoded = json_decode($out, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $entry) {
            if (!is_array($entry) || !is_string($entry['SourceFile'] ?? null)) {
                continue;
            }
            $tags = [];
            foreach (self::KEYS as $key) {
                $v = $entry[$key] ?? null;
                if (is_string($v)) {
                    $v = trim(mb_scrub($v));
                    if ($v === '' || str_starts_with($v, '(Binary data')) {
                        continue;
                    }
                    $tags[$key] = mb_substr($v, 0, 160);
                } elseif (is_int($v) || is_float($v)) {
                    $tags[$key] = $v;
                }
            }
            $result[$entry['SourceFile']] = $tags;
        }
        return $result;
    }

    /** @param array<string,mixed> $tags */
    private function upsert(int $id, int $mtime, int $size, array $tags): void {
        $json = $tags === [] ? '{}' : (string)json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $status = $tags === [] ? 1 : 0;

        $qb = $this->db->getQueryBuilder();
        $qb->select('fileid')->from(self::TABLE)
            ->where($qb->expr()->eq('fileid', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
        $res = $qb->executeQuery();
        $exists = $res->fetch() !== false;
        $res->closeCursor();

        $qb = $this->db->getQueryBuilder();
        if ($exists) {
            $qb->update(self::TABLE)
                ->set('mtime', $qb->createNamedParameter($mtime, IQueryBuilder::PARAM_INT))
                ->set('size', $qb->createNamedParameter($size, IQueryBuilder::PARAM_INT))
                ->set('indexed_at', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
                ->set('status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_INT))
                ->set('data', $qb->createNamedParameter($json))
                ->where($qb->expr()->eq('fileid', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
            if ($this->hasVersionColumn()) {
                $qb->set('extractor_version', $qb->createNamedParameter(self::EXTRACTOR_VERSION, IQueryBuilder::PARAM_INT));
            }
        } else {
            $qb->insert(self::TABLE)->values([
                'fileid' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT),
                'mtime' => $qb->createNamedParameter($mtime, IQueryBuilder::PARAM_INT),
                'size' => $qb->createNamedParameter($size, IQueryBuilder::PARAM_INT),
                'indexed_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
                'status' => $qb->createNamedParameter($status, IQueryBuilder::PARAM_INT),
                'data' => $qb->createNamedParameter($json),
            ]);
            if ($this->hasVersionColumn()) {
                $qb->setValue('extractor_version', $qb->createNamedParameter(self::EXTRACTOR_VERSION, IQueryBuilder::PARAM_INT));
            }
        }
        $qb->executeStatement();
    }

    /**
     * Runs a command without a shell.
     *
     * @param list<string> $cmd
     * @return array{0:int,1:string,2:string} exit code, stdout, stderr
     */
    private function run(array $cmd, int $timeout): array {
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return [-1, '', 'proc_open failed'];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $out = '';
        $err = '';
        $exit = -1;
        $start = time();
        while (true) {
            $status = proc_get_status($proc);
            $out .= (string)stream_get_contents($pipes[1]);
            $err .= (string)stream_get_contents($pipes[2]);
            if (!$status['running']) {
                $exit = (int)$status['exitcode'];
                break;
            }
            if (time() - $start > $timeout) {
                proc_terminate($proc, 9);
                break;
            }
            usleep(20000);
        }
        $out .= (string)stream_get_contents($pipes[1]);
        $err .= (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        return [$exit, $out, $err];
    }
}
