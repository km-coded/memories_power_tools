# Memories Power Tools – User Guide

Memories Power Tools is a standalone Nextcloud app that analyses the EXIF metadata of your photo library and presents it as equipment analytics and photography statistics. It builds on the Nextcloud Memories app: only photos that Memories has indexed are counted.

---

## 1. Interface Overview

Open the app from the Nextcloud app menu:

![Nextcloud app menu with Memories Power Tools](images/app-menu.png)

The app has five tabs:

| Tab | Purpose |
|---|---|
| **Overview** | Key figures and top lists for the whole (filtered) library |
| **Equipment** | Camera bodies and lenses, with usage, date range and shooting data |
| **Statistics** | Focal length distribution and most-used focal lengths |
| **Photos** | Thumbnail grid of the currently filtered selection |
| **Settings** | Display options, folders, RAW/JPEG handling, grouping, EXIF index, diagnostics |

![Tab bar](images/tab-bar.png)

### Filter Bar

The filter bar at the top applies to all tabs.

![Make filter open](images/filter-make-dropdown.png)

![Model filter open](images/filter-model-dropdown.png)

![Lens filter open](images/filter-lens-dropdown.png)

![Year filter open](images/filter-year-dropdown.png)

- **Make** – Camera manufacturer. Each entry shows the number of photos, e.g. `Make (count)`.
- **Model** – Camera model. Only available after a make is selected.
- **Lens** – Lens used. Only lists lenses that occur with the selected model. An entry *Unknown / not recorded* covers photos without lens information.
- **Year** – *All years* or a single year.
- **Scope** – The source used for the analysis, e.g. the Memories timeline folder(s).
- **Refresh** – Reloads the analysis.
- **Clear filters** – Resets all filters.

Below the filters, a status line shows how many photos were analysed, how many are hidden by settings (smartphones, action cams), and how long the computation took.

---

## 2. Overview

The top section shows key figures:

- **Photos** – Number of photos with EXIF data
- **Period** – Date range of the captures
- **Bodies / Lenses** – Number of camera bodies and lenses. The lens tile also shows how many photos have no lens information.
- **Median focal length** – Median focal length, with the 35 mm equivalent
- **Favourite focal length** – Most frequently used focal length
- **Median aperture / Median ISO / Median shutter** – Typical exposure values
- **Typical light** – Typical scene brightness as EV at ISO 100

![Overview key figures](images/tab-overview-kpis.png)

Below that:

- **Top bodies** and **Top lenses** – Bar charts with counts and percentages. Clicking an entry opens its statistics.
- **Photos per year** – Bar chart per year. Clicking a year shows the photos from that year.

---

## 3. Equipment

A note at the top explains that only equipment appearing together with the current make/model/lens selection is shown.

![Equipment tab overview](images/tab-equipment-full.png)

### Bodies

Each camera body has a tile with:

- Name, photo count and share
- Date range, focal length range, most-used aperture, median ISO
- **Lenses** – chips listing every lens used with this body, including counts
- A year bar chart
- Buttons: **Show statistics** and **Show photos**

![Body tiles](images/tab-equipment-bodies.png)

### Lenses

Each lens has a tile with:

- Name, photo count and share
- Date range, focal length, most-used aperture, median ISO
- **Bodies** – the cameras this lens was used with
- A year bar chart
- Buttons: **Show statistics**, **Show photos** and **Correct name**

**Correct name** lets you rename a lens that was identified incorrectly (for example, when the EXIF data contains a generic name). A correction applies only to the folder where it was created, including its subfolders. Photo files are not modified.

Filters narrow the list. For example, selecting a specific model shows only the lenses used with that camera.

---

## 4. Statistics

![Statistics tab](images/tab-statistics.png)

- **Focal length** – Histogram of focal lengths in classes (from ≤10 mm up to >600 mm).
  - Toggle **Actual** (recorded focal length) or **35mm equiv.** (full-frame equivalent)
  - The header shows how many photos contain focal length data.
- **Most used focal lengths** – Ranked list of the most frequent focal lengths, rounded to the full millimetre, with counts.

---

## 5. Photos

![Photos tab](images/tab-photos.png)

- Thumbnail grid, sorted by **Newest first** or **Oldest first**.
- Badges on each thumbnail:
  - `JPG` – camera JPEG
  - `+RAW` – a matching RAW file exists
  - `EDIT` – an edited export is used instead of the camera JPEG
- **Select photos** – enables multi-selection.
- The counter (e.g. "60 of N photos") shows how many of the filtered photos are loaded.

The photo list always follows the filters in the top bar, so you can combine e.g. a model and a year.

---

## 6. Settings

### 6.1 Photo Viewer

![Photo viewer settings](images/settings-photo-viewer.png)

