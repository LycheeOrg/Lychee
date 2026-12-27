# Open Questions – Feature 146

Open questions for [Feature 146](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-146-01~~ | 146 | High | Where the files live: `site/` on the uploads disk, local or S3 (A); `public/dist` next to `user.css` (B); a new disk `site-images` (C) | Resolved (A; contributor 2026-12-27, spec FR-146-02, FR-146-04, FR-146-12, NFR-146-06; ADR-146-01) | 2026-12-27 | 2026-12-27 |
| ~~Q-146-02~~ | 146 | High | How a setting points to a file: marker `site:<name>` in the existing string value (A); a `site_images` table and its ID in the value (B); a new config type `site_image` (C) | Resolved (A; contributor 2026-12-27, spec FR-146-03, FR-146-05, FR-146-06, FR-146-10, DO-146-01 … DO-146-03; ADR-146-01) | 2026-12-27 | 2026-12-27 |
| ~~Q-146-03~~ | 146 | Medium | File types: PNG, JPEG, WebP only (A); also SVG, sanitised (B); also SVG as is (C) | Resolved (A; contributor 2026-12-27, spec FR-146-01, FR-146-02, NFR-146-01) | 2026-12-27 | 2026-12-27 |
| ~~Q-146-04~~ | 146 | Medium | The replaced file: deleted when the setting is saved (A); left for Ghostbuster (B); kept (C) | Resolved (A; contributor 2026-12-27, spec FR-146-11, S-146-11) | 2026-12-27 | 2026-12-27 |
| ~~Q-146-05~~ | 146 | Medium | Scope: the eight keys named in the discussion (A); those plus `gallery_header` (B); the watermark only (C) | Resolved (A; contributor 2026-12-27, spec DO-146-01, FR-146-05, FR-146-06) | 2026-12-27 | 2026-12-27 |
| ~~Q-146-06~~ | 146 | Medium | UI: an upload button next to each field where it is edited today (A); one "Site images" admin page (B); both (C) | Resolved (A; contributor 2026-12-27, spec FR-146-07 … FR-146-09, FR-146-13, UI-146-01 … 03) | 2026-12-27 | 2026-12-27 |

## Question Details

### ~~Q-146-01~~ — Where the files live

**Outcome (contributor 2026-12-27): A.** Files in `site/` on the active upload disk (`s3` with `use-s3`, else `images`); `Ghostbuster::isInUse()` keeps saved ones (FR-146-02, FR-146-04, FR-146-12, NFR-146-06; ADR-146-01).

**Context.** The discussion asks for "the same disk as the uploads (so S3 works too)". The uploads disk is `images` (`LYCHEE_UPLOADS`, default `public/uploads/`) or `s3` when `use-s3` is active. Album tracks already live there as non-photo files (`tracks/`, `Track::$disk`), and face crops (`faces/`). `lychee:ghostbuster` walks every file of the active upload disk and deletes the ones no row names; Feature 141 taught `isInUse()` about `tracks/` and `faces/`. The `dist` disk (`public/dist/`, holds `user.css` and `custom.js`) is not a volume in `docker-compose.yaml` (only `./lychee/uploads` is), so files there are lost when the container is recreated.

**Option A (recommended): `site/` on the uploads disk.**
- Idea: `site/<random>.<ext>` on `s3` when `use-s3` is active, else on `images`. Local URL from the disk, S3 URL from `UrlGenerator::getAwsUrl()`. `Ghostbuster::isInUse()` gets a `site/` branch.
- Spec impact: FR-146-02, FR-146-04, FR-146-12, NFR-146-06; ADR-146-01.
- Pros: ✅ what the discussion asks for; ✅ S3 and Docker work with no new setup; ✅ upload backups cover the files; ✅ same shape as tracks and faces.
- Cons: ❌ Ghostbuster must know the folder (one branch, tested); ❌ the marker does not name the disk, so switching `use-s3` on later needs the site images uploaded again (photos keep their disk per row).

**Option B: `public/dist/` next to `user.css`.**
- Idea: write to the `dist` disk, URL `/dist/site/<name>`.
- Spec impact: FR-146-02, FR-146-04 change; FR-146-12 dropped.
- Pros: ✅ Ghostbuster never sees the files; ✅ the precedent of `setCSS` and `setJS`.
- Cons: ❌ lost on every container update in the official Docker setup; ❌ local only, no S3; ❌ not covered by upload backups.

**Option C: a new disk `site-images`.**
- Idea: a disk in `config/filesystems.php` with its own `.env` root and URL.
- Spec impact: FR-146-02, FR-146-04 change; new env keys and docs.
- Pros: ✅ fully apart from photos; ✅ admins can place it anywhere.
- Cons: ❌ one more disk to configure, mount and back up; ❌ S3 needs a second bucket setup; ❌ more than the feature needs.

### ~~Q-146-02~~ — How a setting points to a file

**Outcome (contributor 2026-12-27): A.** A marker `site:<name>` in the existing string value, resolved by one service `App\Services\SiteImages`; photo IDs and URLs unchanged, no migration (FR-146-03, FR-146-05, FR-146-06, FR-146-10, DO-146-01 … DO-146-03; ADR-146-01).

**Context.** The keys are plain `string` configs (`configs.value`, 200 characters). `Meta::resolveSmCardImageUrl()` already tells photo IDs (24 characters) from URLs (`://` or a leading `/`); the other readers pass the value through or, for the backgrounds, use the mode config. `ConfigValueRule` checks values by `type_range` only. The landing backgrounds have their own mode config (`landing_background_*_mode`, `LandingBackgroundModeType`).

**Option A (recommended): a marker in the existing value.**
- Idea: the value `site:<name>`, strict pattern; one service `App\Services\SiteImages` turns it into a URL or a file and passes everything else through. `App\Enum\SiteImageKey` lists the keys. No migration.
- Spec impact: FR-146-03, FR-146-05, FR-146-06, FR-146-10, DO-146-01 … DO-146-03; ADR-146-01.
- Pros: ✅ no schema or config change; ✅ photo IDs and URLs keep working by construction; ✅ an admin can copy a marker into another key; ✅ the backgrounds stay in `static` mode, no new `LandingBackgroundModeType` case.
- Cons: ❌ a string convention instead of a type; ❌ every reader must go through the service (five classes, listed in FR-146-05 and FR-146-06).

**Option B: a `site_images` table.**
- Idea: rows with `id`, `disk`, `path`, `mime`; the setting holds `site:<id>`.
- Spec impact: a migration, a model; FR-146-03 reads the table; FR-146-12 looks up the table.
- Pros: ✅ the disk is stored per file, so a later switch to S3 is no problem; ✅ room for a media library later.
- Cons: ❌ a table for at most eight files; ❌ every read is a query (logos are on every page); ❌ rows and files can drift apart.

**Option C: a new config type.**
- Idea: `ConfigType::SITE_IMAGE` (`type_range` `site_image`) on the eight keys; `Configs::sanity()` accepts IDs, URLs and markers; the frontend picks the field by type.
- Spec impact: a migration changing `type_range` of eight keys; FR-146-10 uses the type instead of `is_site_image`.
- Pros: ✅ the field choice and the validation follow from the type, as for colours and passwords.
- Cons: ❌ a migration for what is still a string; ❌ `landing_background_*` mean an album ID in some modes, so the type would be wrong there; ❌ v7 would need a branch for the new type.

### ~~Q-146-03~~ — File types

**Outcome (contributor 2026-12-27): A.** PNG, JPEG and WebP only, checked on the content; no SVG (FR-146-01, FR-146-02, NFR-146-01).

**Context.** Logos are often SVG. An SVG can carry scripts; `<img src>` does not run them, but opening the file's URL directly does, on Lychee's own origin when the disk is local. The Watermarker needs a raster image for Imagick. Laravel 13's `image` rule already excludes SVG unless `allow_svg` is given.

**Option A (recommended): PNG, JPEG and WebP only.**
- Idea: `mimetypes:image/png,image/jpeg,image/webp`, checked on the content; extension from the detected type.
- Spec impact: FR-146-01, FR-146-02, NFR-146-01.
- Pros: ✅ no script can ever be served from `uploads/`; ✅ every file works for every key, the watermark included; ✅ no new dependency.
- Cons: ❌ SVG logos must be exported as PNG first.

**Option B: SVG too, sanitised.**
- Idea: SVG allowed for logo keys only, cleaned on upload (for example with `enshrined/svg-sanitize`).
- Spec impact: a dependency; per-key type rules; FR-146-06 refuses SVG for the watermark.
- Pros: ✅ crisp logos at any size.
- Cons: ❌ a new dependency and a security-sensitive parser to keep current; ❌ different rules per key.

**Option C: SVG as is.**
- Idea: accept SVG unchanged.
- Spec impact: FR-146-01 only.
- Pros: ✅ simplest for SVG logos.
- Cons: ❌ stored XSS by anyone who can edit settings, on a URL that also works for guests.

### ~~Q-146-04~~ — The replaced file

**Outcome (contributor 2026-12-27): A.** The replaced file is deleted after a successful save when no site image key holds it any more; uploads never saved are left to Ghostbuster (FR-146-11, S-146-11).

**Context.** A setting can be replaced by a new upload or cleared. Each upload makes a new file name, so the old file is no longer used unless another key holds the same marker. Ghostbuster runs only by hand and dry by default.

**Option A (recommended): delete when the setting is saved.**
- Idea: `setConfigs` reads the old values of the site image keys before the update and deletes each old file no site image key still holds (FR-146-11).
- Spec impact: FR-146-11, S-146-11.
- Pros: ✅ no file left behind in the normal flow; ✅ one place, after the save, so a failed save deletes nothing.
- Cons: ❌ a few lines in `setConfigs`; ❌ uploads that are never saved still wait for Ghostbuster.

**Option B: leave it to Ghostbuster.**
- Idea: no delete in `setConfigs`; unused files under `site/` are orphans for Ghostbuster.
- Spec impact: FR-146-11 dropped.
- Pros: ✅ smallest change.
- Cons: ❌ old files stay until an admin runs Ghostbuster without dry run, which most never do.

**Option C: keep every file.**
- Idea: no delete at all, and Ghostbuster skips `site/` entirely.
- Spec impact: FR-146-11 dropped; FR-146-12 becomes "skip `site/`".
- Pros: ✅ an admin can go back to an old image by its marker.
- Cons: ❌ files pile up with no way to find or remove them from the UI.

### ~~Q-146-05~~ — Scope

**Outcome (contributor 2026-12-27): A.** The eight keys of the discussion; `gallery_header` stays a follow-up (DO-146-01, FR-146-05, FR-146-06).

**Context.** The discussion names the watermark (light and dark), the site logo, the landing logo and header logo, the landing backgrounds and the social media card. `gallery_header` (the header image of the gallery, `RootConfig::$header_image_url`) is a URL setting of the same kind.

**Option A (recommended): the eight keys of the discussion.**
- Idea: `watermark_photo_id`, `watermark_photo_id_dark`, `site_logo`, `landing_logo`, `landing_header_logo`, `landing_background_landscape`, `landing_background_portrait` (in `static` mode), `sm_card_image_url`.
- Spec impact: DO-146-01, FR-146-05, FR-146-06.
- Pros: ✅ what was asked; ✅ each key has a test.
- Cons: ❌ `gallery_header` stays URL-only until a follow-up (one enum case and one reader).

**Option B: those plus `gallery_header`.**
- Idea: a ninth case, `RootConfig` passes the value through the service.
- Spec impact: DO-146-01, FR-146-05, one more scenario.
- Pros: ✅ every image setting can take an upload.
- Cons: ❌ a little more to review; not asked for in the discussion.

**Option C: the watermark only.**
- Idea: start with `watermark_photo_id` and `watermark_photo_id_dark`, the case that today needs a private album.
- Spec impact: DO-146-01, FR-146-05, FR-146-08 dropped.
- Pros: ✅ smallest first step.
- Cons: ❌ the logos and backgrounds, which are just as awkward today, wait for a second PR with the same plumbing.

### ~~Q-146-06~~ — UI

**Outcome (contributor 2026-12-27): A.** An upload button next to each field: All settings, the landing page editor and the watermark page (FR-146-07 … FR-146-09, FR-146-13, UI-146-01 … 03).

**Context.** The logos and the card are edited in Settings › All settings (`ConfigGroup.vue`, `StringField.vue`); the backgrounds in the landing page editor (`LandingBackgroundField.vue`); the watermarks on the watermark page (`WatermarkPreview.vue`) and in All settings. No v8 view uses `UFileUpload` yet; the existing uploads use a hidden native input (`AlbumTracks.vue`).

**Option A (recommended): an upload button next to each field.**
- Idea: `SiteImageField.vue` in All settings (chosen by `is_site_image`), plus the same button in `LandingBackgroundField.vue` (static mode) and `WatermarkPreview.vue`. Nuxt UI `UFileUpload` whose default slot renders a `UButton` calling the slot's `open()`.
- Spec impact: FR-146-07 … FR-146-09, FR-146-13, UI-146-01 … 03.
- Pros: ✅ the image is set where the admin already looks; ✅ the existing save flow, preview and changed-field revert keep working.
- Cons: ❌ three places to wire (one service, one shared button markup).

**Option B: one "Site images" page.**
- Idea: a new admin page listing the eight images with upload and remove.
- Spec impact: a route, a view, a menu entry; FR-146-07 … 09 replaced.
- Pros: ✅ all images in one overview.
- Cons: ❌ a second place to edit the same settings; ❌ the landing and watermark previews do not see the change until reload.

**Option C: both.**
- Idea: A plus B.
- Spec impact: A and B together.
- Pros: ✅ overview and in-place editing.
- Cons: ❌ the most code for the same result.
