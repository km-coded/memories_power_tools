<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\Http\Client\IClientService;
use OCP\IConfig;

/**
 * The lens database of Lensfun (https://github.com/lensfun/lensfun, data under CC BY-SA 3.0).
 * Only the names and the focal / aperture ranges are used here. The lens profiles (distortion, TCA,
 * vignetting) are left in the database for later use.
 *
 * Stored as a compact JSON file in the Nextcloud data directory, filled by
 * "occ memories_power_tools:lensfun:update".
 */
final class LensfunDb {
    private const SOURCE = 'https://codeload.github.com/lensfun/lensfun/zip/refs/heads/master';
    private const MAX_RESULTS = 25;

    /** @var list<array{maker:string,model:string,mount:string,fmin:float,fmax:float,amin:float,amax:float}>|null */
    private ?array $cache = null;

    public function __construct(private IConfig $config, private IClientService $http) {
    }

    private function file(): string {
        return rtrim((string)$this->config->getSystemValue('datadirectory', ''), '/') . '/memories_power_tools/lensfun.json';
    }

    public function available(): bool {
        return is_file($this->file());
    }

    /** @return array{available:bool,lenses:int,updated:?string} */
    public function status(): array {
        if (!$this->available()) {
            return ['available' => false, 'lenses' => 0, 'updated' => null];
        }
        $data = json_decode((string)file_get_contents($this->file()), true);
        return [
            'available' => true,
            'lenses' => is_array($data['lenses'] ?? null) ? count($data['lenses']) : 0,
            'updated' => is_string($data['updated'] ?? null) ? $data['updated'] : null,
        ];
    }

    /**
     * Downloads the Lensfun repository archive and keeps the lens definitions.
     *
     * @return int number of lenses stored
     * @throws \RuntimeException
     */
    /** @return array{files:list<array{file:string,xml:bool,lenses:int,elements:int}>,lenses:int} */
    public function diagnose(): array {
        $tmp = tempnam(sys_get_temp_dir(), 'lensfun');
        $files = [];
        $total = 0;
        try {
            $this->http->newClient()->get(self::SOURCE, ['sink' => $tmp, 'timeout' => 120]);
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new \RuntimeException('The Lensfun archive could not be opened.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (!preg_match('~/data/db/[^/]+\.xml$~', $name)) {
                    continue;
                }
                $xml = (string)$zip->getFromIndex($i);
                $doc = @simplexml_load_string($xml);
                $n = $doc === false ? 0 : count(self::parse($xml));
                $total += $n;
                $files[] = ['file' => basename($name), 'xml' => $doc !== false, 'lenses' => $n, 'elements' => $doc === false ? 0 : count($doc->lens)];
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }
        return ['files' => $files, 'lenses' => $total];
    }

