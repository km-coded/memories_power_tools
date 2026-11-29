# Memories Power Tools

A standalone Nextcloud app that extends [Memories](https://github.com/pulsejet/memories) with advanced photography analytics and metadata tools.

**App ID:** `memories_power_tools`  
**Current version:** `0.1.0` (foundation scaffold)  
**License:** AGPL-3.0-or-later

## Current state

This first scaffold provides:

- A standalone Nextcloud app identity and navigation entry
- A basic dashboard
- A status endpoint that checks whether Memories is enabled for the current user
- A clean separation point for future feature modules

No Memories database tables are read or modified yet. No metadata is written.

## Requirements

- Nextcloud 34+
- PHP 8.3+
- Memories installed and enabled for the user

Nextcloud's standard `info.xml` dependency schema does not provide a general app-to-app dependency declaration. Therefore this scaffold checks Memories at runtime instead of pretending that the app-store metadata enforces the dependency.

## Install for development

Copy or symlink this folder to your Nextcloud `custom_apps` directory:

```bash
ln -s /path/to/memories_power_tools /path/to/nextcloud/custom_apps/memories_power_tools
```

Enable it:

```bash
sudo -u www-data php occ app:enable memories_power_tools
```

Open **Memories Power Tools** from the Nextcloud navigation.

## API

`GET /index.php/apps/memories_power_tools/api/status`

Returns the app version and whether Memories is enabled for the current user. This is a diagnostic endpoint, not the future Memories Extension API.

## Planned modules

1. Gear Analytics
2. Photography Statistics
3. Metadata Health
4. GPS Manager (database-first; optional file writing only after format-specific validation and backup/rollback support)

## Architecture rules

- Memories remains the source of truth for the photo library and extracted metadata.
- Do not couple to undocumented Memories database tables.
- Prefer a supported Memories API; if necessary, propose the missing API upstream.
- Metadata corrections are database-first.
- File metadata writes must be opt-in, format-tested, backed up, validated after writing and logged.
- No AI features and no image editing.
- The future Memories extension discovery protocol is not assumed to exist yet. Integration will be added once the upstream proposal is agreed.

## Development status

This is an initial scaffold, not yet a production-ready release. The PHP files and route wiring should be tested against the target Nextcloud 34+ instance before deployment.
