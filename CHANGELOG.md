# Changelog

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
