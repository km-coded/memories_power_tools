<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Per-user options. Immutable; the lens alias table is parsed once.
 */
final class UserSettings {
    public const LENS_ALIASES_MAX = 20000;
    public const MERGED_OLYMPUS = 'Olympus / OM System';

    /** @var array<string,string> normalised raw value => display name */
    private array $aliasMap;

    public function __construct(
        public readonly bool $mergeOlympusOm = true,
        public readonly bool $excludeSmartphones = false,
        public readonly bool $excludeActionCams = false,
        public readonly string $lensAliases = '',
    ) {
        $this->aliasMap = self::parseAliases($lensAliases);
    }

    /** Display name for a raw lens value (name or lens code) or null. */
    public function lensAlias(string $raw): ?string {
        return $this->aliasMap[self::aliasKey($raw)] ?? null;
    }

    /** @return array<string,mixed> */
    public function toArray(): array {
        return [
            'mergeOlympusOm' => $this->mergeOlympusOm,
            'excludeSmartphones' => $this->excludeSmartphones,
            'excludeActionCams' => $this->excludeActionCams,
            'lensAliases' => $this->lensAliases,
            'lensAliasCount' => count($this->aliasMap),
        ];
    }

    public static function aliasKey(string $s): string {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
    }

    /**
     * One alias per line: "raw EXIF value = display name". '#' starts a comment line.
     *
     * @return array<string,string>
     */
    private static function parseAliases(string $text): array {
        $map = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $raw = trim(substr($line, 0, $pos));
            $name = trim(substr($line, $pos + 1));
            if ($raw !== '' && $name !== '') {
                $map[self::aliasKey($raw)] = mb_substr($name, 0, 120);
            }
        }
        return $map;
    }
}