    public function update(): int {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('PHP zip extension is missing.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'lensfun');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create a temporary file.');
        }
        try {
            $this->http->newClient()->get(self::SOURCE, ['sink' => $tmp, 'timeout' => 120]);
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new \RuntimeException('The Lensfun archive could not be opened.');
            }
            $lenses = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (!preg_match('~/data/db/[^/]+\.xml$~', $name)) {
                    continue;
                }
                $xml = $zip->getFromIndex($i);
                if (is_string($xml)) {
                    foreach (self::parse($xml) as $l) {
                        $lenses[] = $l;
                    }
                }
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }
        if ($lenses === []) {
            throw new \RuntimeException('No lenses found in the Lensfun data.');
        }
        $lenses = self::merge($lenses);
        $dir = dirname($this->file());
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->file(), json_encode([
            'updated' => gmdate('c'),
            'source' => 'lensfun/lensfun (CC BY-SA 3.0)',
            'lenses' => $lenses,
        ], JSON_UNESCAPED_UNICODE));
        $this->cache = null;
        return count($lenses);
    }

    /**
     * Lens definitions of one Lensfun file. The focal length of a lens is not a <focal> element in Lensfun:
     * it is the focal attribute of its calibration data (distortion, tca, vignetting). The widest aperture is
     * the smallest aperture value of the vignetting data. Older compact-camera entries may use <focal>.
     *
     * @return list<array{maker:string,model:string,mount:string,fmin:float,fmax:float,amin:float,amax:float}>
     */
    public static function parse(string $xml): array {
        $doc = @simplexml_load_string($xml);
        if ($doc === false) {
            return [];
        }
        $out = [];
        foreach ($doc->lens as $lens) {
            $model = self::plain($lens->model ?? null);
            $maker = self::plain($lens->maker ?? null);
            if ($model === '' || $maker === '') {
                continue;
            }
            $focals = [];
            $apertures = [];
            foreach ($lens->xpath('.//*[@focal]') ?: [] as $el) {
                $f = (float)$el['focal'];
                if ($f > 0) {
                    $focals[] = $f;
                }
                if (isset($el['aperture']) && (float)$el['aperture'] > 0) {
                    $apertures[] = (float)$el['aperture'];
                }
            }
            if ($focals === [] && isset($lens->focal)) {
                // compact-camera style entries
                $min = (float)($lens->focal['min'] ?? $lens->focal['value'] ?? 0);
                $max = (float)($lens->focal['max'] ?? $lens->focal['value'] ?? 0);
                if ($min > 0) {
                    $focals = [$min, $max > 0 ? $max : $min];
                }
                if (isset($lens->aperture)) {
                    $apertures[] = (float)($lens->aperture['min'] ?? $lens->aperture['value'] ?? 0);
                }
            }
            if ($focals === []) {
                continue;
            }
            $aps = array_filter($apertures, static fn (float $x): bool => $x > 0);
            $amin = $aps === [] ? 0.0 : min($aps);
            $out[] = [
                'maker' => $maker,
                'model' => $model,
                'mount' => (string)($lens->mount ?? ''),
                'fmin' => min($focals),
                'fmax' => max($focals),
                'amin' => $amin,
                'amax' => $amin,
            ];
        }
        return $out;
    }

    /**
     * Same maker and model appear once per crop factor in Lensfun: merge them into one lens with the full range.
     *
     * @param list<array{maker:string,model:string,mount:string,fmin:float,fmax:float,amin:float,amax:float}> $lenses
     * @return list<array{maker:string,model:string,mount:string,fmin:float,fmax:float,amin:float,amax:float}>
     */
    public static function merge(array $lenses): array {
        $map = [];
        foreach ($lenses as $l) {
            $k = $l['maker'] . '|' . $l['model'];
            if (!isset($map[$k])) {
                $map[$k] = $l;
                continue;
            }
            $m = &$map[$k];
            $m['fmin'] = min($m['fmin'], $l['fmin']);
            $m['fmax'] = max($m['fmax'], $l['fmax']);
            if ($l['amin'] > 0 && ($m['amin'] === 0.0 || $l['amin'] < $m['amin'])) {
                $m['amin'] = $l['amin'];
                $m['amax'] = $l['amin'];
            }
            unset($m);
        }
        return array_values($map);
    }

    /** text of an element without a language attribute */
    private static function plain(mixed $el): string {
        if ($el === null) {
            return '';
        }
        foreach ($el as $node) {
            if ((string)($node['lang'] ?? '') === '') {
                return trim((string)$node);
            }
        }
        return trim((string)$el);
    }

    /**
     * Lenses whose maker or model contains every word of $query.
     *
     * @return list<array{name:string,fmin:float,fmax:float,amin:float,amax:float}>
     */
    /** "Tamron" + "Tamron 28-200mm" -> "Tamron 28-200mm", "Samyang" + "24mm F3.5" -> "Samyang 24mm F3.5" */
    public static function displayName(string $maker, string $model): string {
        if ($maker !== '' && stripos($model, $maker) === 0) {
            return $model;
        }
        return trim($maker . ' ' . $model);
    }

    public function search(string $query): array {
        if ($this->cache === null) {
            $data = $this->available() ? json_decode((string)file_get_contents($this->file()), true) : null;
            $this->cache = is_array($data['lenses'] ?? null) ? $data['lenses'] : [];
        }
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($query))) ?: []));
        $out = [];
        foreach ($this->cache as $l) {
            $hay = mb_strtolower($l['maker'] . ' ' . $l['model']);
            $ok = true;
            foreach ($words as $w) {
                if (!str_contains($hay, $w)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $out[] = [
                    'name' => self::displayName($l['maker'], $l['model']),
                    'fmin' => $l['fmin'], 'fmax' => $l['fmax'],
                    'amin' => $l['amin'], 'amax' => $l['amax'],
                ];
                if (count($out) >= self::MAX_RESULTS) {
                    break;
                }
            }
        }
        return $out;
    }
}
