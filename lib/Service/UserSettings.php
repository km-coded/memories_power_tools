<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Per-user options. Immutable; all free-form values are sanitised in the constructor.
 */
final class UserSettings {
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
        public readonly bool $includeShared = true,
        public readonly bool $useExifIndex = true,
        public readonly bool $metaButtonAlways = false,
        string $lightboxInfo = 'below',
        array $infoFields = self::DEFAULT_INFO_FIELDS,
        string $openWith = 'files',
        string $memoriesLink = self::DEFAULT_MEMORIES_LINK,
        string $memoriesRoot = '',
        string $rawMode = 'separate',
        string $editedMode = 'off',
    ) {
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
            'includeShared' => $this->includeShared,
            'useExifIndex' => $this->useExifIndex,
            'metaButtonAlways' => $this->metaButtonAlways,
            'rawMode' => $this->rawMode,
            'editedMode' => $this->editedMode,
        ];
    }

    /** @return array<string,mixed> */
    public function toArray(): array {
        return $this->analysisArray() + [
            'lightboxInfo' => $this->lightboxInfo,
            'infoFields' => $this->infoFields,
            'openWith' => $this->openWith,
            'memoriesLink' => $this->memoriesLink,
            'memoriesRoot' => $this->memoriesRoot,
        ];
    }
}
