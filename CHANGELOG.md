# Changelog

## 0.12.5

- Metadata editor shows what the file already holds (focal length and aperture, e.g. of a RX100 III) and is prefilled with it. The lens name is optional: a photo can get focal length and aperture without one.
- Values in the file are never overwritten: a correction fills focal length and aperture only where the file has none. The lens name is the correction itself and replaces the detected name.
- Empty fields are not written, so a multi-photo edit can set only the lens, or only the aperture.

## 0.12.4

- "Edit metadata" in the viewer closes the viewer first (the dialog was hidden behind it).
- The lens name field keeps its focus while suggestions arrive (only the suggestion list is refreshed), so typing a space no longer scrolls the page.

## 0.12.3

- Lensfun import fixed: focal length and widest aperture of a lens come from its calibration data (the `focal` and `aperture` attributes), not from <focal>/<aperture> elements that Lensfun does not use for lenses. Entries with the same maker and model (one per crop factor) are merged. Run `occ memories_power_tools:lensfun:update` again to rebuild the database.

## 0.12.2

- `occ memories_power_tools:lensfun:update --diagnose`: shows, per Lensfun file, how many lens elements were found and how many are usable. Stores nothing.

## 0.12.1

- Lensfun name suggestions no longer repeat the maker ("Tamron Tamron 28-200mm" -> "Tamron 28-200mm").
- Tests: float comparison for the focal length check.

## 0.12.0

- Metadata correction per photo: select one or several photos ("Select photos" in the photo list) and "Edit metadata", or open a photo and use "Edit metadata". The correction sets lens name, focal length (single value, or range for zooms) and aperture of the photo. It wins over folder rules and the EXIF index; the files are not changed. Table `mpt_photo_fix`.
- The button in the viewer is shown when the lens or the camera is unknown; a setting shows it for every photo.
- Lens names and focal / aperture ranges come from the Lensfun database: `occ memories_power_tools:lensfun:update` downloads it from GitHub (lensfun/lensfun, CC BY-SA 3.0). The dialog suggests names from it. Lens profiles (distortion, TCA, vignetting) are not used yet.

## 0.11.1

- Removed the folder field from the filter bar (it belonged to the lens correction). The folder is entered in "Correct name" only, where it is needed. Folder suggestions still appear there.

## 0.11.0

- Lens corrections apply to a folder only: "Correct name" asks for the folder (prefilled from the folder filter), and only photos in that folder (and below) show the corrected name. Example: the lens detected as "Sony FE 28-200mm" in Konzerte/Astro is shown as the Tamron. Corrections made in 0.10.0 apply to everywhere and are listed as "everywhere (old rule)" - remove them if they are wrong.
- Folder filter: a new "Folder" field in the filters (with suggestions of folders that contain photos) limits statistics, equipment lists and the photo list to one folder including its sub-folders.
- Migration: `mpt_lens_fix` gets the column `scope_path`.

## 0.10.0

- Lens corrections: "Correct name" on a lens card in the Equipment tab shows the detected lens under the correct name everywhere (statistics, filters, photo list, viewer line). Optionally only for the make / body currently selected in the filter. Corrections are listed (and can be removed) in Settings -> Lens corrections. They live in their own table `mpt_lens_fix` (per user, created by `occ upgrade`), so re-reading the EXIF index never overwrites them; the photo files are not changed.
- EXIF index: additionally reads `LensSpec`, `LensType2` and `LensType3` (they help to tell third-party lenses apart, e.g. Tamron / Sigma on Sony E). The field list version is now 2: the next `occ memories_power_tools:index` run reads the existing rows again (Settings shows them as "outdated").
- Lens detection also considers `LensType2` / `LensType3`.

## 0.9.3

- The make filter always lists every make, also when a lens is selected, so switching from one make to another takes one step. Choosing a make still resets the model, drops a lens that was never used with that make, and narrows the model and lens lists to what exists for it.
- info.xml: website, bug tracker and repository point to https://github.com/km-coded/memories_power_tools.

## 0.9.2

- EXIF index: every row remembers the version of the field list it was read with (`extractor_version`, a plain number in the code, currently 1). When a later version reads more fields, rows with an older number are read again by the next `occ memories_power_tools:index` run, without `--mode=all` and without emptying the table. Existing rows count as version 1, so the update itself reads nothing again. Settings -> EXIF index shows how many rows are outdated.
- `occ memories_power_tools:index --force` also reads again every file that already has a row (for example after a larger exiftool update). The exiftool version is deliberately not part of the check.
- `tests/run.php`: checks that run without Nextcloud (`php tests/run.php`): scales and labels, lens and 35mm logic, device detection, settings sanitising, RAW/JPEG matching rules, index gap rule.

## 0.9.1

- Removed the "Lens names" rules (alias table) from the settings: with the EXIF index, lens names come from the files. Stored rules are ignored.
- Lens diagnostics: shows how many photos have data in the EXIF index and, per make, examples of photos that still have no recognised lens together with the Memories `LensModel` and the stored index data.

## 0.9.0

