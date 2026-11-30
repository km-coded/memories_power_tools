<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

/**
 * Turns the (messy, vendor-dependent) EXIF JSON stored by Memories into a clean Shot.
 */
final class ExifNormalizer {
    /** substring (lowercase) of the raw Make => clean make name */
    private const MAKES = [
        'olympus' => 'Olympus',
        'om digital' => 'OM System',
        'om system' => 'OM System',
        'sony' => 'Sony',
        'nikon' => 'Nikon',
        'canon' => 'Canon',
        'fujifilm' => 'Fujifilm',
        'panasonic' => 'Panasonic',
        'leica' => 'Leica',
        'pentax' => 'Pentax',
        'ricoh' => 'Ricoh',
        'samsung' => 'Samsung',
        'sigma' => 'Sigma',
        'hasselblad' => 'Hasselblad',
        'apple' => 'Apple',
        'google' => 'Google',
        'xiaomi' => 'Xiaomi',
        'huawei' => 'Huawei',
        'oneplus' => 'OnePlus',
        'dji' => 'DJI',
        'gopro' => 'GoPro',
    ];

    /** lowercase cleaned model => friendly model name */
    private const MODEL_ALIASES = [
        'ilce-1' => 'A1',
        'ilce-7' => 'A7',
        'ilce-7m2' => 'A7 II',
        'ilce-7m3' => 'A7 III',
        'ilce-7m4' => 'A7 IV',
        'ilce-7c' => 'A7C',
        'ilce-7rm2' => 'A7R II',
        'ilce-7rm3' => 'A7R III',
        'ilce-7rm4' => 'A7R IV',
        'ilce-7rm5' => 'A7R V',
        'ilce-7sm2' => 'A7S II',
        'ilce-7sm3' => 'A7S III',
        'ilce-9' => 'A9',
        'ilce-9m2' => 'A9 II',
        'ilce-6000' => 'A6000',
        'ilce-6300' => 'A6300',
        'ilce-6400' => 'A6400',
        'ilce-6500' => 'A6500',
        'ilce-6600' => 'A6600',
        'dsc-rx100' => 'RX100',
        'dsc-rx100m2' => 'RX100 II',
        'dsc-rx100m3' => 'RX100 III',
        'dsc-rx100m4' => 'RX100 IV',
        'dsc-rx100m5' => 'RX100 V',
        'dsc-rx100m5a' => 'RX100 VA',
        'dsc-rx100m6' => 'RX100 VI',
        'dsc-rx100m7' => 'RX100 VII',
    ];

    /** EXIF keys that may carry the lens, in order of preference (names / codes, not LensInfo). */
    private const LENS_KEYS = ['LensModel', 'Lens', 'LensID', 'LensType', 'LensSpec'];

    public function __construct(private DeviceClassifier $classifier) {
    }

    public function fromExif(array $exif, mixed $datetaken = null, mixed $epoch = null, ?UserSettings $settings = null): Shot {
        $settings ??= new UserSettings();

        $rawMake = $this->str($exif['Make'] ?? null) ?? '';
        $brand = $this->cleanMake($rawMake);
        $model = $this->cleanModel($this->str($exif['Model'] ?? null) ?? '', $brand);
        // body keeps the real brand ("Olympus E-M1 Mark II"); only the make filter merges Olympus/OM System
        $body = trim($brand . ' ' . $model);
        $make = ($settings->mergeOlympusOm && ($brand === 'Olympus' || $brand === 'OM System'))
            ? UserSettings::MERGED_OLYMPUS
            : $brand;

        $lens = $this->lens($exif, $brand, $settings);

        $aperture = $this->number($exif['FNumber'] ?? $exif['Aperture'] ?? null);
        if ($aperture === null) {
            $apex = $this->number($exif['ApertureValue'] ?? null);
            $aperture = $apex !== null ? 2 ** ($apex / 2) : null;
        }

        $focal = $this->range($this->number($exif['FocalLength'] ?? null), 1.0, 3000.0);
        $focal35 = $this->range(
            $this->number($exif['FocalLengthIn35mmFormat'] ?? $exif['FocalLengthIn35mmFilm'] ?? null),
            1.0,
            3000.0,
        );
        if ($focal35 === null && $focal !== null) {
            $focal35 = $this->equivalentFocal($exif, $focal);
        }

        return new Shot(
            body: $body !== '' ? $body : null,
            make: $make !== '' ? $make : null,
            model: $model !== '' ? $model : null,
            lens: $lens,
            focal: $focal,
            focal35: $focal35,
            aperture: $this->range($aperture, 0.7, 128.0),
            iso: $this->iso($exif['ISO'] ?? $exif['ISOSpeedRatings'] ?? null),
            shutter: $this->range($this->number($exif['ExposureTime'] ?? $exif['ShutterSpeed'] ?? null), 0.000001, 3600.0),
            timestamp: $this->timestamp($datetaken, $epoch),
            device: $this->classifier->classify($rawMake, $model, $lens),
        );
    }

