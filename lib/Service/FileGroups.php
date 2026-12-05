<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Result of pairing RAW and JPEG files: which file ids are hidden because another file of the
 * same shot represents them, and which companion / badge a representative carries.
 */
final class FileGroups {
    /**
     * @param array<int,true> $hidden
     * @param array<int,int> $companion representative id => companion id (RAW id in "pair" mode, preview JPEG id in "raw" mode)
     * @param array<int,list<string>> $badges short markers shown top-right on the thumbnail (EDIT, +RAW, +JPG)
     */
    public function __construct(
        private array $hidden = [],
        private array $companion = [],
        private array $badges = [],
    ) {
    }

    public static function none(): self {
        return new self();
    }

    public function isHidden(int $id): bool {
        return isset($this->hidden[$id]);
    }

    public function companion(int $id): ?int {
        return $this->companion[$id] ?? null;
    }

    /** @return list<string> */
    public function badges(int $id): array {
        return $this->badges[$id] ?? [];
    }

    public function hiddenCount(): int {
        return count($this->hidden);
    }
}
