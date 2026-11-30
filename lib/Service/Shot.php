<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * One photo, reduced to the fields the analytics need.
 */
final class Shot {
    public function __construct(
        public readonly ?string $body,
        public readonly ?string $make,
        public readonly ?string $model,
        public readonly ?string $lens,
        public readonly ?float $focal,
        public readonly ?float $focal35,
        public readonly ?float $aperture,
        public readonly ?int $iso,
        public readonly ?float $shutter,
        public readonly ?int $timestamp,
        public readonly string $device = DeviceClassifier::CAMERA,
    ) {
    }

    public function year(): ?int {
        return $this->timestamp === null ? null : (int)gmdate('Y', $this->timestamp);
    }

    /** Exposure value normalised to ISO 100 ("how bright was the scene"). */
    public function ev100(): ?float {
        if ($this->aperture === null || $this->shutter === null || $this->iso === null) {
            return null;
        }
        if ($this->aperture <= 0 || $this->shutter <= 0 || $this->iso <= 0) {
            return null;
        }
        return log(($this->aperture ** 2) / $this->shutter, 2) - log($this->iso / 100, 2);
    }
}
