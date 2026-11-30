<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Heuristic: is this photo from a regular camera, a smartphone/tablet or an action cam?
 * Based on EXIF make / model / lens text, so it is a best guess, not a database.
 */
final class DeviceClassifier {
    public const CAMERA = 'camera';
    public const SMARTPHONE = 'smartphone';
    public const ACTION = 'action';

    /** substrings of the lowercase raw Make that are (practically) phone-only brands */
    private const PHONE_BRANDS = [
        'apple', 'google', 'xiaomi', 'huawei', 'oneplus', 'oppo', 'vivo', 'realme', 'honor',
        'motorola', 'nokia', 'hmd', 'fairphone', 'htc', 'zte', 'meizu', 'blackberry', 'tecno',
        'infinix', 'lg electronics', 'nothing', 'asus', 'lenovo',
    ];

    /** action cams (DJI also covers drones) */
    private const ACTION_BRANDS = [
        'gopro', 'insta360', 'arashi', 'garmin', 'akaso', 'sjcam', 'yi technology', 'campark', 'dji',
    ];

    public function classify(string $rawMake, string $model, ?string $lens): string {
        $make = mb_strtolower($rawMake);

        foreach (self::ACTION_BRANDS as $b) {
            if (str_contains($make, $b)) {
                return self::ACTION;
            }
        }
        if (str_contains($make, 'sony') && preg_match('/^(FDR-|HDR-A[SZ])/i', $model) === 1) {
            return self::ACTION;
        }

        foreach (self::PHONE_BRANDS as $b) {
            if (str_contains($make, $b)) {
                return self::SMARTPHONE;
            }
        }
        if (str_contains($make, 'samsung') && preg_match('/^(SM-|GT-|SGH-|SCH-|SHV-|SHW-|SPH-|SC-|SCV)/i', $model) === 1) {
            return self::SMARTPHONE;
        }
        if (str_contains($make, 'sony')
            && preg_match('/^(XQ-|SO-|SOV|SOG|[A-Z]\d{4}[A-Z]?$|LT\d{2}|ST\d{2}|MT\d{2})/', $model) === 1) {
            return self::SMARTPHONE;
        }
        if ($lens !== null && preg_match('/\b(back|rear|front|ultra[- ]?wide|telephoto|main)( [\w-]+){0,3} camera\b/i', $lens) === 1) {
            return self::SMARTPHONE;
        }

        return self::CAMERA;
    }
}
