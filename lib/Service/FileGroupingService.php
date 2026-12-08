<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Pairs RAW files with their JPEGs so a shot counts (and is shown) once.
 *
 *  - camera JPEG: same folder, same base name as the RAW (IMG_1.ORF + IMG_1.JPG)
 *  - edited export (optional): a JPEG in the same folder or any sub-folder whose base name equals the
 *    RAW's or starts with it followed by a separator (IMG_1-Edit.jpg, export/IMG_1.jpg, IMG_1_2.jpg)
 *
 * rawMode: separate (no pairing) | jpg (one item, the JPEG) | raw (one item, the RAW) | pair (one item, JPEG + RAW link)
 */
final class FileGroupingService {
    private const RAW_EXT = [
        'orf', 'arw', 'sr2', 'srf', 'cr2', 'cr3', 'crw', 'nef', 'nrw', 'dng', 'raf', 'rw2', 'rwl',
        'pef', 'srw', '3fr', 'erf', 'kdc', 'mrw', 'x3f', 'iiq', 'fff', 'dcr', 'mef', 'mos',
    ];
    private const JPEG_EXT = ['jpg', 'jpeg', 'jpe', 'jfif'];

    public function __construct(private MemoriesExifRepository $repository) {
    }

    /**
     * @param array{mode:string,storage:int,paths:list<string>} $scope
     */
    public function build(array $scope, UserSettings $settings): FileGroups {
        $mode = $settings->rawMode;
        if ($mode === 'separate') {
            return FileGroups::none();
        }
        $preferEdited = $settings->editedMode === 'prefer';

        /** @var array<string,int> $raws dir/base => file id */
        $raws = [];
        /** @var array<string,array{0:int,1:int}> $rawMeta dir/base => [epoch, storage] */
        $rawMeta = [];
        /** @var array<string,list<string>> $rawsByBase base name => RAW keys (any folder) */
        $rawsByBase = [];
        /** @var list<array{0:int,1:string,2:string,3:int,4:int}> $jpegs */
        $jpegs = [];
        foreach ($this->repository->listPaths($scope) as $row) {
            $path = (string)$row['path'];
            $slash = strrpos($path, '/');
            $dir = (string)$row['storage'] . ':' . ($slash === false ? '' : mb_strtolower(substr($path, 0, $slash)));
            $file = $slash === false ? $path : substr($path, $slash + 1);
            $dot = strrpos($file, '.');
            if ($dot === false || $dot === 0) {
                continue;
            }
            $ext = strtolower(substr($file, $dot + 1));
            $base = mb_strtolower(substr($file, 0, $dot));
            $id = (int)$row['fileid'];
            $epoch = (int)($row['epoch'] ?? 0);
            $storage = (int)$row['storage'];

            if (in_array($ext, self::RAW_EXT, true)) {
                $key = $dir . '/' . $base;
                if (!isset($raws[$key])) {
                    $rawsByBase[$base][] = $key;
                }
                if (!isset($raws[$key]) || $id < $raws[$key]) {
                    $raws[$key] = $id;
                    $rawMeta[$key] = [$epoch, $storage];
                }
            } elseif (in_array($ext, self::JPEG_EXT, true)) {
                $jpegs[] = [$id, $dir, $base, $epoch, $storage];
            }
        }
        if ($raws === [] || $jpegs === []) {
            return FileGroups::none();
        }

        /** @var array<string,int> $cam camera JPEG per RAW key */
        $cam = [];
        /** @var array<string,list<int>> $edited */
        $edited = [];
        foreach ($jpegs as [$id, $dir, $base, $epoch, $storage]) {
            $key = $dir . '/' . $base;
            if (isset($raws[$key])) {
                if (!isset($cam[$key]) || $id < $cam[$key]) {
                    $cam[$key] = $id;
                }
                continue;
            }
            if (!$preferEdited) {
                continue;
            }
            // 1. export lies in the RAW's folder or below; 2. anywhere else in the same storage, verified by the capture time
            $match = $this->matchEdited($dir, $base, $raws)
                ?? $this->matchByTime($base, $epoch, $storage, $rawsByBase, $rawMeta);
            if ($match !== null) {
                $edited[$match][] = $id;
            }
        }

        $hidden = [];
        $companion = [];
        $badges = [];
        foreach ($raws as $key => $rawId) {
            $camId = $cam[$key] ?? null;
            $ed = $edited[$key] ?? [];
            $jpegIds = $ed;
            if ($camId !== null) {
                $jpegIds[] = $camId;
            }
            if ($jpegIds === []) {
                continue; // RAW without any JPEG stays a normal item
            }
            $jpegRep = $ed !== [] ? max($ed) : (int)$camId; // an edited export wins over the camera JPEG

            if ($mode === 'raw') {
                foreach ($jpegIds as $j) {
                    $hidden[$j] = true;
                }
                $companion[$rawId] = $jpegRep; // used for the thumbnail (RAW previews are often unavailable)
                $badges[$rawId] = $ed !== [] ? ['EDIT', '+JPG'] : ['+JPG'];
            } else {
                $hidden[$rawId] = true;
                foreach ($jpegIds as $j) {
                    if ($j !== $jpegRep) {
                        $hidden[$j] = true;
                    }
                }
                if ($mode === 'pair') {
                    $companion[$jpegRep] = $rawId;
                }
                $marks = [];
                if ($ed !== []) {
                    $marks[] = 'EDIT';
                }
                if ($mode === 'pair') {
                    $marks[] = '+RAW';
                }
                if ($marks !== []) {
                    $badges[$jpegRep] = $marks;
                }
            }
        }

        return new FileGroups($hidden, $companion, $badges);
    }

