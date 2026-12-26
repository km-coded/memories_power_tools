<?php
declare(strict_types=1);

/**
 * Checks for the logic that does not need Nextcloud: `php tests/run.php`
 * Exit code 0 = everything passed.
 */

use OCA\MemoriesPowerTools\Service\DeviceClassifier;
use OCA\MemoriesPowerTools\Service\ExifIndexService;
use OCA\MemoriesPowerTools\Service\ExifNormalizer;
use OCA\MemoriesPowerTools\Service\FileGroupingService;
use OCA\MemoriesPowerTools\Service\LensCorrections;
use OCA\MemoriesPowerTools\Service\LensfunDb;
use OCA\MemoriesPowerTools\Service\PhotoFixes;
use OCA\MemoriesPowerTools\Service\MemoriesExifRepository;
use OCA\MemoriesPowerTools\Service\Scales;
use OCA\MemoriesPowerTools\Service\Shot;
use OCA\MemoriesPowerTools\Service\UserSettings;

spl_autoload_register(static function (string $class): void {
    $prefix = 'OCA\\MemoriesPowerTools\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/../lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$GLOBALS['mpt_total'] = 0;
$GLOBALS['mpt_failed'] = [];

function check(string $name, bool $ok, string $detail = ''): void {
    $GLOBALS['mpt_total']++;
    if (!$ok) {
        $GLOBALS['mpt_failed'][] = $name . ($detail !== '' ? ' -> ' . $detail : '');
    }
}

function same(string $name, mixed $expected, mixed $actual): void {
    check($name, $expected === $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function near(string $name, float $expected, ?float $actual, float $eps = 0.01): void {
    check($name, $actual !== null && abs($expected - $actual) <= $eps, 'expected ' . $expected . ', got ' . var_export($actual, true));
}

/** call a private method without a constructor (the classes need Nextcloud services to be constructed) */
function callPrivate(string $class, string $method, mixed ...$args): mixed {
    $obj = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $m = new ReflectionMethod($class, $method);
    $m->setAccessible(true);
    return $m->invoke($obj, ...$args);
}

// ---------------------------------------------------------------- scales and labels
same('aperture label 1.8', 'f/1.8', Scales::apertureLabel(1.8));
same('aperture label 2', 'f/2', Scales::apertureLabel(2.0));
same('aperture label 22', 'f/22', Scales::apertureLabel(22.0));
same('shutter label 1/250', '1/250', Scales::shutterLabel(1 / 250));
same('shutter label 1/8000', '1/8000', Scales::shutterLabel(1 / 8000));
same('shutter label 1/3', '1/3', Scales::shutterLabel(1 / 3));
same('shutter label 0.5 s', '0.5"', Scales::shutterLabel(0.5));
same('shutter label 1 s', '1"', Scales::shutterLabel(1.0));
same('shutter label 30 s', '30"', Scales::shutterLabel(30.0));
same('focal bucket 18 mm', 2, Scales::focalBucket(18.0));
same('focal bucket 18.5 mm', 3, Scales::focalBucket(18.5));
same('focal bucket 700 mm', 15, Scales::focalBucket(700.0));
same('focal label first', '≤10', Scales::focalLabel(0));
same('focal label 15-18', '15–18', Scales::focalLabel(2));
same('focal label last', '>600', Scales::focalLabel(15));
same('nearest ISO exact', array_search(3200, Scales::ISO, true), Scales::nearest(Scales::ISO, 3200.0));
same('nearest ISO 90 -> 100', array_search(100, Scales::ISO, true), Scales::nearest(Scales::ISO, 90.0));
same('nearest ISO below range', 0, Scales::nearest(Scales::ISO, 1.0));
same('nearest ISO above range', count(Scales::ISO) - 1, Scales::nearest(Scales::ISO, 9999999.0));
same('median', 5, Scales::median([3 => 1, 5 => 1, 7 => 1]));
same('median empty', null, Scales::median([]));
same('top list', [['value' => 25, 'count' => 9], ['value' => 35, 'count' => 3]], Scales::top(['25' => 9, '50' => 3, '35' => 3], 2));
same('bars fill gaps', [5, 0, 1], array_map(static fn (array $b): int => $b['count'], Scales::bars([2 => 5, 4 => 1], static fn (int $i): string => 'L' . $i)));

// ---------------------------------------------------------------- device detection
$dc = new DeviceClassifier();
same('iPhone', DeviceClassifier::SMARTPHONE, $dc->classify('Apple', 'iPhone 12', null));
same('Samsung phone', DeviceClassifier::SMARTPHONE, $dc->classify('SAMSUNG', 'SM-G991B', null));
same('Samsung NX camera', DeviceClassifier::CAMERA, $dc->classify('SAMSUNG', 'NX1', null));
same('Sony camera', DeviceClassifier::CAMERA, $dc->classify('SONY', 'ILCE-7M2', null));
same('Sony Xperia', DeviceClassifier::SMARTPHONE, $dc->classify('SONY', 'F5321', null));
same('Sony action cam', DeviceClassifier::ACTION, $dc->classify('SONY', 'FDR-X3000', null));
same('GoPro', DeviceClassifier::ACTION, $dc->classify('GoPro', 'HERO10 Black', null));
same('Olympus E-410', DeviceClassifier::CAMERA, $dc->classify('OLYMPUS IMAGING CORP.', 'E-410', null));
same('phone by lens name', DeviceClassifier::SMARTPHONE, $dc->classify('', 'unknown', 'iPhone 12 back dual wide camera 4.2mm f/1.6'));
same('normal lens is not a phone', DeviceClassifier::CAMERA, $dc->classify('SONY', 'ILCE-7M2', 'FE 24-70mm F2.8 GM'));

// ---------------------------------------------------------------- settings sanitising
$s = new UserSettings();
same('default raw mode', 'separate', $s->rawMode);
same('default edited mode', 'off', $s->editedMode);
same('default viewer line', 'below', $s->lightboxInfo);
same('default open with', 'files', $s->openWith);
same('default link', UserSettings::DEFAULT_MEMORIES_LINK, $s->memoriesLink);
same('javascript: link rejected', UserSettings::DEFAULT_MEMORIES_LINK, (new UserSettings(memoriesLink: 'javascript:alert(1)'))->memoriesLink);
same('old default link migrated', UserSettings::DEFAULT_MEMORIES_LINK, (new UserSettings(memoriesLink: '{memories}/folders/{folder}#v={id}'))->memoriesLink);
same('old folder-id link migrated', UserSettings::DEFAULT_MEMORIES_LINK, (new UserSettings(memoriesLink: '{memories}/folders/{folder}#v/{folderid}/{id}'))->memoriesLink);
same('own https link kept', 'https://example.org/a', (new UserSettings(memoriesLink: 'https://example.org/a'))->memoriesLink);
same('info fields keep canonical order', ['camera', 'iso'], (new UserSettings(infoFields: ['iso', 'camera', 'bogus']))->infoFields);
same('unknown raw mode', 'separate', (new UserSettings(rawMode: 'weird'))->rawMode);
same('raw mode pair', 'pair', (new UserSettings(rawMode: 'pair'))->rawMode);
same('unknown edited mode', 'off', (new UserSettings(editedMode: 'x'))->editedMode);
same('memories root trimmed', 'Bilder', (new UserSettings(memoriesRoot: ' /Bilder/ '))->memoriesRoot);
same('memories root with ..', '', (new UserSettings(memoriesRoot: '../etc'))->memoriesRoot);
check('analysis keys have no alias rules', !array_key_exists('lensAliases', (new UserSettings())->analysisArray()));

// ---------------------------------------------------------------- normalizer: lens, 35mm, names
$norm = new ExifNormalizer(new DeviceClassifier());

// Olympus E-410 with the fields of the EXIF index merged in
$e410 = $norm->fromExif([
    'Make' => 'OLYMPUS IMAGING CORP.', 'Model' => 'E-410', 'FocalLength' => 83, 'FNumber' => 4.8,
    'ExposureTime' => '1/6', 'ISO' => 100,
    'LensID' => 'Olympus Zuiko Digital ED 40-150mm F4.0-5.6', 'LensType' => 'Olympus Zuiko Digital ED 40-150mm F4.0-5.6',
    'ScaleFactor35efl' => 2.0, 'MinFocalLength' => 40, 'MaxFocalLength' => 150,
], '2008-09-08 18:36:25');
same('E-410 body', 'Olympus E-410', $e410->body);
same('E-410 make (merged)', UserSettings::MERGED_OLYMPUS, $e410->make);
same('E-410 model', 'E-410', $e410->model);
same('E-410 lens from LensID', 'Olympus Zuiko Digital ED 40-150mm F4.0-5.6', $e410->lens);
near('E-410 focal', 83.0, $e410->focal);
near('E-410 35mm equivalent from scale factor', 166.0, $e410->focal35);
near('E-410 shutter 1/6', 1 / 6, $e410->shutter, 0.0001);
same('E-410 ISO', 100, $e410->iso);
same('E-410 date taken', '2008-09-08 18:36', $e410->timestamp === null ? null : gmdate('Y-m-d H:i', $e410->timestamp));
same('E-410 device', DeviceClassifier::CAMERA, $e410->device);

// only a numeric lens type plus the equipment spec
$code = $norm->fromExif([
    'Make' => 'OLYMPUS IMAGING CORP.', 'Model' => 'E-410', 'FocalLength' => 18, 'LensType' => '0 35 0',
    'MinFocalLength' => 14, 'MaxFocalLength' => 42, 'MaxApertureAtMinFocal' => 3.5, 'MaxApertureAtMaxFocal' => 5.6,
    'FocalPlaneDiagonal' => 21.6,
]);
same('lens code with spec', 'Olympus 14–42mm f/3.5–5.6 · code 0 35 0', $code->lens);
near('35mm equivalent from the sensor diagonal', 36.06, $code->focal35, 0.1);

$ep5 = $norm->fromExif(['Make' => 'OLYMPUS IMAGING CORP.', 'Model' => 'E-P5', 'LensModel' => 'OLYMPUS M.45mm F1.8', 'FocalLength' => 45]);
same('E-P5 lens', 'OLYMPUS M.45mm F1.8', $ep5->lens);
same('E-P5 has no 35mm value without data', null, $ep5->focal35);

same('Sony model alias', 'Sony A7 II', $norm->fromExif(['Make' => 'SONY', 'Model' => 'ILCE-7M2'])->body);
same('Olympus Mark II spacing', 'E-M1 Mark II', $norm->fromExif(['Make' => 'OLYMPUS CORPORATION', 'Model' => 'E-M1MarkII'])->model);
same('Olympus/OM merge off', 'Olympus', $norm->fromExif(['Make' => 'OLYMPUS IMAGING CORP.', 'Model' => 'E-P5'], null, null, new UserSettings(mergeOlympusOm: false))->make);
same('OM System merged too', UserSettings::MERGED_OLYMPUS, $norm->fromExif(['Make' => 'OM Digital Solutions', 'Model' => 'OM-1'])->make);
same('smartphone detected', DeviceClassifier::SMARTPHONE, $norm->fromExif(['Make' => 'Apple', 'Model' => 'iPhone 12', 'LensModel' => 'iPhone 12 back dual wide camera 4.2mm f/1.6'])->device);
same('ISO from array', 200, $norm->fromExif(['ISO' => [200]])->iso);
near('shutter as decimal', 0.004, $norm->fromExif(['ExposureTime' => 0.004])->shutter, 0.00001);
same('junk lens skipped, LensID used', 'Sigma 30mm F1.4 DC DN | C', $norm->fromExif(['Make' => 'SONY', 'LensModel' => '----', 'LensID' => 'Sigma 30mm F1.4 DC DN | C'])->lens);
same('no lens at all', null, $norm->fromExif(['Make' => 'SONY', 'Model' => 'DSC-RX100M3'])->lens);
same('unset camera clock (1970) is ignored', null, $norm->fromExif(['Make' => 'SONY'], '1970-01-01 00:00:00')->timestamp);

$shot = new Shot('b', 'm', 'x', null, 50.0, null, 8.0, 100, 1 / 125, null);
near('exposure value at ISO 100', 12.966, $shot->ev100(), 0.01);

// ---------------------------------------------------------------- lens corrections
$fix = new LensCorrections([
    ['match' => 'Sony FE 28-200mm', 'make' => '*', 'model' => '*', 'name' => 'Tamron 28-200mm F2.8-5.6 Di III RXD A071'],
    ['match' => 'Sony FE 28-200mm', 'make' => 'Sony', 'model' => 'A7 II', 'name' => 'Tamron 28-200mm A071 (A7 II)'],
]);
same('correction: any body', 'Tamron 28-200mm F2.8-5.6 Di III RXD A071', $fix->apply('Sony FE 28-200mm', 'Sony', 'A7 IV'));
same('correction: body specific wins', 'Tamron 28-200mm A071 (A7 II)', $fix->apply('Sony FE 28-200mm', 'Sony', 'A7 II'));
same('correction: case and spaces ignored', 'Tamron 28-200mm F2.8-5.6 Di III RXD A071', $fix->apply('  sony  fe 28-200MM ', null, null));
same('correction: other lens untouched', 'FE 35mm F2.8', $fix->apply('FE 35mm F2.8', 'Sony', 'A7 II'));
same('correction: unknown lens stays unknown', null, $fix->apply(null, 'Sony', 'A7 II'));
check('fingerprint changes with the rules', $fix->fingerprint() !== (new LensCorrections())->fingerprint());
same('fingerprint without rules', '-', (new LensCorrections())->fingerprint());
same('normalizer applies the correction', 'Tamron 28-200mm F2.8-5.6 Di III RXD A071',
    $norm->fromExif(['Make' => 'SONY', 'Model' => 'ILCE-7M4', 'LensModel' => 'Sony FE 28-200mm'], null, null, null, $fix)->lens);
same('normalizer: LensType2 is used', 'Tamron 17-70mm F2.8 Di III-A VC RXD B070', $norm->fromExif(['Make' => 'SONY', 'LensType2' => 'Tamron 17-70mm F2.8 Di III-A VC RXD B070'])->lens);
check('index reads the extra lens fields', in_array('LensSpec', ExifIndexService::KEYS, true) && in_array('LensType2', ExifIndexService::KEYS, true));
check('field list version was raised', ExifIndexService::EXTRACTOR_VERSION >= 2);

// ---------------------------------------------------------------- folder-based lens corrections
$fo = new LensCorrections([
    ['match' => 'Sony FE 28-200mm', 'folder' => 'Konzerte/Astro', 'name' => 'Tamron 28-200mm A071'],
    ['match' => 'Sony FE 28-200mm', 'folder' => 'Konzerte', 'name' => 'Sony FE 28-200mm (Konzerte)'],
]);
same('correction applies in its folder', 'Tamron 28-200mm A071', $fo->apply('Sony FE 28-200mm', 'Sony', 'A7 IV', 'Konzerte/Astro/IMG_1.ARW'));
same('deeper folder wins', 'Sony FE 28-200mm (Konzerte)', $fo->apply('Sony FE 28-200mm', 'Sony', 'A7 IV', 'Konzerte/Rock/IMG_2.ARW'));
same('other folder keeps the name', 'Sony FE 28-200mm', $fo->apply('Sony FE 28-200mm', 'Sony', 'A7 IV', 'Urlaub/IMG_3.ARW'));
same('folder name prefix is not a match', 'Sony FE 28-200mm', $fo->apply('Sony FE 28-200mm', 'Sony', 'A7 IV', 'Konzerte-Alt/IMG_4.ARW'));
same('no path, folder rule does not apply', 'Sony FE 28-200mm', $fo->apply('Sony FE 28-200mm', 'Sony', 'A7 IV', null));
same('folder rule is case insensitive', 'Tamron 28-200mm A071', $fo->apply('sony fe 28-200mm', null, null, 'konzerte/ASTRO/x.arw'));
same('unknown lens in folder is named', 'Tamron 28-200mm A071', (new LensCorrections([['match' => '*', 'folder' => 'Konzerte/Astro', 'name' => 'Tamron 28-200mm A071']]))->apply(null, 'Sony', 'A7 IV', 'Konzerte/Astro/a.arw'));
same('old everywhere rule still works', 'X', (new LensCorrections([['match' => 'A', 'name' => 'X']]))->apply('A', null, null, 'any/where.arw'));
check('path needed only with folder rules', $fo->usesPaths() && !(new LensCorrections([['match' => 'A', 'name' => 'X']]))->usesPaths());

// ---------------------------------------------------------------- per-photo corrections
$pf = new PhotoFixes([42 => ['lens' => 'Tamron 28-200mm A071', 'focal_min' => 24.0, 'focal_max' => 24.0, 'aperture' => 3.5]]);
$fixed = $pf->apply(['LensModel' => 'Sony FE 28-200mm', 'FocalLength' => 50], 42);
same('photo fix sets the lens name', 'Tamron 28-200mm A071', $fixed['LensModel']);
same('photo fix fills a missing aperture', 3.5, $fixed['FNumber']);
$keep = $pf->apply(['FocalLength' => 35, 'FNumber' => 2.8], 42);
same('photo fix keeps aperture from the file', 2.8, $keep['FNumber']);
same('photo fix keeps focal length from the file', 35, $keep['FocalLength']);
$noLens = (new PhotoFixes([9 => ['lens' => '', 'focal_min' => 24.0, 'focal_max' => 24.0, 'aperture' => 1.8]]))->apply(['LensModel' => ''], 9);
same('RX100 case: no lens name, focal and aperture filled', [24.0, 1.8], [$noLens['FocalLength'], $noLens['FNumber']]);
same('photo fix fills focal length only where the file has none', 50, $fixed['FocalLength']);
same('photo without fix untouched', 'Sony FE 28-200mm', $pf->apply(['LensModel' => 'Sony FE 28-200mm'], 43)['LensModel']);
check('photo fix wins over folder rules', $pf->has(42) && !$pf->has(43));
$zoom = new PhotoFixes([7 => ['lens' => 'Tamron 28-200mm A071', 'focal_min' => 28.0, 'focal_max' => 200.0, 'aperture' => 2.8]]);
near('zoom keeps a focal length inside the range', 85.0, (float)$zoom->apply(['FocalLength' => 85], 7)['FocalLength']);

// ---------------------------------------------------------------- Lensfun parsing
$xml = '<lensfun><lens><maker>Tamron</maker><model>Tamron 28-200mm F/2.8-5.6 Di III RXD</model><model lang="de">x</model><mount>Sony E</mount><focal min="28" max="200"/><aperture min="2.8" max="5.6"/></lens>'
    . '<lens><maker>Samyang</maker><model>Samyang 24mm F3.5</model><focal value="24"/><aperture value="3.5"/></lens>'
    . '<lens><maker>NoFocal</maker><model>bad</model></lens></lensfun>';
$lenses = LensfunDb::parse($xml);
same('lensfun: lenses without focal range are skipped', 2, count($lenses));
same('lensfun: name does not repeat the maker', 'Tamron 28-200mm F/2.8-5.6 Di III RXD', LensfunDb::displayName($lenses[0]['maker'], $lenses[0]['model']));
same('lensfun: maker added when the model lacks it', 'Samyang 24mm F3.5', LensfunDb::displayName('Samyang', '24mm F3.5'));
same('lensfun: zoom focal range', [28.0, 200.0], [$lenses[0]['fmin'], $lenses[0]['fmax']]);
same('lensfun: prime uses the single value', [24.0, 24.0], [$lenses[1]['fmin'], $lenses[1]['fmax']]);

// Lensfun stores focal and aperture in the calibration data, not in <focal>/<aperture>
$canon = '<lensfun><lens><maker>Canon</maker><model>Canon EF 50mm f/1.4 USM</model><mount>Canon EF</mount><cropfactor>1</cropfactor>'
    . '<calibration><distortion model="ptlens" focal="50" a="0.00225"/><vignetting model="pa" focal="50" aperture="1.4" distance="0.45"/><vignetting model="pa" focal="50" aperture="2" distance="0.45"/></calibration></lens>'
    . '<lens><maker>Canon</maker><model>Canon EF 50mm f/1.4 USM</model><mount>Canon EF</mount><cropfactor>1.611</cropfactor>'
    . '<calibration><distortion model="poly3" focal="50" k1="-0.002987"/><vignetting model="pa" focal="50.0" aperture="1.4" distance="10"/></calibration></lens>'
    . '<lens><maker>Tamron</maker><model>Tamron 28-200mm F/2.8-5.6</model><mount>Sony E</mount><calibration><distortion focal="28"/><distortion focal="200"/><vignetting aperture="2.8" focal="28"/></calibration></lens>'
    . '</lensfun>';
$canonLenses = LensfunDb::merge(LensfunDb::parse($canon));
same('lensfun calibration: two crop factors merged to one lens', 1, count(array_filter($canonLenses, static fn (array $l): bool => str_contains($l['model'], '50mm'))));
near('lensfun calibration: prime focal from calibration', 50.0, $canonLenses[0]['fmin']);
near('lensfun calibration: widest aperture from vignetting', 1.4, $canonLenses[0]['amin']);
near('lensfun calibration: zoom range from calibration', 28.0, $canonLenses[1]['fmin']);
near('lensfun calibration: zoom range end', 200.0, $canonLenses[1]['fmax']);

// ---------------------------------------------------------------- RAW / JPEG matching
same('name candidates', ['sam_9677', 'sam'], callPrivate(FileGroupingService::class, 'nameCandidates', 'sam_9677'));
same('name candidates with suffixes', ['img_1-edit-2', 'img_1-edit', 'img_1', 'img'], callPrivate(FileGroupingService::class, 'nameCandidates', 'img_1-edit-2'));

$raws = ['3:files/bilder/trip/sam_9677' => 1];
same('export in a sub-folder of the RAW', '3:files/bilder/trip/sam_9677',
    callPrivate(FileGroupingService::class, 'matchEdited', '3:files/bilder/trip/darktable_exported', 'sam_9677', $raws));
same('export next to the RAW with a suffix', '3:files/b/t/img_0001',
    callPrivate(FileGroupingService::class, 'matchEdited', '3:files/b/t', 'img_0001-edit', ['3:files/b/t/img_0001' => 1]));
same('export in a sibling folder is not found by folder', null,
    callPrivate(FileGroupingService::class, 'matchEdited', '3:files/bilder/trip/darktable_exported', 'p9070200', ['3:files/bilder/trip/ep5/p9070200' => 1]));

$byBase = ['p9070200' => ['3:files/bilder/trip/ep5/p9070200']];
$meta = ['3:files/bilder/trip/ep5/p9070200' => [1000, 3]];
same('sibling export found by name and time', '3:files/bilder/trip/ep5/p9070200', callPrivate(FileGroupingService::class, 'matchByTime', 'p9070200', 1001, 3, $byBase, $meta));
same('name with suffix found by time', '3:files/bilder/trip/ep5/p9070200', callPrivate(FileGroupingService::class, 'matchByTime', 'p9070200-edit', 1000, 3, $byBase, $meta));
same('too far apart in time', null, callPrivate(FileGroupingService::class, 'matchByTime', 'p9070200', 1010, 3, $byBase, $meta));
same('other storage', null, callPrivate(FileGroupingService::class, 'matchByTime', 'p9070200', 1000, 7, $byBase, $meta));
same('no date', null, callPrivate(FileGroupingService::class, 'matchByTime', 'p9070200', 0, 3, $byBase, $meta));
same('ambiguous (two RAWs, same time)', null, callPrivate(
    FileGroupingService::class, 'matchByTime', 'p9070200', 1000, 3,
    ['p9070200' => ['3:a/p9070200', '3:b/p9070200']],
    ['3:a/p9070200' => [1000, 3], '3:b/p9070200' => [1000, 3]],
));

// ---------------------------------------------------------------- EXIF index
same('gap: Memories has a lens name', false, callPrivate(ExifIndexService::class, 'hasGap', '{"LensModel":"OLYMPUS M.45mm F1.8"}'));
same('gap: no lens name', true, callPrivate(ExifIndexService::class, 'hasGap', '{"Make":"X"}'));
same('gap: empty lens name', true, callPrivate(ExifIndexService::class, 'hasGap', ['LensModel' => ' ']));
same('gap: no EXIF at all', true, callPrivate(ExifIndexService::class, 'hasGap', '{}'));
same('gap: null', true, callPrivate(ExifIndexService::class, 'hasGap', null));
check('extractor version is a positive integer', ExifIndexService::EXTRACTOR_VERSION >= 1);
check('index keys contain the lens fields', in_array('LensID', ExifIndexService::KEYS, true) && in_array('ScaleFactor35efl', ExifIndexService::KEYS, true));

$repo = (new ReflectionClass(MemoriesExifRepository::class))->newInstanceWithoutConstructor();
$merged = $repo->enrich(['Make' => 'A', 'LensModel' => 'old'], '{"LensID":"X","LensModel":"Y","Foo":"bar"}');
same('index data adds missing keys', 'X', $merged['LensID'] ?? null);
same('index data overrides lens fields', 'Y', $merged['LensModel'] ?? null);
check('unknown index keys are ignored', !array_key_exists('Foo', $merged));
same('no index data leaves EXIF unchanged', ['Make' => 'A'], $repo->enrich(['Make' => 'A'], ''));
same('broken index json leaves EXIF unchanged', ['Make' => 'A'], $repo->enrich(['Make' => 'A'], '{not json'));

// ---------------------------------------------------------------- result
$failed = $GLOBALS['mpt_failed'];
if ($failed === []) {
    echo 'OK: ' . $GLOBALS['mpt_total'] . " checks passed\n";
    exit(0);
}
echo 'FAILED: ' . count($failed) . ' of ' . $GLOBALS['mpt_total'] . " checks\n";
foreach ($failed as $f) {
    echo '  - ' . $f . "\n";
}
exit(1);