- Optional EXIF index: new table `mpt_exif` (created by `occ upgrade`, one row per file id, matched with `oc_filecache`) holding the fields Memories does not keep: lens name / id / type, min and max focal length and aperture of the lens, 35mm equivalent and scale factor, focal plane diagonal. They are read from the files with exiftool and merged over the Memories data in statistics, equipment lists, filters and the photo viewer line. This fills in lens names of older bodies that write the lens only in the maker notes (e.g. Olympus E-410: "Olympus Zuiko Digital ED 40-150mm F4.0-5.6").
- `occ memories_power_tools:index [user...] [--mode=gaps|all] [--scope=timeline|all] [--limit=N] [--dry-run]` reads the files (default: only photos where Memories has no lens name; `--mode=all` reads every photo and also fills the 35mm values, which Memories never keeps; local storage only; changed files are read again). exiftool is looked up in the app setting `exiftool`, /usr/bin/exiftool, /usr/local/bin/exiftool and PATH.
- Settings -> EXIF index: switch, exiftool and index state, the command to run.

## 0.8.3

- Floating "back to top" button (bottom right) that appears after scrolling down and scrolls the page smoothly back to the top.

## 0.8.2

- Settings -> RAW & JPEG -> "Check a file": enter (part of) a file name and see every file with that name from the file cache, whether Memories has indexed it and it lies inside the scope, and what the app does with it (shown, shown with badges such as EDIT / +RAW, or hidden behind its RAW/JPEG partner). Meant to find out why a RAW, JPEG or edited export is not grouped as expected. `GET /api/grouping?q=...`.

## 0.8.1

- Edited exports are also found when they no longer lie in or below the RAW's folder (e.g. RAWs moved into sub-folders while the export folder stayed on the event level): a JPEG anywhere in the same storage matches a RAW when the name fits (same name or name + separator + suffix) and the capture time is within 2 seconds. Ambiguous matches are skipped. The folder-based rule still comes first.
- README: removed the development status section; changelog headings no longer say "Unreleased".

## 0.8.0

- Shared folders, external storage and group folders are included (Settings -> Library, on by default). The app now collects every storage the user can reach (mount cache) together with its path prefix, instead of only the home storage; with the scope "Memories timeline" a mount counts when it lies inside the Memories folder (or contains it). Photos of such mounts get the path the user sees in their own file tree, so "Open folder in Memories" and the relative paths still work.
- RAW/JPEG pairing keeps storages apart (same folder names in different storages never pair).
- The info line above the list shows how many shared/external folders were added.

## 0.7.3

- "Open in Memories" is now "Open folder in Memories": it opens the photo's folder only. A link to the single photo could not be built reliably, because the day id in Memories' own links differs from `oc_memories.dayid` by varying amounts. "Open in Files" still opens the photo itself.
- New default link template `{memories}/folders/{folder}`; stored templates from 0.5.x - 0.7.x are replaced automatically. The placeholders `{dayid}`, `{dayid-10}`, `{folderid}` etc. remain available for custom templates.

## 0.7.2

- Memories link template accepts a shifted day id: `{dayid-10}` / `{dayid+3}`. Background: on one install the link that Memories itself shows uses a day id 10 lower than `oc_memories.dayid` for the same file (20758 vs 20768); the cause is unknown, so the shift can be tried without changing code.

## 0.7.1

- "Open in Memories" uses the day id from the Memories index (`memories.dayid`, fallback: computed from the date taken) as `#v/<dayid>/<file id>`; `{folderid}` stays available as a placeholder but is no longer the default. Templates from 0.5.x/0.6.x (`#v={id}`, `#v/{folderid}/{id}`) are replaced by the new default automatically. Photos without a day id open the folder only.
- Photo list items carry `dayid`.

## 0.7.0

- Fix "Open in Memories": the number in `#v/<n>/<file id>` is Memories' day id (days since 1970-01-01 of the date taken, e.g. 20758 = 2026-11-01), not a folder id. New placeholder `{dayid}`, new default template `{memories}/folders/{folder}#v/{dayid}/{id}`; templates from 0.5.x/0.6.x are replaced automatically. Photos without a date taken open the folder only.
- Thumbnail overlays: the file extension is always shown top-left (JPG, ORF, ...); status badges are shown top-right: EDIT (an edited export represents the shot), +RAW (JPEG & RAW mode), +JPG (RAW mode).

## 0.6.1

- Fix "Open in Memories": the photo viewer is addressed as `#v/<id of the containing folder>/<file id>` (e.g. `.../folders/Konzerte/Show#v/20758/1199382`). New default template `{memories}/folders/{folder}#v/{folderid}/{id}`; a stored template equal to the old default (`#v={id}`) is replaced automatically.

## 0.6.0

