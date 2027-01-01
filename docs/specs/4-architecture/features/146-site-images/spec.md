# Feature 146 – Site Images

| Field | Value |
|-------|-------|
| Status | Ready – Q-146-01 … Q-146-10 answered (Q-146-06 C, Q-146-08 B, Q-146-09 B, Q-146-10 B, the others A) |
| Last updated | 2026-12-31 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #146 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Discussion [#5198](https://github.com/LycheeOrg/Lychee/discussions/5198) asks for an upload button next to the settings that need an image. The file is stored outside the photo library, on the same disk as the uploads, so S3 works too. Photo IDs and URLs keep working.

Today (master `0ce4e9e0`) each of these settings is a photo ID or a URL:

| Key | Holds today | Read by |
|-----|-------------|---------|
| `watermark_photo_id`, `watermark_photo_id_dark` | photo ID (SE) | `App\Image\Watermarker` (original `SizeVariant` of the photo), `WatermarkerEnabledCheck` |
| `site_logo` | URL | `InitConfig::$site_logo` |
| `landing_logo`, `landing_header_logo` | URL | `LandingPageResource` |
| `landing_background_landscape`, `landing_background_portrait` | URL, photo ID or album ID, by `landing_background_*_mode` | `LandingPageResource::resolveBackgroundUrl()`, `Meta` (fallback of the card) |
| `sm_card_image_url` | URL or photo ID | `Meta::resolveSmCardImageUrl()` |

So an admin either uploads the image as a photo, where it then sits in an album or in Unsorted, or hosts it somewhere else.

This feature adds one upload endpoint and one small service. An uploaded file goes to `site/<random>.<ext>` on the uploads disk. The setting then holds `site:<random>.<ext>`. Every reader passes the value through the service, which turns this marker into a URL or a file and leaves photo IDs and URLs as they are (ADR-146-01). Layers: one service, one config type with its migration, one request, one controller action and one resource, the readers above, `SettingsController::setConfigs`, `Ghostbuster`, three v8 editors, one v8 page with its admin tile, strings in every locale.

Each requirement names the question it rests on. The contributor chose A for Q-146-01 … Q-146-05 (2026-12-27). For Q-146-06 the maintainer asked for C, the upload buttons plus a "Site images" page (2026-12-28); the contributor answered the three questions the page raised: Q-146-07 A, Q-146-08 B, Q-146-09 B (2026-12-28).

## Goals
- G1: an admin uploads the image of each setting above right next to it, without creating a photo.
- G2: uploaded images work on the local disk and on S3, survive `lychee:ghostbuster` and leave no file behind when replaced.
- G3: existing photo IDs and URLs keep working unchanged, with no data migration.
- G4: an admin sees all eight images on one page and uploads or removes them there.

