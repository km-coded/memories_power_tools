<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * The lens corrections of one user, ready to apply.
 *
 * A rule maps a detected lens name to the correct one, for any body ('*') or for one make or make + model.
 * The most specific rule wins: make + model, then make, then any body.
 */
final class LensCorrections {
    /** @var array<string,string> "key|make|model" => corrected name */
    private array $map = [];

    /**
     * @param list<array{match:string,make:string,model:string,name:string}> $rules
     */
    public function __construct(private array $rules = []) {
        foreach ($rules as $r) {
            $this->map[self::key($r['match']) . '|' . $r['make'] . '|' . $r['model']] = $r['name'];
        }
    }

    /** lower case, single spaces: "Tamron  28-200mm" and "tamron 28-200mm" are the same lens */
    public static function key(string $lens): string {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $lens)));
    }

    public function apply(?string $lens, ?string $make, ?string $model): ?string {
        if ($lens === null || $this->map === []) {
            return $lens;
        }
        $k = self::key($lens);
        $scopes = [];
        if ($make !== null && $make !== '' && $model !== null && $model !== '') {
            $scopes[] = $make . '|' . $model;
        }
        if ($make !== null && $make !== '') {
            $scopes[] = $make . '|*';
        }
        $scopes[] = '*|*';
        foreach ($scopes as $scope) {
            $name = $this->map[$k . '|' . $scope] ?? null;
            if ($name !== null) {
                return $name;
            }
        }
        return $lens;
    }

    /** Changes whenever a rule changes; part of the cache keys. */
    public function fingerprint(): string {
        return $this->rules === [] ? '-' : md5((string)json_encode($this->rules));
    }
}
