<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Per-photo corrections of one user, ready to apply to the EXIF of a photo.
 * A photo correction beats folder rules and the EXIF index.
 */
final class PhotoFixes {
    /** @param array<int,array{lens:string,focal_min:float,focal_max:float,aperture:float}> $fixes */
    public function __construct(private array $fixes = []) {
    }

    public function has(int $fileId): bool {
        return isset($this->fixes[$fileId]);
    }

    /** @param array<string,mixed> $exif @return array<string,mixed> */
    public function apply(array $exif, int $fileId): array {
        $f = $this->fixes[$fileId] ?? null;
        if ($f === null) {
            return $exif;
        }
        $exif['LensModel'] = $f['lens'];
        if ($f['focal_min'] > 0) {
            $focal = (float)($exif['FocalLength'] ?? 0);
            // keep the recorded focal length if it lies in the lens range, otherwise the range start
            $inRange = $focal >= $f['focal_min'] && $focal <= max($f['focal_max'], $f['focal_min']);
            if (!$inRange) {
                $exif['FocalLength'] = $f['focal_min'];
            }
        }
        if ($f['aperture'] > 0) {
            $exif['FNumber'] = $f['aperture'];
        }
        return $exif;
    }

    public function fingerprint(): string {
        return $this->fixes === [] ? '-' : md5((string)json_encode($this->fixes));
    }
}