    /**
     * 35mm-equivalent focal length for bodies that do not write it (e.g. Olympus E-410):
     * uses ScaleFactor35efl, or the sensor diagonal from the Olympus Equipment block.
     */
    private function equivalentFocal(array $exif, float $focal): ?float {
        $scale = $this->number($exif['ScaleFactor35efl'] ?? null);
        if ($scale === null) {
            $diag = $this->number($exif['FocalPlaneDiagonal'] ?? null);
            $scale = ($diag !== null && $diag > 3.0 && $diag < 60.0) ? 43.267 / $diag : null;
        }
        if ($scale === null || $scale < 0.5 || $scale > 12.0) {
            return null;
        }
        return $this->range($focal * $scale, 1.0, 3000.0);
    }

    public function cleanMake(string $make): string {
        $m = trim((string)preg_replace('/\s+/', ' ', $make));
        $lower = strtolower($m);
        foreach (self::MAKES as $needle => $clean) {
            if (str_contains($lower, $needle)) {
                return $clean;
            }
        }
        $m = trim((string)preg_replace('/\b(corporation|corp\.?|co\.?,? ?ltd\.?|ltd\.?|inc\.?|company|imaging)\b/i', '', $m), " ,.");
        $m = trim((string)preg_replace('/\s+/', ' ', $m));
        if ($m !== '' && $m === strtoupper($m) && strlen($m) > 3) {
            $m = ucfirst(strtolower($m));
        }
        return $m;
    }

    public function cleanModel(string $model, string $cleanMake): string {
        $m = trim((string)preg_replace('/\s+/', ' ', $model));
        if ($m === '') {
            return '';
        }
        if ($cleanMake !== '' && stripos($m, $cleanMake) === 0) {
            $m = ltrim(substr($m, strlen($cleanMake)), ' -_');
        }
        // "E-M1MarkII" => "E-M1 Mark II"
        $m = (string)preg_replace('/(?<=\S)Mark(?=[IVX]+\b)/', ' Mark ', $m);
        $m = trim((string)preg_replace('/\s+/', ' ', $m));

        return self::MODEL_ALIASES[strtolower($m)] ?? $m;
    }

    public function number(mixed $v): ?float {
        if (is_int($v) || is_float($v)) {
            return is_finite((float)$v) ? (float)$v : null;
        }
        if (is_array($v)) {
            if (count($v) === 2 && is_numeric($v[0] ?? null) && is_numeric($v[1] ?? null)) {
                $den = (float)$v[1];
                return $den != 0.0 ? (float)$v[0] / $den : null;
            }
            return $v === [] ? null : $this->number(reset($v));
        }
        if (!is_string($v)) {
            return null;
        }
        $s = trim($v);
        if (preg_match('~^(-?\d+(?:\.\d+)?)\s*/\s*(\d+(?:\.\d+)?)~', $s, $m) === 1) {
            $den = (float)$m[2];
            return $den > 0 ? (float)$m[1] / $den : null;
        }
        if (preg_match('~-?\d+(?:\.\d+)?~', $s, $m) === 1) {
            return (float)$m[0];
        }
        return null;
    }

    private function range(?float $v, float $min, float $max): ?float {
        return ($v !== null && $v >= $min && $v <= $max) ? $v : null;
    }

    private function iso(mixed $v): ?int {
        if (is_array($v)) {
            $v = reset($v);
        }
        $n = $this->number($v);
        return ($n !== null && $n >= 6 && $n <= 4000000) ? (int)round($n) : null;
    }

    private function lens(array $exif, string $brand, UserSettings $settings): ?string {
        $candidates = [];
        foreach (self::LENS_KEYS as $key) {
            $v = $this->str($exif[$key] ?? null);
            if ($v !== null) {
                $candidates[] = $v;
            }
        }

        // 1. user alias table wins (raw name or lens code => display name)
        foreach ($candidates as $c) {
            $alias = $settings->lensAlias($c);
            if ($alias !== null) {
                return $alias;
            }
        }
        // 2. a real lens name
        foreach ($candidates as $c) {
            if (!$this->isJunkLens($c) && !$this->isLensCode($c) && !$this->isSpecOnly($c)) {
                return $c;
            }
        }
        // 3. Olympus-style numeric lens type ("0 22 10"): keep it distinct, add the spec when known
        $spec = $this->equipmentSpec($exif) ?? $this->describeLensInfo($exif['LensInfo'] ?? null);
        foreach ($candidates as $c) {
            if ($this->isLensCode($c) && $c !== '0 0 0') {
                return $spec !== null
                    ? trim($brand . ' ' . $spec) . ' · code ' . $c
                    : trim($brand . ' lens code ' . $c);
            }
        }
        // 4. last resort: only a spec is known (bare "12.0 - 40.0 mm", Olympus Equipment fields, LensInfo)
        foreach ($candidates as $c) {
            if ($this->isSpecOnly($c)) {
                return trim($brand . ' ' . $c);
            }
        }
        return $spec !== null ? trim($brand . ' ' . $spec) : null;
    }