    /**
     * Base names a RAW could have for an exported JPEG: the name itself, then shortened at every separator
     * (IMG_1-Edit-2 -> IMG_1-Edit -> IMG_1). Very short names are ignored.
     *
     * @return list<string>
     */
    private function nameCandidates(string $base): array {
        $candidates = [];
        $c = $base;
        while (true) {
            if (mb_strlen($c) >= 3) {
                $candidates[] = $c;
            }
            if (preg_match('/^(.*)[-_ .(]/su', $c, $m) !== 1 || $m[1] === '') {
                break;
            }
            $c = $m[1];
        }
        return $candidates;
    }

    /**
     * Exports that do not lie below their RAW's folder (RAWs moved into sub-folders, export folder left on the
     * event level, ...): match by name AND capture time (within 2 s), same storage. Ambiguous matches are skipped.
     *
     * @param array<string,list<string>> $rawsByBase
     * @param array<string,array{0:int,1:int}> $rawMeta
     */
    private function matchByTime(string $base, int $epoch, int $storage, array $rawsByBase, array $rawMeta): ?string {
        if ($epoch <= 0) {
            return null;
        }
        foreach ($this->nameCandidates($base) as $cand) {
            $best = null;
            $bestDiff = null;
            $tie = false;
            foreach ($rawsByBase[$cand] ?? [] as $key) {
                [$rawEpoch, $rawStorage] = $rawMeta[$key];
                if ($rawStorage !== $storage || $rawEpoch <= 0) {
                    continue;
                }
                $diff = abs($rawEpoch - $epoch);
                if ($diff > 2) {
                    continue;
                }
                if ($bestDiff === null || $diff < $bestDiff) {
                    $best = $key;
                    $bestDiff = $diff;
                    $tie = false;
                } elseif ($diff === $bestDiff) {
                    $tie = true;
                }
            }
            if ($best !== null) {
                return $tie ? null : $best;
            }
        }
        return null;
    }

    /**
     * RAW key an exported JPEG belongs to: same folder or any ancestor folder, same base name or
     * base name + separator + suffix. Deepest folder and longest name win.
     *
     * @param array<string,int> $raws
     */
    private function matchEdited(string $dir, string $base, array $raws): ?string {
        $candidates = $this->nameCandidates($base);

        $a = $dir;
        while (true) {
            foreach ($candidates as $cand) {
                if ($a === $dir && $cand === $base) {
                    continue; // same folder + same name is the camera JPEG, handled by the caller
                }
                $key = $a . '/' . $cand;
                if (isset($raws[$key])) {
                    return $key;
                }
            }
            $p = strrpos($a, '/');
            if ($p === false) {
                break;
            }
            $a = substr($a, 0, $p);
        }
        return null;
    }
}