## Non-Goals
- N1: v7. The v7 settings list keeps its text fields (a `site_image` config uses the same text field as `string`); markers typed or saved there still work, since the server resolves them.
- N2: SVG, GIF and AVIF uploads (Q-146-03), cropping or resizing on upload, several images per setting.
- N3: a media library of site images (browse earlier uploads, reuse one file in several settings). The Site images page (FR-146-14) lists the eight settings, not files.
- N4: other image-like settings such as `gallery_header` (Q-146-05 B), the favicon and PWA icons.
- N5: moving existing photo-backed settings to uploaded files.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-146-01 | Upload: `POST /api/v2/Settings::uploadSiteImage` with one file `file`. Only users who may edit settings (`SettingsPolicy::CAN_EDIT`, as `GetAllConfigsRequest`). `SiteImages::store()` first loads the file with Lychee's `ImageHandler::load()` (Imagick, else GD), which decodes the pixel data, then stores it; the response is `SiteImageResource { value: "site:<name>", url }`. The endpoint changes no setting: the editor puts `value` into the field, and the normal save writes it (FR-146-07 … 09). The route leaves the `api` group's `content_type:json` and requires `content_type:multipart`, as `Album::tracks`. | 201 with value and URL. | `file` is required, `mimetypes:image/png,image/jpeg,image/webp` (checked on the content), `dimensions:min_width=1,min_height=1` (the image header must parse to a size, `getimagesize()`), `max:10240` (10 MB, as `SelfieClaimRequest`); else 422. A file that passes the rules but does not decode (`load()` throws `MediaFileOperationException`): `MediaFileUnsupportedException` (422), nothing stored. | Not allowed: 403 (guest 401). Disk write fails (`put()` returns `false` on the `images` disk, which does not throw; `s3` throws): `FileOperationException` (500), nothing stored. | — | Discussion #5198; Q-146-03 A. |
| FR-146-02 | Storage: `site/<name>` on the active upload disk, `s3` when `Features::active('use-s3')`, else `images` (`StorageDiskType`). `<name>` is 24 random URL-safe characters (as album tracks) plus the extension of the detected type (`png`, `jpg`, `webp`), never the client's file name. | — | — | — | — | Q-146-01 A; ADR-146-01. |
| FR-146-03 | Value format: a site image key (a setting of the config type `site_image`, DO-146-01) holds a photo ID, a URL or a marker `site:<name>`. A marker is valid only if it matches `/\Asite:[A-Za-z0-9_-]{24}\.(png\|jpg\|webp)\z/` (`\z`, so a trailing newline never matches). `SiteImages::url($value)` returns the file's URL for a valid marker, `''` for an invalid one and the value itself otherwise. `SiteImages::file($value)` returns a `FlysystemFile` for a valid marker, else `null`. Neither checks that the file exists. | Photo IDs (24 characters, no `:` or `.`) and URLs (`://` or a leading `/`) never look like a marker. | On write, `Configs::sanity()` rejects a value of a `site_image` config that starts with `site:` but does not match the pattern (422 through `ConfigValueRule`). Other types, `string` included, are not checked for markers. Invalid markers from elsewhere (a database edit) never reach the disk. | A marker whose file is gone gives a broken image, like a broken URL today. | — | Q-146-02 A; ADR-146-01. |
| FR-146-04 | URL: on the `images` disk the plain disk URL (`Storage::disk('images')->url()`); on S3 `UrlGenerator::getAwsUrl()` (public URL or temporary link). Site images are public assets (logos on the login page), so they never go through `/image/` secure links. | — | — | — | — | Q-146-01 A. |
| FR-146-05 | Readers: `InitConfig::$site_logo`, `LandingPageResource::$landing_logo` and `$landing_header_logo`, `LandingPageResource::resolveStatic()` (backgrounds in `static` mode) and `Meta` (`sm_card_image_url`, and its fallback to `landing_background_landscape`) pass the value through `SiteImages::url()`. Each class resolves the service once. | A marker shows the uploaded image; IDs and URLs as today. | — | — | — | G1, G3; Q-146-05 A. |
| FR-146-06 | Watermark: when `watermark_photo_id` or `watermark_photo_id_dark` holds a marker, `Watermarker` loads `SiteImages::file()`; else the photo's original, as today. Both cases end in one `FlysystemFile` member per tone (today `$size_variant_watermark` and `$size_variant_watermark_dark`), cached per value as now. `WatermarkerEnabledCheck` accepts a marker in `watermark_photo_id` whose file exists and reports one whose file is missing; like today it does not check `watermark_photo_id_dark`. | Watermarking and the light/dark choice (Feature 140) work with uploaded files. | — | File missing (`exists()` false): watermarking is skipped and logged, as for an unknown photo ID today; diagnostics show an error. | Existing `Log::error` and diagnostics line. | Discussion #5198; Q-146-05 A. |
| FR-146-07 | Settings › All settings: `ConfigGroup.vue` renders each setting of type `site_image` (`config.type === 'site_image'`) with `SiteImageField.vue`: the label and the text input (photo ID, URL or marker, editable as today), with a 20 px thumbnail on a mid-grey ground at the start of the input (an image icon while there is none) and an icon-only upload button at its end, both inside the input. Upload sets the field to the returned value and marks it changed; the existing Save writes it. With Old settings style on, `ConfigGroup.vue` renders `OldField` for every key before any other branch, so these keys keep the plain text field there, without upload (a marker typed or kept there still works). An upload on `landing_background_landscape` or `landing_background_portrait` also sets that background's `landing_background_*_mode` field to `static`, as the Site images page does (FR-146-16), also when the field shows `static` already, since another editor may have changed the mode since the page loaded: the mode field then shows URL, marked changed when the saved mode is another, and Save writes both keys, so the landing page shows the upload instead of the photo or album it showed before; without the switch it would read the marker as that mode's photo or album ID and show its fallback. That `static` stays pending while the background's marker is pending, also through the reload after a write (General's included), which otherwise drops a pending value equal to the saved one (FR-139-17): when another editor has changed the mode since, the mode field shows URL, marked changed, and Save sends both. Once the marker is stored, the mode stays pending as any edit, while it differs from the stored mode. Reverting the mode field drops it as any edit. Typing in a background field leaves its mode as it is, as today. | Thumbnail from `preview_url` (FR-146-10), the upload's `url` or the value when it is a URL. | Client hint `accept="image/png,image/jpeg,image/webp"`; the server decides. | Upload fails: field and mode unchanged; for a 422 or 413 an error toast names the accepted files, any other failure is left to the global error overlay. The button shows as loading while the upload runs. | — | Q-146-06 C; Q-146-10 B. |
| FR-146-08 | Landing page editor: `LandingBackgroundField.vue` gets the same upload button in `static` mode, at the end of the URL input. Upload sets `value` to the marker and `resolvedUrl` to the URL, so the live preview shows it; `LandingConfig.vue` saves as today. The static-mode `watch(value)` never passes a marker on as a URL. It looks the marker up in one marker → URL map, filled from the upload and from the `preview_url` of every site image key in the `Settings::getAll` response `LandingConfig.vue` already loads (so a marker copied from another setting resolves too). A marker not in the map sets `resolvedUrl` to `''`, so the preview shows no image instead of falling back to the saved value. URLs pass as today. `save()` sends each background together with its `_mode` key when either of the two differs from the loaded values, and neither when both are unchanged (today it sends all four on every save). Together, because a value alone could land under a mode another editor changed since, and the reader would take a marker for an album ID. Neither, so that an editor left open never writes back a background the Site images page has replaced since: that would resend a marker whose file is gone and fail the whole save with 422 (FR-146-11). | — | — | As FR-146-07. | — | Q-146-06 C; Q-146-10 B. |
| FR-146-09 | Watermark page: `WatermarkPreview.vue` gets an upload button at the end of each photo ID input, before the refresh button. Upload sets the input to the marker and the preview image to the URL. The page keeps one URL per marker it knows (from the upload, and `preview_url` of the settings it loads); `loadOriginal()`, which page load, the refresh button and Enter call, shows that URL for a marker without calling `ModerationService.getPhoto()`, and shows the load error for a marker it has no URL for. The refresh button on a marker first reloads `Settings::getAll` and takes the fresh `preview_url`, since on a private S3 bucket the URL is a temporary link (`temporary_image_link_life_in_seconds`); an unsaved upload keeps its upload URL. `save()` sends `watermark_photo_id` only when it differs from the loaded value, as it already does for `watermark_photo_id_dark` (today it sends the light ID on every save), for the same reason as FR-146-08. | — | — | As FR-146-07. | — | Q-146-06 C; Q-146-10 B. |
| FR-146-10 | The `type` of a site image key in `ConfigResource` is `site_image`, and the resource gains `preview_url` (`SiteImages::url()` for a `site_image` config holding a marker, else `null`). The service is resolved once: `getAll` and `setConfigs`, which both return these resources, get `SiteImages` injected and hand it to `ConfigCategoryResource` and on to `ConfigResource` through their constructors; no resource resolves a service. | Editors know which keys get the upload button from the config type, without a second list in TypeScript. | — | — | — | Q-146-02 A, Q-146-06 C. |
| FR-146-11 | Replace and clear: `SettingsController::setConfigs` runs two transactions on every save, each of which first locks the site image key rows (`lockForUpdate()`, one query on the `key` index). First: read the old values, check every site image key in the request whose new value differs from the old one, run the update, commit. Second, after that commit: for each old valid marker, check again that no site image key holds it, then `SiteImages::release()` deletes its file. A save that writes one of these markers either commits before the second transaction (the recheck sees the marker, the file stays) or waits for its lock and then finds the file gone (422). A failed first commit deletes nothing. On SQLite, a supported database, `lockForUpdate()` adds no lock, so there the window between a save and another save or Ghostbuster stays open: a save can keep a marker whose file was just deleted. Both sides are admin actions, so the window is small and accepted. | Replacing or clearing a saved setting leaves no file behind; a saved marker always had its file at save time. | Only valid markers are deleted (FR-146-03). A changed site image key whose new value is a valid marker whose file does not exist (`SiteImages::file($value)->exists()` is false, e.g. deleted by another save or by Ghostbuster): `ValidationException` (422), nothing saved. | Delete fails (`delete()` returns `false` on the `images` disk, `s3` throws) or the second transaction throws (lock timeout, deadlock): caught and logged as a warning; the response reports the committed update; Ghostbuster removes the file later (FR-146-12). The config cache invalidation and the flush events run after the first commit and before the second transaction, so a cleanup failure never skips them. | `Log::warning` with the path. | Q-146-04 A. |
| FR-146-12 | Ghostbuster: `Ghostbuster::isInUse()` gets a `site/` branch: `Configs::query()->where('type_range', '=', ConfigType::SITE_IMAGE->value)->where('value', '=', 'site:' . <name>)->exists()`. A file under `site/` that no site image key holds is an orphan, like any other. With deletion on, the check and the delete of a `site/` file run in one `DB::transaction` that locks the site image key rows, as in FR-146-11, so a save that writes the marker either commits first (the file stays) or waits and gets a 422. On SQLite the lock does nothing (FR-146-11). | Saved site images are never deleted; uploads that were never saved are. | — | — | Existing Ghostbuster output. | Q-146-01 A; Feature 141. |
| FR-146-13 | Strings: new keys `settings.site_image.upload` "Upload image", `settings.site_image.preview` "Preview of the image", `settings.site_image.upload_failed` "The image could not be uploaded. Use PNG, JPEG or WebP up to 10 MB.", `settings.site_image.title` "Site images", `settings.site_image.remove` "Remove image", `settings.site_image.none` "No image", `settings.site_image.to_static` "Uploading an image switches the source to URL.", `settings.site_image.requires_se` "Requires Lychee SE" in all 26 locales, with the English text. Existing texts are reused where they fit: `all_settings` (row labels through `documentation`), `settings.all.save`, `settings.toasts.change_saved`, `landing_config.field_background_mode` and `landing_config.background_mode_options`, `watermark.preview.watermark_photo_id` and `…_dark`. | `LangTest` green. | — | — | — | Maintainer checklist (lang). |
| FR-146-14 | Site images page: a v8 view `SiteImages.vue` at `/admin/site-images` (route `site-images`), reached by a tile in `useAdminTiles.ts`: key `site-images`, group `extensions` after the landing page and watermark tiles, icon `lucide:images`, label `settings.site_image.title`, visible when `rights.settings.can_edit` (as the landing page tile). On open it loads `Settings::getAll` and shows one row per key in this order: `site_logo`, `landing_logo`, `landing_header_logo`, `landing_background_landscape`, `landing_background_portrait`, `sm_card_image_url`, `watermark_photo_id`, `watermark_photo_id_dark`. A row shows a 48 px thumbnail (from `preview_url`, the upload's `url` or the value when it is a URL; else a placeholder icon), the config's `documentation` as label, the value or "No image" (a background outside `static` shows none, FR-146-16), an upload button and a remove button (hidden while the value is empty). Upload calls API-146-01 and sets the row's value to the marker, with the thumbnail from `url`; Remove sets the value to `''`. | All eight images and their settings on one page. | Client hint `accept="image/png,image/jpeg,image/webp"`; the server decides. | `getAll` fails: the global error overlay, no rows. Upload fails: error toast `upload_failed`, row unchanged. | — | Q-146-06 C. |
| FR-146-15 | Saving the page: uploads and removals change only the page. A changed row shows the existing changed-field icon, and a click on it reverts the row to the loaded value, as in All settings; one Save button (`settings.all.save`), disabled while nothing changed, sends the changed keys, and only those, in one `Settings::setConfigs` call. Upload and remove are disabled while the save runs. After the save the rows take their values and `preview_url` from the response and the toast `settings.toasts.change_saved` shows; replaced files are deleted by FR-146-11. Unsaved changes are dropped when the page is left. | One save writes all changes; a wrong upload is discarded by leaving the page. | Server rules as for any `setConfigs` (FR-146-03, FR-146-11). | `setConfigs` fails (422, 403): error toast, the changes stay on the page. | — | Q-146-07 A. |
| FR-146-16 | Background rows: each shows its source, `landing_config.field_background_mode` with the `landing_config.background_mode_options` label of `landing_background_*_mode` (level 0, in the same `getAll`). In `static` mode the row works as the others, and Save sends `landing_background_*_mode` = `static` with every changed background, as FR-146-08 does. In any other mode the thumbnail is the placeholder, the row shows no value but the hint `settings.site_image.to_static` and no remove button (the value is a photo or album ID that belongs to the mode, or unused); an upload sets the value to the marker and the mode to `static`, and Save sends both keys. The landing page then shows the uploaded image instead of the photo or album it showed before. The landing page editor keeps its own button in `static` mode only (FR-146-08). | Every background can be replaced from the page. | — | As FR-146-14 and FR-146-15; a failed save leaves both keys unchanged. | — | Q-146-08 B. |
| FR-146-17 | Watermark rows without SE: when `is_se_enabled` (`LycheeState`) is false the two watermark rows are locked: upload and remove disabled, the label in `text-primary` as `require_se` labels in All settings, and the hint `settings.site_image.requires_se`; so they never change and Save never sends them. Without SE preview `getAll` leaves the two keys out (level 1), so the rows show the watermark page labels (`watermark.preview.watermark_photo_id`, `…_dark`) and no value. With SE both rows work as the others; the server rejects level-1 writes without SE anyway (`ConfigKeyRequireSupportRule`). | The page always lists the same eight rows. | — | — | — | Q-146-09 B. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-146-01 | Only settings editors upload. The type is checked on the content, the extension comes from the detected type, the name is random. The web server serves `uploads/` as static files by extension, so an upload is always served with an image type (`image/png`, `image/jpeg`, `image/webp`), which browsers never run. On S3, `store()` sets `ContentType` from the detected type when it writes the object. No SVG (Q-146-03 A). | Security | Upload tests: SVG, a text file renamed `.png` and a non-admin are rejected (S-146-02 … 04); the stored file's MIME type is the detected one (S-146-01). | `docker/nginx.conf`, `docker/Caddyfile` | Q-146-03 A. |
| NFR-146-02 | No path outside `site/` is ever read or deleted through a marker. | Security | Unit tests with `site:../x`, `site:a/b.png`, wrong extensions (S-146-07). | — | FR-146-03. |
| NFR-146-03 | Ghostbuster costs one query on the small `configs` table per file under `site/`, and two more (the row lock and the check again under it) per orphan it deletes. | Performance | S-146-12. | Feature 141 | Maintainer checklist (per-item indexed lookups). |
| NFR-146-04 | No new dependency: `UFileUpload` from Nuxt UI 4 (already installed), FormData through axios as `track-service.ts`. | AGENTS.md | `package.json`, `composer.json` unchanged. | — | AGENTS.md. |
| NFR-146-05 | The upload and remove buttons have a text label for screen readers (an icon-only button sits in a `UTooltip` and carries the same text as `aria-label`), the thumbnail an `alt` text, and a locked row says why in text (FR-146-13, FR-146-17). | Accessibility | Vitest on the labels. | — | — |
| NFR-146-06 | Backups and Docker: the files live in the uploads folder, which the Docker image already mounts (`./lychee/uploads`) and which upload backups already cover. | Operations | Plan assumption; noted in the PR. | `docker-compose.yaml` | Q-146-01 A. |

## UI / Interaction Mock-ups

UI-146-01 – Settings › All settings, Mod Welcome (one site image key):

```
+----------------------------------------------------------------------+
|  URL of logo image in the header bar                                 |
|  When set, replaces the website title text in the gallery header bar.|
|                         [ [▣] site:Xy3…Qa.webp         (!) [⇪] ]    |
+----------------------------------------------------------------------+
   [⇪] Upload image: file dialog, PNG, JPEG or WebP; spins while uploading
   [▣] 20 px thumbnail of the current image on mid-grey, an image icon
       while there is none; the input keeps the width of other text rows
   (!) existing changed-field icon: shown after an upload or edit,
       a click reverts to the saved value; Save writes the change
```

UI-146-02 – Landing page editor, background in static mode:

```
+----------------------------------------------------------------------+
|  Background (Landscape)   Source [ Static URL      v ]               |
|  Image URL  [ https://…/bg.jpg                                 [⇪] ] |
+----------------------------------------------------------------------+
   after upload: [ site:Q2…9k.jpg ] and the live preview shows the file
```

UI-146-03 – Watermark page, settings section:

```
+--------------------------------------------------+
| Watermark Image ID                               |
| [ site:Lm…7c.png                  [⇪] ] [⟳]       |
| Photo ID of the image used as watermark. Open a  |
| photo and copy the last 24 characters from the   |
| URL.                                             |
+--------------------------------------------------+
   label, placeholder and hint stay as today (FR-146-13); the same
   for the dark watermark input
```

UI-146-04 – Admin page tile and the Site images page (FR-146-14, FR-146-15):

```
Admin › Extensions
  [ Landing page ]  [ Watermark ]  [ Site images ]  [ Gallery sizes ] …

+----------------------------------------------------------------------+
|  Site images                                                [ Save ] |
+----------------------------------------------------------------------+
|  [▣]  URL of logo image in the header bar                            |
|       site:Xy3…Qa.webp                           (!)   [⇪]  [✕]      |
|  [ ]  URL of logo image in the landing view                          |
|       No image                                         [⇪]           |
|  [▣]  URL of logo image in the landing page header                   |
|       https://example.com/logo.png                     [⇪]  [✕]      |
|  …    backgrounds (UI-146-05), social media card, watermarks         |
+----------------------------------------------------------------------+
   [▣] 48 px thumbnail; [ ] placeholder icon when there is nothing to show
   [⇪] Upload image, [✕] Remove image: icon buttons with tooltip and
       aria-label; Remove is hidden while the value is empty
   (!) existing changed-field icon after an upload or remove; Save is
       disabled until a row changed and writes all changed rows at once
```

UI-146-05 – Background row whose source is not URL (FR-146-16):

```
|  [ ]  Value for landscape background (URL, photo ID, or album ID)    |
|       Source: Random photo from album                                |
|       Uploading an image switches the source to URL.   [⇪]           |
   no [✕]: the value belongs to the source; after an upload the row
   reads "Source: URL", shows the new image and (!), Save writes both
```

UI-146-06 – Watermark rows without SE (FR-146-17):

```
|  [ ]  Watermark Image ID                                             |
|       Requires Lychee SE                               [⇪]           |
|  [ ]  Dark Watermark Image ID                                        |
|       Requires Lychee SE                               [⇪]           |
   without SE and SE preview: watermark page labels in the SE colour
   (text-primary), no value, [⇪] disabled; with SE preview the setting
   label, the saved value, the thumbnail and [✕] show, all disabled
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-146-01 | Admin uploads a PNG: 201, `value` matches the marker pattern, file stored at `site/<name>` on the active disk with MIME type `image/png`, `url` points to it, no config changed. |
| S-146-02 | Upload of an SVG: 422, nothing stored. |
| S-146-03 | Upload of a text file named `logo.png`: 422 (content check). |
| S-146-04 | Upload by a non-admin user: 403; by a guest: 401. |
| S-146-05 | Upload over 10 MB: 422. A file with a PNG signature whose header gives no size: 422. A PNG with a valid header and broken pixel data: 422, nothing stored. |
| S-146-06 | `SiteImages::url()`: a photo ID and a URL come back unchanged; a valid marker gives the disk URL (local) or the S3 URL. |
| S-146-07 | `SiteImages::url()` and `file()` with `site:../x.png`, `site:a/b.png`, `site:<24>.svg` and a valid marker followed by a newline: `''` and `null`, no disk access. `setConfigs` with such a value for `site_logo`: 422. |
| S-146-08 | `site_logo`, `landing_logo`, `landing_header_logo`, a static landing background and `sm_card_image_url` holding a marker: `InitConfig`, `LandingPageResource` and `Meta` give the file's URL. |
| S-146-09 | `watermark_photo_id` holding a marker: the Watermarker applies the uploaded file; with `watermark_photo_id_dark` also a marker, the light/dark choice picks between the two files. |
| S-146-10 | `WatermarkerEnabledCheck` with a marker whose file exists: no error; file missing: error. |
| S-146-11 | `setConfigs` replaces a marker: the old file is gone, the new one stays. Clearing the value: file gone. The same marker in two keys, one cleared: file stays. A delete that fails: save succeeds, warning logged. Saving a valid marker whose file does not exist: 422, no setting changed. |
| S-146-12 | Ghostbuster with `--dryrun=0`: a saved site image stays, an unsaved upload under `site/` is removed. The second `setConfigs` transaction throws: the save still returns 200 with the new values and the old file is left. |
| S-146-13 | `GET Settings::getAll`: site image keys carry `type` `site_image` and `preview_url` for markers; other keys keep their type and have `null`. |
| S-146-14 | All settings site image row: upload emits `filled` with the marker and shows the thumbnail; `SiteImageUpload` shows loading while it runs, an error toast for a 422 or 413 and none for other failures, and keeps the value. `ConfigGroup`: an upload on a background also fills its mode with `static`, also when the mode is `static` already; the mode field shows URL, marked changed when the saved mode is another; typing fills only the background. `Settings`: after an upload on a background whose saved mode is `static`, a General write whose reload brings another editor's mode keeps the pending `static`: the mode field shows URL, marked changed, and Save sends it with the marker; a reverted mode stays reverted, a typed marker brings no mode; a marker the reload returns as stored is no longer pending, and its mode stays pending while it differs from the stored one. |
| S-146-15 | `LandingBackgroundField` in static mode: upload sets `value` to the marker and `resolvedUrl` to the upload's URL, which the value watcher keeps; a saved marker on load shows its `preview_url`; a marker copied from another site image key shows that key's `preview_url`; an unknown marker sets `resolvedUrl` to `''`; a URL sets it as today; other modes show no upload button. |
| S-146-16 | `WatermarkPreview`: upload sets the input and the preview; a saved marker shows its `preview_url` on load; the refresh button and Enter on a marker show its URL and call no `getPhoto()`; refresh on a saved marker reloads `Settings::getAll` and shows the new `preview_url`; an unknown marker shows the load error. |
| S-146-17 | `LangTest`: the new keys exist in every locale. |
| S-146-18 | `SiteImages.vue` lists the eight keys in the fixed order, with the thumbnail from `preview_url` or a URL value, the placeholder for a photo ID and "No image" for an empty value. The `site-images` tile is visible with `settings.can_edit` and hidden without. |
| S-146-19 | An upload marks its row changed and enables Save; Remove sets the value to `''`; Save sends one `setConfigs` call with only the changed keys and the rows then show the response's values and `preview_url`. A failed upload shows the error toast and leaves the row; a failed save shows the error toast and keeps the changes. |
| S-146-20 | A background in `random_from_album` mode shows its source and the hint and has no remove button; after an upload, Save sends the marker and `landing_background_landscape_mode` = `static`. In `static` mode a changed background is sent with `landing_background_landscape_mode` = `static` as well. |
| S-146-21 | Without SE the two watermark rows are disabled, show the hint and are never in the save payload; when `getAll` leaves them out they show the watermark page labels. With SE they upload, remove and save as the others. |

## Test Strategy
Tests are written first and fail before the code they cover (plan, increments I1 … I6).
- **Service (PHP):** `tests/Unit/Services/SiteImagesTest.php` with `Storage::fake()` (S-146-06, S-146-07, the `release()` part of S-146-11); the write check of S-146-07 in `UpdateSettingsTest`.
- **Upload (PHP):** `tests/Feature_v2/Settings/UploadSiteImageTest.php`, next to `UpdateSettingsTest` (S-146-01 … 05).
- **Readers (PHP):** cases added to `tests/Feature_v2/LandingPageResource/LandingPageContentTest.php`, `tests/Unit/View/Components/MetaTest.php` and `GetAllSettingsTest` (S-146-08, S-146-13); `site_logo` through `Gallery::Init`.
- **Watermark (PHP):** cases in `tests/ImageProcessing/Image/WatermarkerTest.php`, `WatermarkLightDarkTest.php` and `tests/Unit/Actions/Diagnostics/WatermarkerDiagnosticTest.php` (S-146-09, S-146-10).
- **Release and Ghostbuster (PHP):** cases in `UpdateSettingsTest` (S-146-11) and `tests/ImageProcessing/Commands/GhostbusterTest.php` (S-146-12).
- **Frontend (Vitest, `vp test`):** `resources/js/tests/v8/components/forms/settings/SiteImageUpload.test.ts` and the site image cases of `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` and `resources/js/tests/v8/views/admin/Settings.test.ts` (S-146-14), `resources/js/tests/v8/components/landing/LandingBackgroundField.test.ts` and `resources/js/tests/v8/views/admin/LandingConfig.test.ts` (S-146-15, the save of FR-146-08), `resources/js/tests/v8/views/admin/WatermarkPreview.siteImage.test.ts` (S-146-16, the save of FR-146-09), `resources/js/tests/v8/views/admin/SiteImages.test.ts` (S-146-18 … S-146-21) and `resources/js/tests/v8/composables/useAdminTiles.test.ts` (the tile of S-146-18); `SiteImageService` and `SettingsService` mocked.
- **Browser check:** upload a logo, a background and both watermarks on a local install, then reload; replace one and check the old file is gone; on the Site images page upload and remove, save, reload, and replace a background whose source is an album (the landing page then shows the upload); the page without SE; 390 px width.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-146-01 | Config type `App\Enum\ConfigType::SITE_IMAGE = 'site_image'`. Migration `2026_12_31_000001_site_image_config_type.php` sets `type_range` to it for `watermark_photo_id`, `watermark_photo_id_dark`, `site_logo`, `landing_logo`, `landing_header_logo`, `landing_background_landscape`, `landing_background_portrait` and `sm_card_image_url` (`down()`: back to `string`). | backend, DB |
| DO-146-02 | `App\Services\SiteImages`: `store(UploadedFile): string` (marker), `url(string): string`, `file(string): ?FlysystemFile`, `release(array<string,string> $old_values): void`. `UrlGenerator` is constructor-injected; the disk is read once from `Features::active('use-s3')`. Resolved once per request by the controller actions and the readers that use it (FR-146-05, FR-146-10). | backend |
| DO-146-03 | Marker `site:<name>`, pattern of FR-146-03, ≤ 34 characters (the `configs.value` column holds 200). | configs |
| DO-146-04 | `App\Http\Resources\Models\SiteImageResource { value: string, url: string }`, transformed to TypeScript. | backend, TS types |
| DO-146-05 | `ConfigResource`: `type` `site_image` and the field `preview_url: ?string` (FR-146-10). | backend, TS types |
| DO-146-06 | `resources/js/v8/services/site-image-service.ts` (`upload(file: File)`, FormData), `resources/js/v8/components/forms/settings/SiteImageUpload.vue` (the upload button, emits `uploaded`) and `SiteImageField.vue` (text input, thumbnail, upload button and reset of a `site_image` setting). | v8 |
| DO-146-07 | `resources/js/v8/views/admin/SiteImages.vue` (route `site-images` in `resources/js/router/paths.ts` and `resources/js/v8/router/routes.ts`) and the `site-images` entry in `useAdminTiles.ts`. Rows and changes are local state of the view, which nothing else reads; it uses `site-image-service.ts`, `SettingsService` and `LycheeState` (`is_se_enabled`). | v8 |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-146-01 | REST `POST /api/v2/Settings::uploadSiteImage` | Stores one image, returns `SiteImageResource`. | `App\Http\Requests\Settings\UploadSiteImageRequest`, `App\Http\Controllers\Admin\SiteImageController::upload`; `->withoutMiddleware(['content_type:json'])->middleware(['content_type:multipart'])`. |
| API-146-02 | REST `POST /api/v2/Settings::setConfigs` | Unchanged contract; releases replaced files (FR-146-11). Also the save of the Site images page (FR-146-15). | — |
| API-146-03 | REST `GET /api/v2/Settings` (getAll) | `type` `site_image` and the field `preview_url` (FR-146-10). Also loaded by the Site images page (FR-146-14). | — |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-146-01 | All settings field | FR-146-07, mock-up above. |
| UI-146-02 | Landing background, static mode | FR-146-08, mock-up above. |
| UI-146-03 | Watermark page inputs | FR-146-09, mock-up above. |
| UI-146-04 | Site images page and its tile | FR-146-14, FR-146-15, mock-up above. |
| UI-146-05 | Background row whose source is not URL | FR-146-16: source and hint, no remove; an upload switches the source to URL on Save. |
| UI-146-06 | Watermark rows without SE | FR-146-17: locked, SE colour and hint. |

## Telemetry & Observability
One `Log::warning` when a replaced file cannot be deleted (FR-146-11). Nothing else: uploads are admin actions without events.

## Documentation Deliverables
- Roadmap row (Planning now; status updates during implementation).
- Knowledge map at implementation: a short "Site images (Feature 146)" entry (marker, `site/` on the uploads disk, readers, Ghostbuster branch, the Site images page).
- ADR-146-01 (Q-146-01, Q-146-02), added with this spec.

## Fixtures & Sample Data
Small PNG, JPEG and WebP files and one SVG under `tests/Samples/` (reuse existing samples where they fit).

## Spec DSL

```
domain_objects:
  - id: DO-146-01
    name: App\Enum\ConfigType::SITE_IMAGE
    migration: 2026_12_31_000001_site_image_config_type
    keys: [watermark_photo_id, watermark_photo_id_dark, site_logo, landing_logo, landing_header_logo,
             landing_background_landscape, landing_background_portrait, sm_card_image_url]
  - id: DO-146-02
    name: App\Services\SiteImages
    methods: [store, url, file, release]
  - id: DO-146-03
    name: site image marker
    pattern: "/\\Asite:[A-Za-z0-9_-]{24}\\.(png|jpg|webp)\\z/"
    path: "site/<name>"
routes:
  - id: API-146-01
    method: POST
    path: /api/v2/Settings::uploadSiteImage
    body: multipart file
    response: SiteImageResource
ui_states:
  - id: UI-146-01
    description: Upload button and thumbnail next to site image keys in All settings
  - id: UI-146-02
    description: Upload button for a static landing background
  - id: UI-146-03
    description: Upload buttons on the watermark page
  - id: UI-146-04
    description: Site images page at /admin/site-images with one Save button, tile in the extensions group
  - id: UI-146-05
    description: Background row outside static mode, upload switches the source to static
  - id: UI-146-06
    description: Watermark rows locked without SE
```

## Appendix
Why not a photo: a photo needs an album or Unsorted, shows up in search, counts in statistics and can be deleted by someone tidying the gallery, which silently breaks the setting. A site image belongs to the setting that holds it.