- RAW + JPEG pairing (Settings -> RAW & JPEG): a RAW and a JPEG in the same folder with the same file name count and show as one shot. Modes: separate files / one item (JPEG) / one item (RAW) / one item (JPEG & RAW, JPEG shown + "Open RAW" link). Applies to statistics, equipment lists and the photo list; RAW files without a JPEG stay as they are. Thumbnails in RAW mode come from the JPEG because RAW previews are often unavailable.
- "Use edited exports instead of the camera JPEG": a JPEG in the same folder or any sub-folder named like the RAW (IMG_1-Edit.jpg, export/IMG_1.jpg) replaces the camera JPEG; with several, the newest wins.
- Badge on tiles (JPG+RAW / RAW); photo list items carry `preview_id`, `raw_id`, `badge`, `folder_id`.
- Memories link template: new placeholders `{folderid}` (file id of the containing folder) and `{name}`.

## 0.5.1

- Fix "Open in Memories": the Memories root folder (e.g. BILDER) is no longer part of the link, because Memories addresses folders relative to its root. `{folder}` / `{path}` are relative to the root now; `{fullfolder}` / `{fullpath}` keep the old behaviour. Photos directly in the root open `.../folders#v=ID`.
- New setting "Memories root folder" to override the auto-detected root; the detected value is shown next to it.

## 0.5.0

- Photo viewer shows an EXIF line above or below the enlarged photo (Settings -> Photo viewer): camera, lens, focal length (with 35mm equivalent), aperture, shutter speed, ISO, date taken; each field can be switched off, or the whole line.
- "Open" in the viewer goes to Files or to Memories (setting). The Memories link is a template (`{memories}/folders/{folder}#v={id}`) that can be edited if the deep link format differs on your install. Only same-site paths or http(s) links are accepted.
- `GET /api/photos` items carry ready-to-show `exif` strings (one extra query per page).
- Cache keys only depend on analysis-relevant settings, so changing viewer options does not recompute statistics.

## 0.4.0

- New "Photos" tab: thumbnail grid of the photos behind the current filters (make / model / lens / year / scope), newest or oldest first, loads more while scrolling, lightbox with previous/next (arrow keys) and "Open in Files".
- Drill-down: click a bar in Focal length, Aperture, ISO, Shutter, Light (EV), Time of day, Weekday or Month to see exactly those photos; clicking a year bar filters by year. Equipment cards got a "Show photos" button.
- `GET /api/photos` (filters + chart bins + paging). The matching id list is cached per filter for 5 minutes; thumbnails come from Nextcloud's own preview endpoint.
- Hidden smartphones / action cams stay hidden in the photo list too.

## 0.3.3

- Fix: 0.3.1 and 0.3.2 declared `isLensCode`, `isJunkLens` and `describeLensInfo` twice in `ExifNormalizer` (PHP fatal "Cannot redeclare" -> HTTP 500 on every analytics request). Duplicates removed.

## 0.3.2

- 35mm-equivalent focal length is now derived for bodies that do not write it (Olympus E-410 and similar): from `ScaleFactor35efl` or the Olympus Equipment `FocalPlaneDiagonal` (43.27 mm / diagonal).

## 0.3.1

- Olympus Equipment block as lens source: older bodies (E-410, ...) write no LensModel, only LensType plus MinFocalLength / MaxFocalLength / MaxApertureAtMinFocal / MaxApertureAtMaxFocal. Without a lens name the lens is now labelled e.g. "Olympus 14–42mm f/3.5–5.6 · code 0 1 0" (spec + code) instead of a bare code; alias rules still match the raw code.
- Lens diagnostics also lists those Equipment fields.

## 0.3.0

- Settings tab (stored per user): merge Olympus / OM System into one make, hide smartphones & tablets, hide action cams & drones.
- Lens detection: more EXIF lens fields (LensModel, Lens, LensID, LensType, LensSpec), Olympus numeric lens codes kept distinct ("Olympus lens code 0 22 10"), spec-only fallback from LensInfo.
- Lens name rules in Settings (`raw EXIF value = display name`) to name coded lenses and merge spelling variants.
- Lens diagnostics: per make, which lens-related EXIF fields Memories stored (with sample values) and how many photos lack a lens.
- API: `GET/POST /api/settings`, `GET /api/diagnostics`; analytics `meta` gains `devices`, `excluded`, `settings`.

## 0.2.1

- Cascading filters Make -> Model -> Lens. Model and lens options only contain what actually appears together in the photos (e.g. a Sony A7 II no longer offers M.Zuiko lenses unless you photographed that combination).
- Equipment and Overview tabs follow the make/model/lens selection.
- API: `body` parameter replaced by `make` + `model`; gear result gains a `makes` tree.

## 0.2.0

- Gear Analytics: bodies, lenses, body/lens pairings, usage over time.
- Photography Statistics: focal length (actual + 35mm equiv.), aperture, ISO, shutter, light conditions (EV100), time of day, weekday, month, year.
- `GET /api/analytics` endpoint with body / lens / year filters and scope switch; per-user 5 min cache.
- Dashboard replaced by Overview / Equipment / Statistics tabs (plain JS, no build step).
- `PageController` loads CSS and JS and has the required `NoAdminRequired` / `NoCSRFRequired` attributes; `info.xml` uses `<name>` and `agpl`.

## 0.1.0

- Initial standalone Nextcloud app scaffold.
- Basic dashboard and Memories availability status endpoint.
