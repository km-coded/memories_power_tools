# Memories Power Tools

A standalone Nextcloud app that extends [Memories](https://github.com/pulsejet/memories) with advanced photography analytics and metadata tools.

**App ID:** `memories_power_tools`  
**Current version:** `0.12.5` (Equipment & Statistics)  
**License:** AGPL-3.0-or-later

## Current state

- **Overview** – KPIs (photos, period, bodies, lenses, median focal length / aperture / ISO / shutter, typical light) and top gear.
- **Equipment** – every camera body and lens found in the EXIF data: shot count, share, first/last use, used focal range, widest aperture used, median ISO, per-year usage and which lens was used on which body (and vice versa).
- **Statistics** – focal length (actual and 35mm-equivalent), most used focal lengths, aperture, ISO and shutter speed in 1/3-stop buckets, light conditions (EV at ISO 100), time of day, weekday, month and year.
- Cascading filters Make -> Model -> Lens (options derived from what actually occurs together in your photos), plus year, scope switch (Memories timeline folders / all files), manual refresh. Results are cached per user for 5 minutes.
- **Photos** – thumbnail grid for the current filters, drill-down from every chart bar, lightbox with an optional EXIF line; open in Files or Memories (setting).
- **RAW & JPEG** – pairs (same folder, same name) count and show once; optional edited exports instead of the camera JPEG.
- **EXIF index** (optional) – lens names and 35mm values read from the files with exiftool for what Memories does not keep: `occ memories_power_tools:index` (see the Settings tab).
- **Lens corrections** – a wrongly identified lens can be shown under its correct name (Equipment tab -> "Correct name"); the photo files are not changed.
- Settings (per user): Olympus/OM System merge, hide smartphones / action cams, lens name rules; lens diagnostics.
- Read-only. No metadata is written, no Memories tables are modified.

## Requirements

- Nextcloud 34+
- PHP 8.3+
- Memories installed and enabled for the user

Nextcloud's standard `info.xml` dependency schema does not provide a general app-to-app dependency declaration. Therefore this scaffold checks Memories at runtime instead of pretending that the app-store metadata enforces the dependency.

## Installation

### From a release ZIP (recommended)

Extract the archive into the Nextcloud apps folder, then enable the app:

```bash
cd /var/www/nextcloud/apps
sudo unzip /path/to/memories_power_tools-x.y.z.zip
sudo chown -R www-data:www-data memories_power_tools
sudo -u www-data php ../occ app:enable memories_power_tools
sudo -u www-data php ../occ upgrade
```

### From a git checkout

Clone the repository into the apps folder instead of symlinking it:

```bash
cd /var/www/nextcloud/apps
sudo git clone https://github.com/km-coded/memories_power_tools.git
sudo chown -R www-data:www-data memories_power_tools
sudo -u www-data php ../occ app:enable memories_power_tools
sudo -u www-data php ../occ upgrade
```

The `custom_apps` folder is only needed if your Nextcloud uses a separate `custom_apps` directory (see `config/config.php`, key `apps_paths`). Check that before using it.


## API

`GET /index.php/apps/memories_power_tools/api/status`

Returns the app version and whether Memories is enabled for the current user. Diagnostic endpoint, not the future Memories Extension API.

`GET /index.php/apps/memories_power_tools/api/analytics?make=&model=&lens=&year=&scope=timeline|all&refresh=1`

Returns `meta`, `gear` (always for the whole scope) and `stats` (for the filtered photos). `make` / `model` / `lens` are the `key` values from `gear.makes` (`__unknown__` = not recorded).

## Modules

1. Gear Analytics – done (0.2.0)
2. Photography Statistics – done (0.2.0)
3. Metadata Health – planned
4. GPS Manager (database-first; optional file writing only after format-specific validation and backup/rollback support)

## Architecture rules

- Memories remains the source of truth for the photo library and extracted metadata.
- Do not couple to undocumented Memories database tables. **Interim exception (0.2.0):** there is no supported API for EXIF data yet, so `lib/Service/MemoriesExifRepository.php` reads `memories.fileid, datetaken, epoch, exif` (read-only, photos only). It is the single class that knows the Memories schema; replace it once an API exists.
- Prefer a supported Memories API; if necessary, propose the missing API upstream.
- Metadata corrections are database-first.
- File metadata writes must be opt-in, format-tested, backed up, validated after writing and logged.
- No AI features and no image editing.
- The future Memories extension discovery protocol is not assumed to exist yet. Integration will be added once the upstream proposal is agreed.

## Known limits

- Shared folders, external storage and group folders are included when "Include shared folders and external storage" is on; only photos that Memories has indexed are found, and the mount must be known to the Nextcloud mount cache.
- Timeline folders are read from the Memories user setting `timelinePath` (default `Photos`); switch scope to "All my files" if that does not match your setup.
- Photographic values depend on what Memories stores in its `exif` JSON (Make, Model, LensModel, FocalLength, FNumber, ISO, ExposureTime, ...). Photos missing a field are simply left out of that chart; the coverage ("n of N photos") is shown per chart.
- Body names are normalised (e.g. `E-M1MarkII` -> `Olympus E-M1 Mark II`, common Sony `ILCE-*`/`DSC-RX100*` codes -> marketing names). Extend `ExifNormalizer::MODEL_ALIASES` for more.

## Tests

`php tests/run.php` runs checks for the logic that does not need Nextcloud (scales and labels, lens and 35mm handling, device detection, settings sanitising, RAW/JPEG matching rules, the EXIF index gap rule). Exit code 0 means everything passed.
