<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * The lens corrections of one user, ready to apply.
 *
 * A rule says: for photos in a folder (and below), a lens detected as X (or any lens, also an unknown one)
 * is really lens Y. Rules can additionally be limited to a body. The most specific rule wins:
 * deepest folder, then a rule for the detected lens before "any lens", then body (make + model before make).
 * A rule without a folder applies to every photo.
 */
final class LensCorrections {
    /** @var array<string,list<array{folder:string,make:string,model:string,name:string}>> detected lens key ('*' = any lens) => rules */
    private array $byLens = [];
    private bool $usesPaths = false;

    /**
     * @param list<array{match:string,name:string,folder?:string,make?:string,model?:string}> $rules
     */
    public function __construct(private array $rules = []) {
        foreach ($rules as $r) {
            $folder = $r['folder'] ?? '*';
            $this->byLens[$r['match'] === '*' ? '*' : self::key($r['match'])][] = [
                'folder' => $folder === '*' ? '*' : self::folderKey($folder),
                'make' => $r['make'] ?? '*',
                'model' => $r['model'] ?? '*',
                'name' => $r['name'],
            ];
            if ($folder !== '*') {
                $this->usesPaths = true;
            }
        }
    }

    /** lower case, single spaces: "Tamron  28-200mm" and "tamron 28-200mm" are the same lens */
    public static function key(string $lens): string {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $lens)));
    }

    /** lower case, no leading or trailing slash */
    public static function folderKey(string $path): string {
        return mb_strtolower(trim($path, '/'));
    }

    /** $path (a folder or a file) lies in $folder or below it */
    public static function under(string $path, string $folder): bool {
        return self::underKey(self::folderKey($path), self::folderKey($folder));
    }

    private static function underKey(string $path, string $folder): bool {
        return $folder === '' || $path === $folder || str_starts_with($path, $folder . '/');
    }

    /** At least one rule needs the path of the photo. */
    public function usesPaths(): bool {
        return $this->usesPaths;
    }

    public function apply(?string $lens, ?string $make, ?string $model, ?string $path = null): ?string {
        if ($this->byLens === []) {
            return $lens;
        }
        $candidates = [];
        if ($lens !== null) {
            foreach ($this->byLens[self::key($lens)] ?? [] as $r) {
                $candidates[] = [$r, 1];
            }
        }
        foreach ($this->byLens['*'] ?? [] as $r) {
            $candidates[] = [$r, 0];
        }
        if ($candidates === []) {
            return $lens;
        }

        $p = $path !== null ? self::folderKey($path) : null;
        $best = null;
        $bestScore = -1;
        foreach ($candidates as [$r, $specific]) {
            $score = $specific * 10;
            if ($r['folder'] !== '*') {
                if ($p === null || !self::underKey($p, $r['folder'])) {
                    continue;
                }
                $score += (strlen($r['folder']) + 1) * 100;
            }
            if ($r['make'] !== '*') {
                if ($make !== $r['make']) {
                    continue;
                }
                $score += 1;
                if ($r['model'] !== '*') {
                    if ($model !== $r['model']) {
                        continue;
                    }
                    $score += 1;
                }
            }
            if ($score > $bestScore) {
                $best = $r['name'];
                $bestScore = $score;
            }
        }
        return $best ?? $lens;
    }

    /** Changes whenever a rule changes; part of the cache keys. */
    public function fingerprint(): string {
        return $this->rules === [] ? '-' : md5((string)json_encode($this->rules));
    }
}
