# Changelog

## 0.4.0 - Unreleased

- New "Photos" tab: thumbnail grid of the photos behind the current filters (make / model / lens / year / scope), newest or oldest first, loads more while scrolling, lightbox with previous/next (arrow keys) and "Open in Files".
- Drill-down: click a bar in Focal length, Aperture, ISO, Shutter, Light (EV), Time of day, Weekday or Month to see exactly those photos; clicking a year bar filters by year. Equipment cards got a "Show photos" button.
- `GET /api/photos` (filters + chart bins + paging). The matching id list is cached per filter for 5 minutes; thumbnails come from Nextcloud's own preview endpoint.
- Hidden smartphones / action cams stay hidden in the photo list too.

## 0.3.3 - Unreleased

- Fix: 0.3.1 and 0.3.2 declared `isLensCode`, `isJunkLens` and `describeLensInfo` twice in `ExifNormalizer` (PHP fatal "Cannot redeclare" -> HTTP 500 on every analytics request). Duplicates removed.

## 0.3.2 - Unreleased

- 35mm-equivalent focal length is now derived for bodies that do not write it (Olympus E-410 and similar): from `ScaleFactor35efl` or the Olympus Equipment `FocalPlaneDiagonal` (43.27 mm / diagonal).

## 0.3.1 - Unreleased

- Olympus Equipment block as lens source: older bodies (E-410, ...) write no LensModel, only LensType plus MinFocalLength / MaxFocalLength / MaxApertureAtMinFocal / MaxApertureAtMaxFocal. Without a lens name the lens is now labelled e.g. "Olympus 14–42mm f/3.5–5.6 · code 0 1 0" (spec + code) instead of a bare code; alias rules still match the raw code.
- Lens diagnostics also lists those Equipment fields.

## 0.3.0 - Unreleased

- Settings tab (stored per user): merge Olympus / OM System into one make, hide smartphones & tablets, hide action cams & drones.
- Lens detection: more EXIF lens fields (LensModel, Lens, LensID, LensType, LensSpec), Olympus numeric lens codes kept distinct ("Olympus lens code 0 22 10"), spec-only fallback from LensInfo.
- Lens name rules in Settings (`raw EXIF value = display name`) to name coded lenses and merge spelling variants.
- Lens diagnostics: per make, which lens-related EXIF fields Memories stored (with sample values) and how many photos lack a lens.
- API: `GET/POST /api/settings`, `GET /api/diagnostics`; analytics `meta` gains `devices`, `excluded`, `settings`.

## 0.2.1 - Unreleased

- Cascading filters Make -> Model -> Lens. Model and lens options only contain what actually appears together in the photos (e.g. a Sony A7 II no longer offers M.Zuiko lenses unless you photographed that combination).
- Equipment and Overview tabs follow the make/model/lens selection.
- API: `body` parameter replaced by `make` + `model`; gear result gains a `makes` tree.

## 0.2.0 - Unreleased

- Gear Analytics: bodies, lenses, body/lens pairings, usage over time.
- Photography Statistics: focal length (actual + 35mm equiv.), aperture, ISO, shutter, light conditions (EV100), time of day, weekday, month, year.
- `GET /api/analytics` endpoint with body / lens / year filters and scope switch; per-user 5 min cache.
- Dashboard replaced by Overview / Equipment / Statistics tabs (plain JS, no build step).
- `PageController` loads CSS and JS and has the required `NoAdminRequired` / `NoCSRFRequired` attributes; `info.xml` uses `<name>` and `agpl`.

## 0.1.0

- Initial standalone Nextcloud app scaffold.
- Basic dashboard and Memories availability status endpoint.