- **EXIF line** – Position of the EXIF information relative to the photo (e.g. above the photo).
- **Open photos in** – Target when opening a photo, e.g. Memories (opens the folder).
- Checkboxes select which fields appear in the EXIF line: Camera, Lens, Focal length, Aperture, Shutter speed, ISO, Date taken.
- **Show "Edit metadata" for every photo in the viewer** – By default, the option only appears when the camera or lens is unknown.
- **Memories root folder** – The base folder that is removed from paths for display. Leave it empty (`auto-detect`) to use the root configured in Memories, or enter it manually if detection is wrong.
- **Memories link template** – Pattern for "Open folder in Memories". Default: `{memories}/folders/{folder}`.
  - Placeholders: `{memories}` (Memories app URL), `{id}` (file ID), `{folder}` / `{path}` (path relative to the Memories root), `{fullfolder}` / `{fullpath}` (including the root folder), `{dayid}` (Memories day ID), `{dayid-10}` / `{dayid+3}` (day ID shifted by that many days), `{folderid}` (ID of the containing folder), `{name}` (file name).
  - Linking to a single photo is not reliable, so the link opens the folder only.

**Save settings** stores your changes.

### 6.2 Lens Diagnostics

![Lens diagnostics](images/settings-lens-diagnostics.png)

- **Scan lens fields** – Shows, per make, how many photos have a recognised lens, and lists the lens-related EXIF fields with sample values. Useful when photos remain "Unknown / not recorded" and you want to know why.

### 6.3 Lens Corrections

![Lens corrections](images/settings-lens-corrections.png)

- Lists all manual lens name corrections, which apply per folder.
- To add one, open the **Equipment** tab and use **Correct name** on the lens in question.
- Example: a lens detected as "Sony FE 28-200mm" in a specific folder that is actually a Tamron 28-200mm can be corrected for that folder.

### 6.4 RAW & JPEG

![RAW and JPEG settings](images/settings-raw-jpeg.png)

- **RAW + JPEG of the same shot** – Display mode. *One item – JPEG & RAW* counts a RAW/JPEG pair once.
- **Use edited exports instead of the camera JPEG** – If a JPEG in the same folder (or a subfolder) has a name equal to the RAW file's name or starting with it (e.g. `IMG_0001-Edit.jpg` or `export/IMG_0001.jpg`), it replaces the camera JPEG. If several match, the newest is used.
- A RAW and a JPEG belong together when they are in the same folder and share the same base file name (e.g. `IMG_0001.ORF` and `IMG_0001.JPG`). The pair is counted once. RAW files without a JPEG remain as they are.
- **Check a file** – Enter a base file name (e.g. `IMG_0001`) and click **Explain grouping**. It shows whether Memories has indexed the file and whether it is shown, shown with badges, or hidden behind its RAW/JPEG partner.

### 6.5 Equipment Grouping

*Sections 6.5–6.8 (grouping, hidden devices, library, EXIF index):*

![Grouping, hide devices, library and EXIF index](images/settings-grouping-library-index.png)

- **Treat Olympus and OM System as one make** – The make filter then shows a combined entry. Individual bodies keep their own names.

### 6.6 Hide Devices

- **Hide smartphones & tablets** – Excludes these photos from all statistics and equipment lists.
- **Hide action cams & drones** – Excludes these photos as well.

Counts of affected photos are displayed next to each option.

### 6.7 Library

- **Include shared folders and external storage** – Includes shared folders, external storage and group folders if they lie within the Memories folder (or anywhere, with scope "All my files"). Only photos indexed by Memories are counted.

### 6.8 EXIF Index (optional, recommended)

- **Use the EXIF index** – Adds lens names and 35 mm values that Memories does not store (for example, for older camera bodies), read from the EXIF index. It has no effect until the index has been built.
- Build or update the index on the server as the web server user:

  ```
  sudo -u www-data php occ memories_power_tools:index
  ```

  Options:
  - `--mode=all` – process every photo, including filling the 35 mm values
  - `--scope=all` – process all files instead of only the Memories folder
  - `--limit=5000` – number of files per run
  - `--dry-run` – only count, write nothing

  Run the command repeatedly until all batches are processed.

- The status panel shows whether the table exists, the path and version of exiftool, the number of files read and how many contain data, and the time of the last run.
- **Refresh status** updates this panel.

---

## 7. Typical Workflow

1. **Start:** Open *Overview* for a general picture.
2. **Check a camera:** Select a make and model in the filter bar, then open *Equipment* to see its lenses and active periods.
3. **Lens named incorrectly?** In *Equipment*, click **Correct name** on that lens. The correction applies per folder.
4. **Unknown lenses:** Go to *Settings → Lens diagnostics → Scan lens fields*. If needed, build the EXIF index.
5. **Look at photos:** Use **Show photos** on a body or lens, or open the *Photos* tab.
6. **Analyse focal lengths:** Open *Statistics* and switch between Actual and 35mm equiv.
