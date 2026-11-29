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

    public function fromExif(array $exif, mixed $datetaken = null, mixed $epoch = null): Shot {
        $make = $this->cleanMake($this->str($exif['Make'] ?? null) ?? '');
        $model = $this->cleanModel($this->str($exif['Model'] ?? null) ?? '', $make);
        $body = trim($make . ' ' . $model);

        $aperture = $this->number($exif['FNumber'] ?? $exif['Aperture'] ?? null);
        if ($aperture === null) {
            $apex = $this->number($exif['ApertureValue'] ?? null);
            $aperture = $apex !== null ? 2 ** ($apex / 2) : null;
        }

        return new Shot(
            body: $body !== '' ? $body : null,
            make: $make !== '' ? $make : null,
            model: $model !== '' ? $model : null,
            lens: $this->lens($exif),
            focal: $this->range($this->number($exif['FocalLength'] ?? null), 1.0, 3000.0),
            focal35: $this->range(
                $this->number($exif['FocalLengthIn35mmFormat'] ?? $exif['FocalLengthIn35mmFilm'] ?? null),
                1.0,
                3000.0,
            ),
            aperture: $this->range($aperture, 0.7, 128.0),
            iso: $this->iso($exif['ISO'] ?? $exif['ISOSpeedRatings'] ?? null),
            shutter: $this->range($this->number($exif['ExposureTime'] ?? $exif['ShutterSpeed'] ?? null), 0.000001, 3600.0),
            timestamp: $this->timestamp($datetaken, $epoch),
        );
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

    private function lens(array $exif): ?string {
        foreach (['LensModel', 'Lens', 'LensType', 'LensID'] as $key) {
            $v = $this->str($exif[$key] ?? null);
            if ($v !== null && !$this->isJunkLens($v)) {
                return $v;
            }
        }
        return null;
    }

    private function isJunkLens(string $v): bool {
        return is_numeric($v) || preg_match('~^(unknown|none|n/a|-+|\?+)$~i', $v) === 1;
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
