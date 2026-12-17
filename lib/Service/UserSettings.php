<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Per-user options. Immutable; all free-form values are sanitised in the constructor.
 */
final class UserSettings {
    public const LENS_ALIASES_MAX = 20000;
    public const MERGED_OLYMPUS = 'Olympus / OM System';

    /** fields of the EXIF line in the photo viewer, in display order */
    public const INFO_FIELDS = ['camera', 'lens', 'focal', 'aperture', 'shutter', 'iso', 'date'];
    public const DEFAULT_INFO_FIELDS = ['camera', 'lens', 'focal', 'aperture', 'shutter', 'iso'];
    /** Opens the folder of the photo in Memories. A link to the single photo cannot be built reliably (the day id in Memories' links does not match the index). */
    public const DEFAULT_MEMORIES_LINK = '{memories}/folders/{folder}';
    /** defaults of earlier versions that did not open the photo; replaced by the current default */
    private const OLD_DEFAULT_MEMORIES_LINKS = [
        '{memories}/folders/{folder}#v={id}',
        '{memories}/folders/{folder}#v/{folderid}/{id}',
        '{memories}/folders/{folder}#v/{dayid}/{id}',
    ];

    /** @var array<string,string> normalised raw value => display name */
    private array $aliasMap;

    public readonly string $lightboxInfo;
    /** @var list<string> */
    public readonly array $infoFields;
    public readonly string $openWith;
    public readonly string $memoriesLink;
    public readonly string $memoriesRoot;
    public readonly string $rawMode;
    public readonly string $editedMode;

    /**
     * @param list<string> $infoFields
     */
    public function __construct(
        public readonly bool $mergeOlympusOm = true,
        public readonly bool $excludeSmartphones = false,
        public readonly bool $excludeActionCams = false,
        public readonly string $lensAliases = '',
        public readonly bool $includeShared = true,
        public readonly bool $useExifIndex = true,
        string $lightboxInfo = 'below',
        array $infoFields = self::DEFAULT_INFO_FIELDS,
        string $openWith = 'files',
        string $memoriesLink = self::DEFAULT_MEMORIES_LINK,
        string $memoriesRoot = '',
        string $rawMode = 'separate',
        string $editedMode = 'off',
    ) {
        $this->aliasMap = self::parseAliases($lensAliases);

        $this->lightboxInfo = in_array($lightboxInfo, ['off', 'below', 'above'], true) ? $lightboxInfo : 'below';
        $this->infoFields = array_values(array_filter(
            self::INFO_FIELDS,
            static fn (string $f): bool => in_array($f, $infoFields, true),
        ));
        $this->openWith = $openWith === 'memories' ? 'memories' : 'files';

        // the link ends up in an href: only same-site paths, the {memories} placeholder or http(s) are allowed
        $link = trim($memoriesLink);
        if (in_array($link, self::OLD_DEFAULT_MEMORIES_LINKS, true)) {
            $link = self::DEFAULT_MEMORIES_LINK;
        }
        $this->memoriesLink = ($link !== '' && mb_strlen($link) <= 300 && preg_match('~^(\{memories\}|/|https?://)~', $link) === 1)
            ? $link
            : self::DEFAULT_MEMORIES_LINK;

        $this->rawMode = in_array($rawMode, ['separate', 'jpg', 'raw', 'pair'], true) ? $rawMode : 'separate';
        $this->editedMode = $editedMode === 'prefer' ? 'prefer' : 'off';

        // optional override of the Memories root folder (relative to the user's files, no ".." segments)
        $root = trim(trim($memoriesRoot), '/');
        $this->memoriesRoot = ($root !== '' && mb_strlen($root) <= 200 && !preg_match('~(^|/)\.\.(/|$)~', $root)) ? $root : '';
    }

    /** Display name for a raw lens value (name or lens code) or null. */
    public function lensAlias(string $raw): ?string {
        return $this->aliasMap[self::aliasKey($raw)] ?? null;
    }

    /**
     * Only the options that change which photos / values are analysed (used for cache keys).
     *
     * @return array<string,mixed>
     */
    public function analysisArray(): array {
        return [
            'mergeOlympusOm' => $this->mergeOlympusOm,
            'excludeSmartphones' => $this->excludeSmartphones,
            'excludeActionCams' => $this->excludeActionCams,
            'lensAliases' => $this->lensAliases,
            'includeShared' => $this->includeShared,
            'useExifIndex' => $this->useExifIndex,
            'rawMode' => $this->rawMode,
            'editedMode' => $this->editedMode,
        ];
    }

    /** @return array<string,mixed> */
    public function toArray(): array {
        return $this->analysisArray() + [
            'lensAliasCount' => count($this->aliasMap),
            'lightboxInfo' => $this->lightboxInfo,
            'infoFields' => $this->infoFields,
            'openWith' => $this->openWith,
            'memoriesLink' => $this->memoriesLink,
            'memoriesRoot' => $this->memoriesRoot,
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