    /**
     * Olympus Equipment block (older bodies such as the E-410 only write the lens here):
     * MinFocalLength / MaxFocalLength / MaxApertureAtMinFocal / MaxApertureAtMaxFocal.
     */
    private function equipmentSpec(array $exif): ?string {
        $min = $this->number($exif['MinFocalLength'] ?? null);
        $max = $this->number($exif['MaxFocalLength'] ?? null);
        if ($min === null || $max === null || $min <= 0 || $max < $min) {
            return null;
        }
        return $this->specText(
            $min,
            $max,
            $this->number($exif['MaxApertureAtMinFocal'] ?? null),
            $this->number($exif['MaxApertureAtMaxFocal'] ?? null),
        );
    }

    private function specText(float $min, float $max, ?float $fa, ?float $fb): string {
        $fmt = static fn (float $x): string => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.');
        $desc = $fmt($min) === $fmt($max) ? $fmt($min) . 'mm' : $fmt($min) . '–' . $fmt($max) . 'mm';
        if ($fa !== null && $fa > 0) {
            $desc .= ' f/' . $fmt($fa);
            if ($fb !== null && $fb > 0 && $fmt($fb) !== $fmt($fa)) {
                $desc .= '–' . $fmt($fb);
            }
        }
        return $desc;
    }

    private function isLensCode(string $v): bool {
        return preg_match('/^\d+ \d+ \d+$/', $v) === 1;
    }

    private function isJunkLens(string $v): bool {
        return is_numeric($v) || preg_match('~^(unknown|none|n/a|-+|\?+)$~i', $v) === 1;
    }

    /** LensInfo: "min max fmin fmax" -> "12-40mm f/2.8" (no brand) */
    private function describeLensInfo(mixed $v): ?string {
        $text = is_array($v) ? implode(' ', array_map('strval', array_filter($v, 'is_scalar'))) : (is_scalar($v) ? (string)$v : '');
        if (preg_match_all('~\d+(?:\.\d+)?~', $text, $m) < 2) {
            return null;
        }
        $n = array_map('floatval', $m[0]);
        if ($n[0] <= 0 || $n[1] < $n[0]) {
            return null;
        }
        return $this->specText($n[0], $n[1], $n[2] ?? null, $n[3] ?? null);
    }

    private function isSpecOnly(string $v): bool {
        return preg_match('/^\d+(?:\.\d+)?(?:\s*-\s*\d+(?:\.\d+)?)?\s*mm$/i', $v) === 1;
    }

    private function isLensCode(string $v): bool {
        return preg_match('/^\d+ \d+ \d+$/', $v) === 1;
    }

    private function isJunkLens(string $v): bool {
        return is_numeric($v) || preg_match('~^(unknown|none|n/a|-+|\?+)$~i', $v) === 1;
    }

    private function describeLensInfo(mixed $v, string $brand): ?string {
        $text = is_array($v) ? implode(' ', array_map('strval', array_filter($v, 'is_scalar'))) : (is_scalar($v) ? (string)$v : '');
        if (preg_match_all('~\d+(?:\.\d+)?~', $text, $m) < 2) {
            return null;
        }
        $n = array_map('floatval', $m[0]);
        if ($n[0] <= 0) {
            return null;
        }
        $fmt = static fn (float $x): string => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.');
        $desc = $n[0] === $n[1] ? $fmt($n[0]) . 'mm' : $fmt($n[0]) . '–' . $fmt($n[1]) . 'mm';
        if (isset($n[2]) && $n[2] > 0) {
            $desc .= ' f/' . $fmt($n[2]);
            if (isset($n[3]) && $n[3] > 0 && $n[3] !== $n[2]) {
                $desc .= '–' . $fmt($n[3]);
            }
        }
        return trim($brand . ' ' . $desc);
    }

    private function str(mixed $v): ?string {
        if (!is_string($v) && !is_int($v) && !is_float($v)) {
            return null;
        }
        $s = mb_scrub((string)$v);
        $s = (string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s);
        $s = trim((string)preg_replace('/\s+/', ' ', $s));
        return $s === '' ? null : mb_substr($s, 0, 120);
    }

    private function timestamp(mixed $datetaken, mixed $epoch): ?int {
        $ts = null;
        if (is_string($datetaken) && $datetaken !== '') {
            // Memories stores the camera's local wall-clock time as if it were UTC.
            $t = strtotime($datetaken . ' UTC');
            $ts = $t === false ? null : $t;
        }
        if ($ts === null && is_numeric($epoch) && (int)$epoch > 0) {
            $ts = (int)$epoch;
        }
        // Reject unset camera clocks (1970, 1980, ...)
        return ($ts !== null && $ts >= 631152000) ? $ts : null;
    }
}
