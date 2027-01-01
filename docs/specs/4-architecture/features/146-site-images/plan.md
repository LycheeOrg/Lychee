# Feature Plan 146 – Site Images

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Testing – I1 … I6 done, browser check passed (T-146-16); the rollback note for the upgrade docs (T-146-17) is LycheeOrg/LycheeOrg.github.io#392; maintainer review of 2026-12-31 applied (T-146-18)  
_Last updated:_ 2026-12-31

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An admin uploads the watermarks, logos, landing backgrounds and social media card next to their settings or on one Site images page; the files live in `site/` on the uploads disk, survive Ghostbuster and are removed when replaced (G1 … G4). Success: S-146-01 … S-146-21 covered by the tests named in the spec; `vp check --fix`, `vp run typecheck`, `vp test` green; `php artisan test --filter=` the PHP classes below green; `make phpstan` clean; browser check done.

## Scope Alignment
- **In scope:** FR-146-01 … FR-146-17, NFR-146-01 … NFR-146-06.
- **Out of scope:** N1 … N5 (v7, SVG/GIF/AVIF and image editing, a media library, other image settings, moving existing settings).

## Dependencies & Interfaces
- Backend: `app/Enum/ConfigType.php` (new case `SITE_IMAGE`), `database/migrations/` (new `2026_12_31_000001_site_image_config_type.php`), `app/Models/Configs.php`, `app/Services/` (new `SiteImages`), `app/Http/Requests/Settings/` (new `UploadSiteImageRequest`), `app/Http/Controllers/Admin/` (new `SiteImageController`), `app/Http/Resources/Models/` (new `SiteImageResource`, `ConfigResource`), `routes/api_v2.php`, `app/Http/Controllers/Admin/SettingsController.php` (`setConfigs`), `app/Http/Resources/GalleryConfigs/InitConfig.php`, `app/Http/Resources/GalleryConfigs/LandingPageResource.php`, `app/View/Components/Meta.php`, `app/Image/Watermarker.php`, `app/Actions/Diagnostics/Pipes/Checks/WatermarkerEnabledCheck.php`, `app/Console/Commands/Ghostbuster.php`.
- Frontend: `resources/js/v8/services/` (new `site-image-service.ts`), `resources/js/v8/components/forms/settings/` (new `SiteImageUpload.vue` and `SiteImageField.vue`), `resources/js/stores/` (new `SiteImagesState.ts`), `resources/js/v8/components/settings/ConfigGroup.vue`, `resources/js/v8/components/landing/LandingBackgroundField.vue`, `resources/js/v8/views/admin/LandingConfig.vue`, `resources/js/v8/views/admin/WatermarkPreview.vue`, `resources/js/v8/views/admin/` (new `SiteImages.vue`), `resources/js/router/paths.ts`, `resources/js/v8/router/routes.ts`, `resources/js/v8/composables/useAdminTiles.ts`, `resources/js/lychee.d.ts` (regenerated).
- Nuxt UI `UFileUpload`, `UButton`; Laravel `Storage`, `UrlGenerator`. No new dependency.
- Tests: PHPUnit (`Unit`, `Feature_v2`, `ImageProcessing`), Vitest (`resources/js/tests/**/*.test.ts`).

## Assumptions & Risks
- **Assumptions:** the uploads disk is writable by PHP (photos already need it); the web server serves `uploads/` directly with a content type by extension (the shipped `nginx.conf` and `Caddyfile` do).
- **Risks / Mitigations:**
  - Ghostbuster deletes saved site images → `site/` branch in `isInUse()` lands in the same increment as the first write (I1), with its test (S-146-12).
  - A marker typed by hand points outside `site/` → strict pattern before any disk access (FR-146-03, S-146-07).
  - SVG with scripts on the own origin → SVG refused (Q-146-03 A, S-146-02).
  - Switching `use-s3` on after uploading → the marker has no disk, the files stay on the local disk and the links break; rare, admins upload again; stated in the PR. Option B of Q-146-02 would avoid it.
  - S3 temporary links in cached responses (`InitConfig`, landing) expire like photo links do today → same behaviour as photos; no new handling.
  - An upload left unsaved is removed by a Ghostbuster run in between → acceptable: re-upload; Ghostbuster runs only by hand.
  - The settings editors put a marker where a URL or photo ID is expected (landing preview, watermark preview) → FR-146-08 and FR-146-09 say how each editor turns a marker into a URL; S-146-15 and S-146-16 test load, upload, refresh and Enter.
  - Two saves that touch site image keys at once could delete a file the other one just referenced → `setConfigs` locks the site image key rows for the read, the file check and the update, and again after the commit for the reference recheck and the delete; a save that writes a marker either commits first (the recheck keeps the file) or waits and gets a 422 (FR-146-11). The test suite runs SQLite in one process, so the interleaving is checked in review; the 422 for a missing file is tested. On SQLite, a supported production database, `lockForUpdate()` is a no-op, so there the window stays open (a save can keep a marker whose file another save or Ghostbuster just deleted); admin-only and small, accepted.
  - Rolling back to a release without this feature while site images are saved → the older Watermarker reads a marker as an unknown photo ID and skips, and an older Ghostbuster with deletion on removes `site/` files as orphans → the upgrade notes say to first copy `site/` from the active uploads disk (local `uploads/site/` or the S3 bucket), then clear the site image settings (clearing deletes the files, FR-146-11), then roll back (T-146-17).
  - The Site images page and the in-place editors edit the same settings → each loads `getAll` when opened and sends its site image keys (and the background modes) only when changed, so the last save wins per key and an editor left open never resends a marker whose file a later save deleted (422, FR-146-11). Today `LandingConfig.vue` sends both backgrounds and `WatermarkPreview.vue` the light watermark on every save; FR-146-08 and FR-146-09 change that, a background always together with its mode (T-146-11, T-146-12).
  - An upload on a background whose source is a photo or an album changes the landing page source → on the Site images page the row says so before the upload, in All settings the mode field shows URL after the upload, marked changed when the saved mode is another, and Save writes both keys, the `static` kept pending through a reload (FR-146-07, FR-146-16, Q-146-08 B, Q-146-10 B).
  - Without SE the watermark rows cannot be saved → locked in the UI (FR-146-17); `ConfigKeyRequireSupportRule` rejects level-1 writes on the server as today.
  - The `images` disk does not throw on a failed write or delete → `store()` and `release()` check the return value as well as catching (FR-146-01, FR-146-11).
  - A file with a valid header and broken pixel data → `store()` decodes it with `ImageHandler::load()` before writing; one decode per admin upload (FR-146-01).
  - `secure_image_link_enabled` with a web server that blocks `uploads/` → site images are public assets and use the plain URL (FR-146-04); noted in the PR.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against code and tests, record a Requirement → Code → Tests table here, rerun the commands of every increment, and note the browser check.

### Drift gate report – 2026-12-28

Contributor self-review after T-146-01 … T-146-13 and the in-repo parts of T-146-17, on the last commit of I4; rows for FR-146-14 … 17 and the editor saves added after I5 (2026-12-29). Rows follow the config type of the maintainer review (2026-12-31, T-146-18).

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-146-01, NFR-146-01 | `UploadSiteImageRequest` (settings editors, PNG/JPEG/WebP, 10 MB), `Admin\SiteImageController::upload()`, `SiteImageResource`, route `Settings::uploadSiteImage` (`content_type:multipart`), `SiteImages::store()` (`ImageHandler::load()` first, return value checked, `ContentType` on S3) | `UploadSiteImageTest`, `SiteImagesTest` |
| FR-146-02, FR-146-04 | `SiteImages` (disk from `use-s3`, random name, extension from the detected type; `url()` with the disk URL or `UrlGenerator::getAwsUrl()`) | `SiteImagesTest` |
| FR-146-03, NFR-146-02 | `SiteImages::MARKER_PATTERN`, `path()`, `url()`, `file()`; `Configs::sanity()` (`site_image` type only, `siteImageMarkerMessage()`) | `SiteImagesTest`, `UpdateSettingsTest::testInvalidSiteImageMarkerIsRejected` |
| FR-146-05 | `InitConfig`, `LandingPageResource` (`SiteImages` as a private property), `Meta` | `ConfigTest`, `LandingPageContentTest`, `MetaTest` |
| FR-146-06 | `Watermarker::find_watermark_file()` (one `FlysystemFile` per tone, cached per value), `WatermarkerEnabledCheck` | `WatermarkerTest`, `WatermarkLightDarkTest`, `WatermarkerDiagnosticTest` |
| FR-146-07 | `SiteImageField.vue`, `SiteImageUpload.vue`, `ConfigGroup.vue` branch for type `site_image` (an upload on a background also fills its `_mode` with `static`), `SliderField.vue` (follows a pending edit of its key), `SettingsState.applyConfigs()` (keeps that `_mode` pending through a reload while the marker is), `SiteImagesState.preview()` | `SiteImageUpload.test.ts`, `ConfigGroup.test.ts`, `Settings.test.ts` |
| FR-146-08 | `LandingBackgroundField.vue`, `LandingConfig.vue` (`backgroundConfigs()`: a background and its mode both or neither), `stores/SiteImagesState.ts` | `LandingBackgroundField.test.ts`, `LandingConfig.test.ts` |
| FR-146-09 | `WatermarkPreview.vue` (`loadOriginal()` marker branch, `refresh()`, `uploaded()`, `watermark_photo_id` only when changed), `stores/SiteImagesState.ts` | `WatermarkPreview.siteImage.test.ts`, `WatermarkPreview.test.ts` |
| FR-146-10 | `ConfigResource` (type `site_image`, `preview_url`), `ConfigCategoryResource`, `SettingsController::getAll()` / `setConfigs()` hand the service down; `resources/js/lychee.d.ts` | `GetAllSettingsTest::testSiteImageKeysCarryPreview` |
| FR-146-11 | `SettingsController::setConfigs()` (`updateConfigs()` under `SiteImages::lock()`), `SiteImages::rejectMissingFiles()` / `release()` | `UpdateSettingsTest` (replace, clear, shared file, missing file, failing delete, failing cleanup) |
| FR-146-12, NFR-146-03 | `Ghostbuster::isInUse()` `site/` branch, `deleteOrphan()` under the row lock | `GhostbusterTest::testKeepsSiteImages` |
| FR-146-13, NFR-146-05 | `lang/<26 locales>/settings.php` (`site_image.*`); button `aria-label`, thumbnail `alt` | `LangTest`, `SiteImageUpload.test.ts`, `ConfigGroup.test.ts` |
| FR-146-14, FR-146-15 | `v8/views/admin/SiteImages.vue` (rows, `changes`, `save()`), route `site-images` in `router/paths.ts` and `v8/router/routes.ts`, tile in `v8/composables/useAdminTiles.ts` | `SiteImages.test.ts`, `v8/composables/useAdminTiles.test.ts` |
| FR-146-16 | `SiteImages.vue` (`mode()`, `otherSource()`, the `_mode` = `static` entry in `changes`) | `SiteImages.test.ts` |
| FR-146-17 | `SiteImages.vue` (`locked()` from `LycheeState.is_se_enabled`, labels from `watermark.preview` when `getAll` leaves the keys out) | `SiteImages.test.ts` |
| NFR-146-04 | no change to `package.json` or `composer.json` | review |
| NFR-146-06 | files under `uploads/site/` (Docker volume) | plan assumption |

**Results of the last runs.** After the review fixes of 2026-12-28, PHP, one class at a time on SQLite: `SiteImagesTest` 12, `UploadSiteImageTest` 8, `GetAllSettingsTest` 6, `UpdateSettingsTest` 38, `Album\ConfigTest` 2, `LandingPageContentTest` 4, `MetaTest` 42, `WatermarkerDiagnosticTest` 6, `WatermarkerTest` 47, `WatermarkLightDarkTest` 61, `GhostbusterTest` 9: 235 passed (2857 assertions), none failed. `SizeVariantVersionGuardTest` 4 and `LangTest` 2 passed in the run before, and neither their code nor `lang/` changed since. `rector process` and `php-cs-fixer fix` on the 10 PHP files of the fixes: nothing to change (`lang/` is outside the fixer's config, as the files come from Weblate). `phpstan analyse`: no errors. Frontend: `vp check --fix` 0 errors (11 warnings, none in the changed files), `vp run typecheck` clean, `vp test` 170 files, 1494 tests passed. `public/uploads/site/` holds only its empty `index.html` after the runs.

**Generated types.** `php artisan typescript:transform` writes `resources/js/lychee.d.ts` and then fails in its Prettier step (no Node in the PHP image); the output was formatted with `vp fmt` and only the Feature 146 hunks (`SiteImageKey`, `SiteImageResource`, `is_site_image`, `preview_url`) were kept.

**Interpretations (low impact, no question logged).**
- `SiteImages::lock()` is public, so `setConfigs` and Ghostbuster share one lock query; `release()` opens the second transaction itself and logs a failure instead of throwing, since the save has already committed. Every save takes the lock, with or without a site image key in it.
- `preview_url` is `''` for an invalid marker (what `url()` returns), `null` for a photo ID or URL.
- `ConfigResource::fromModel()` and `ConfigCategoryResource::fromModel()` were removed: every caller now passes the service through the constructor (FR-146-10).
- `setConfigs` keeps its old body in `updateConfigs()`; `SiteImages::rejectMissingFiles()` gives the 422 for a marker without a file, "The selected site image no longer exists." under `configs` (no config key in the text). `SiteImages::isMarker()` is the one `site:` prefix check.
- A missing light marker file reuses the Watermarker's existing log line for a missing watermark; `WatermarkerEnabledCheck` has one new message for a missing site image.
- One shared upload button, `SiteImageUpload.vue`, serves the three editors, always in the input's trailing slot; the marker → URL map is the Pinia store `stores/SiteImagesState.ts`, as the maintainer prefers stores to provide/inject.
- A 422 or 413 upload shows the error toast that names the accepted files; every failure also shows the global axios error overlay, as album tracks do.
- Only the watermark page's refresh button reloads `preview_url` (FR-146-09 names the button); Enter reuses the known URL. A failed reload still loads the preview with the URL it has.
- `SiteImagesState.preview()` uses a value as thumbnail only when it is the known URL of a marker or starts with `http://` or `https://`, so a photo ID never becomes an image URL.
- All three upload buttons are icon-only with "Upload image" as `aria-label` (UI-146-01 … UI-146-03).

**Not verified here.** A save with a real SE licence. MySQL and PostgreSQL runs of the new test classes (CI). An upload to a real S3 bucket (the S3 branch is tested with a faked disk).

**Interpretations of I5 (low impact, no question logged).**
- A failed `getAll` leaves the page without rows and the error to the global error overlay; `SettingsService` has no error toast of its own.
- The changed icon is `ResetField`, as in All settings: a click reverts the row to the loaded value.
- Upload and remove sit in one `fieldset`, disabled while the row is locked or a save runs; locked watermark rows stay out of the save because they never change.
- The upload button shows its label as a tooltip in all four places (All settings, both editors, the page), as the remove button does.
- The tests of the landing editor's save and of the tile sit in new files, `LandingConfig.test.ts` and `v8/composables/useAdminTiles.test.ts`; the Feature 140 case in `WatermarkPreview.test.ts` now expects no `watermark_photo_id` when it is unchanged (FR-146-09).

**Results after I5 (2026-12-29, after Q-146-10).** `vp test` 180 files, 1573 tests passed; `vp run typecheck` clean; `vp check --fix` 0 errors; PHP `LangTest`, `SiteImagesTest`, `ConfigTest`, `LandingPageContentTest`, `MetaTest`, `PagesTest`: 111 passed (650 assertions).

**Left for later.** The rollback note for the upgrade docs (T-146-17) is written for the docs site (copy `site/` from the active uploads disk, clear the site image settings, then roll back) and goes out with the implementation PR. Not tested: a real SE licence and S3. The contrast axe reports on the page (primary button and `text-primary` labels, 2.7 : 1 in light) comes from app-wide colours.

## Increment Map

1. **I1 – Service, enum, Ghostbuster** (FR-146-02, FR-146-03, FR-146-04, FR-146-12, NFR-146-02, NFR-146-03)
   - _Preconditions:_ Q-146-01, Q-146-02 answered.
   - _Steps:_ red: `SiteImagesTest` (S-146-06, S-146-07), the write check in `UpdateSettingsTest`, Ghostbuster cases (S-146-12). Then the `site_image` config type with its migration, `App\Services\SiteImages` (`store`, `url`, `file`), the `Configs::sanity()` branch, the `site/` branch in `Ghostbuster::isInUse()`.
   - _Commands:_ `php artisan test --filter=SiteImagesTest`, `--filter=UpdateSettingsTest`, `--filter=GhostbusterTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ markers resolve, bad markers never touch the disk, Ghostbuster keeps saved files.
2. **I2 – Upload endpoint and config resource** (FR-146-01, FR-146-10, NFR-146-01)
   - _Preconditions:_ I1; Q-146-03 answered.
   - _Steps:_ red: `UploadSiteImageTest` (S-146-01 … 05), `GetAllSettingsTest` cases (S-146-13). Then `UploadSiteImageRequest`, `SiteImageController::upload`, `SiteImageResource`, the multipart route, `ConfigResource::$preview_url` with `SiteImages` handed down from `getAll` and `setConfigs`; `php artisan typescript:transform`.
   - _Commands:_ `php artisan test --filter=UploadSiteImageTest`, `--filter=GetAllSettingsTest`, `make phpstan`.
   - _Exit:_ admins upload, everyone else is refused, the settings list knows the keys.
3. **I3 – Readers, watermark, release** (FR-146-05, FR-146-06, FR-146-11)
   - _Preconditions:_ I1; Q-146-04, Q-146-05 answered.
   - _Steps:_ red: reader cases in `LandingPageContentTest`, `MetaTest` and the init test (S-146-08); `WatermarkerTest`, `WatermarkLightDarkTest`, `WatermarkerDiagnosticTest` cases (S-146-09, S-146-10); `UpdateSettingsTest` release cases (S-146-11). Then the readers, the Watermarker members, the diagnostics check, `SiteImages::release()` and its call in `setConfigs`.
   - _Commands:_ `php artisan test --filter=` each class above, `make phpstan`.
   - _Exit:_ every key shows the uploaded file; replaced files are gone.
4. **I4 – Editors and strings** (FR-146-07, FR-146-08, FR-146-09, FR-146-13, NFR-146-04, NFR-146-05)
   - _Preconditions:_ I2; Q-146-06, Q-146-10 answered.
   - _Steps:_ red: `SiteImageUpload.test.ts` and `ConfigGroup.test.ts` (S-146-14), `LandingBackgroundField.test.ts` and `LandingConfig.test.ts` (S-146-15), `WatermarkPreview.siteImage.test.ts` (S-146-16); `LangTest` (S-146-17). Then `site-image-service.ts`, `SiteImageUpload.vue` and `SiteImageField.vue`, the `ConfigGroup.vue` branch before the generic string branch with the mode switch on a background upload, the button in `LandingBackgroundField.vue` and `WatermarkPreview.vue`, the strings in 26 locales.
   - _Commands:_ `vp test` (those files), `php artisan test --filter=LangTest`, `vp check --fix`, `vp run typecheck`.
   - _Exit:_ every editor uploads and previews.
5. **I5 – Site images page** (FR-146-14, FR-146-15, FR-146-16, FR-146-17, NFR-146-05)
   - _Preconditions:_ I2 (resource fields, upload endpoint), I4 (`site-image-service.ts`, strings); Q-146-06 … Q-146-09 answered.
   - _Steps:_ red: `SiteImages.test.ts` (S-146-18 … S-146-21), the tile case in `v8/composables/useAdminTiles.test.ts`. Then the route in `paths.ts` and `routes.ts`, the tile, `SiteImages.vue`.
   - _Commands:_ `vp test` (those files), `vp check --fix`, `vp run typecheck`.
   - _Exit:_ the page lists, uploads, removes and saves; backgrounds outside `static` switch on Save; watermark rows locked without SE.
6. **I6 – Gate and docs**
   - _Steps:_ browser check (spec Test Strategy); knowledge map entry; roadmap; ADR-146-01 to Accepted; drift gate.
   - _Commands:_ full gate of AGENTS.md (PHP and frontend).

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-146-01 … S-146-05 | I2 / T-146-04, T-146-05 | `UploadSiteImageTest` |
| S-146-06, S-146-07 | I1 / T-146-01, T-146-02 | `SiteImagesTest`, `UpdateSettingsTest` (write check) |
| S-146-08 | I3 / T-146-07, T-146-08 | reader tests |
| S-146-09, S-146-10 | I3 / T-146-07, T-146-09 | watermark tests |
| S-146-11 | I3 / T-146-07, T-146-10 | `UpdateSettingsTest`, `SiteImagesTest` |
| S-146-12 | I1 / T-146-01, T-146-03 | `GhostbusterTest` |
| S-146-13 | I2 / T-146-04, T-146-06 | `GetAllSettingsTest` |
| S-146-14 … S-146-16 | I4 / T-146-11, T-146-12 | Vitest |
| S-146-17 | I4 / T-146-13 | `LangTest` |
| S-146-18 … S-146-21 | I5 / T-146-14, T-146-15 | `SiteImages.test.ts`, `useAdminTiles.test.ts` |

## Analysis Gate
2026-12-27, first run (spec author):
1. Specification completeness: pass. Goals, non-goals, FR-146-01 … 13, NFR-146-01 … 06, three mock-ups, scenarios; each FR names the question it depends on.
2. Open questions review: pass (rerun 2026-12-27). Q-146-01 … Q-146-06 answered with A, which the spec was written for; no requirement changed.
3. Plan alignment: pass. Increments map to FRs; each names the answered questions it rests on.
4. Tasks coverage: pass. Every FR maps to a task; every increment starts with red tests; success (S-146-01, S-146-06), validation (S-146-02 … 05, S-146-07) and failure branches (S-146-10, S-146-11, S-146-14) listed.
5. Working-agreement compliance: pass. No dependency; no data migration (existing values stay valid as they are); one concern (images of settings); Ghostbuster change scoped to `site/`.
6. Tooling readiness: pass. Commands per increment.

2026-12-28, rerun after the maintainer's answer to Q-146-06 (C):
1. Specification completeness: pass. FR-146-14 … 17 for the page, UI-146-04 … 06 mock-ups, S-146-18 … 21; FR-146-07 … 10 now rest on Q-146-06 C.
2. Open questions review: pass. Q-146-07 … Q-146-09, raised by the page, logged and answered (A, B, B); the side effect of Q-146-08 B on the landing page source is stated in FR-146-16 and the plan risks.
3. Plan alignment: pass. New increment I5; the gate moves to I6.
4. Tasks coverage: pass. T-146-14 (red) and T-146-15 cover FR-146-14 … 17; failure branches (failed upload, failed save) in S-146-19; browser check and docs renumbered to T-146-16, T-146-17.
5. Working-agreement compliance: pass. No dependency, no backend change for the page (it uses API-146-01 … 03), Nuxt UI components only, strings in every locale.
6. Tooling readiness: pass.

## Exit Criteria
- Commands of I1 … I5 green; `make phpstan` clean; `php artisan typescript:transform` rerun after the resources.
- Nothing under `resources/js/v7/`.
- Browser check done or listed as left for the maintainer.
- Roadmap and knowledge map updated; ADR-146-01 Accepted; drift gate recorded.

## Intent Log
- 2026-12-27: spec-only phase for discussion #5198 (upload site images next to their settings; maintainer: "open to the idea", no preference on the storage). Read every reader of the eight keys, the Watermarker and its diagnostics check, `Ghostbuster::isInUse()` (Feature 141), album tracks and face crops as non-photo files on the uploads disk, `config/filesystems.php`, `UrlGenerator`, `docker-compose.yaml` (`public/dist` is not a volume), `SettingsController::setConfigs`, `ConfigGroup.vue`, `LandingBackgroundField.vue`, `WatermarkPreview.vue`. Six questions logged, none answered yet.
- 2026-12-27: contributor chose A for Q-146-01 … Q-146-06; questions struck through, spec status Ready, open-questions gate rerun (pass). ADR-146-01 stays Proposed in the spec PR and becomes Accepted with the implementation (I5).
- 2026-12-27: self-review before the spec PR, checked against the code: the upload route needs `content_type:multipart` (the `api` group enforces JSON); the landing and watermark previews would pass a marker on as a URL or photo ID, so FR-146-08 and FR-146-09 now say how each turns a marker into a URL; `SiteImages` is resolved once and handed to the config resources; the `images` disk does not throw, so return values are checked; marker pattern anchored with `\z`; mock-ups use the existing labels and the existing changed-field icon (no reset that deletes a file); Old settings style keeps the plain field; the diagnostics check still covers only the light watermark.
- 2026-12-27: CodeRabbit on #5207: header-size check on upload (`dimensions`), one marker → URL map for the landing preview fed by all `preview_url`s (a copied marker resolves, an unknown one shows no image), watermark refresh reloads `preview_url` (temporary S3 links), row lock around the reference check in `setConfigs`, browser check names the files to look for.
- 2026-12-27: CodeRabbit round 2 on #5207: the upload decodes the file with `ImageHandler::load()` (broken pixel data → 422); `setConfigs` rejects a changed key whose marker has no file (`exists()`, 422) and deletes replaced files after the commit in a second locked transaction that rechecks the references, so a save never keeps a marker whose file another save deletes and a failed commit deletes nothing.
- 2026-12-28: CodeRabbit round 3 on #5207 (approved): Ghostbuster checks and deletes a `site/` file under the same row lock; a failing cleanup transaction after the commit is logged and the save still succeeds, with cache invalidation before the cleanup; rollback note. Ghostbuster reporting "removed" when `delete()` returns `false` holds for every file today and stays out of scope.
- 2026-12-28: maintainer review on #5207 asked for option C of Q-146-06: keep the upload buttons and add a "Site images" page with upload and remove, linked as a tile next to the landing page and watermark tiles. The page raised three questions, logged and answered by the contributor: Q-146-07 A (one Save button), Q-146-08 B (an upload switches a photo or album background to URL), Q-146-09 B (watermark rows locked without SE). Checked against the code: `getAll` leaves level-1 configs out without SE or SE preview, `ConfigKeyRequireSupportRule` rejects level-1 writes without SE, `landing_background_*_mode` is level 0, tiles live in `useAdminTiles.ts` and routes in `paths.ts` and `v8/router/routes.ts`, labels come from `documentation`. Spec FR-146-13 … 17, UI-146-04 … 06, S-146-18 … 21, DO-146-07; plan I5 added, gate now I6; tasks T-146-14 and T-146-15 added, browser check and docs now T-146-16 and T-146-17.
- 2026-12-28: CodeRabbit on the page update of #5207: `LandingConfig.vue` sends both backgrounds and their modes, and `WatermarkPreview.vue` the light watermark ID, on every save, so an editor left open would resend a marker whose file the Site images page deleted and fail the whole save with 422. FR-146-08 and FR-146-09 now send those keys only when changed (as the dark watermark already is); tests in T-146-11.
- 2026-12-28: CodeRabbit follow-up on #5207: a background sent without its mode could land under a mode another editor changed since (a marker read as an album ID), so FR-146-08 sends a background and its mode both or neither.
- 2026-12-28: CodeRabbit follow-up on #5207: S-146-20 let the Site images page send a background without its mode in `static` mode; FR-146-16 and S-146-20 now send the mode with every changed background.
- 2026-12-28: CodeRabbit asked the same for All settings; FR-146-07 now states the limit instead: All settings edits each key on its own as today (a URL typed into a background in album mode behaves the same), and the Site images page is where an upload switches the mode.
- 2026-12-29: Q-146-10 logged and answered B by the contributor: in All settings too an upload on a background whose source is a photo or an album switches the source to URL, as on the Site images page (FR-146-07, S-146-14, T-146-11, T-146-12); typing in the field still leaves the mode as it is.
- 2026-12-29: CodeRabbit follow-up on #5207: All settings records `static` with every background upload, also when the mode field shows `static` already, so a mode another editor changed since the page loaded cannot turn the marker into an album ID (as FR-146-08 and FR-146-16 send the mode with every changed background).
- 2026-12-29: second CodeRabbit follow-up on #5207: a reload drops a pending mode equal to the saved one (FR-139-17), so after an upload on a `static` background, a General write and a mode changed elsewhere, Save would send the marker alone; Save in `Settings.vue` now sends `static` for the mode of each background it sends with a marker whose mode has no pending edit, as the Site images page pairs them on Save (FR-146-07, S-146-14, T-146-11, T-146-12).
- 2026-12-29: third CodeRabbit follow-up on #5207: inferring `static` on Save overrode a reverted mode and a typed marker, and sent a mode the field did not show; instead the settings store keeps the mode beside a pending marker pending through a reload (`applyConfigs` in `SettingsState.ts`), so the mode field shows what Save sends and a revert stays a revert (FR-146-07, S-146-14, T-146-11, T-146-12).
- 2026-12-29: fourth CodeRabbit follow-up on #5207, wording only: a marker the reload returns as stored no longer takes its mode with it; the mode stays pending as any edit while it differs from the stored one (S-146-14, T-146-11).

- 2026-12-28: implementation I1 … I4, each test-first; knowledge map entry, ADR-146-01 Accepted, roadmap row Testing, drift gate above. Browser check and the rollback note for the upgrade docs left for later.
- 2026-12-28: browser check of the editors (then T-146-14, now part of T-146-16) at 390 and 1280 px, light and dark: passed, see tasks.md.
- 2026-12-28: review fixes. Backend: `release()` catches and logs its own failure, `SiteImages::rejectMissingFiles()` holds the missing-file check, `setConfigs` always runs lock → check → update in one transaction, `SiteImages::isMarker()` replaces the inline `site:` checks, the 422 text names no config key and sits under `configs`, scenario IDs in four test comments corrected, empty `public/uploads/site/index.html` keeps the folder, SQLite note (`lockForUpdate()` is a no-op there) in FR-146-11, FR-146-12 and the risks. Frontend: `SiteImageField.vue` removed, All settings uses `StringField.vue` with a `leading` slot (20 px thumbnail on mid-grey, so white and black logos both show, or an image icon) and a `trailing` slot (upload button), the landing and watermark editors put the same button in their input's trailing slot, the button shows `loading` while the upload runs, and the hint toast shows only on 422 or 413. Re-check in a throwaway install at 390 and 1280 px, light and dark: site image inputs as wide as the plain string inputs (151 px at 390, 396 px at 1280, before 71 px at 390), thumbnail 20 × 20 px, upload button 28 px inside the input, text padding 36 px each side and 64 px on the right with the changed icon, no horizontal scroll.
- 2026-12-29: implementation rebased onto the page update of the spec (#5207 up to the All settings limit of FR-146-07). I5 test-first: the strings, the upload tooltip, `SiteImages.vue` with route and tile; the editors send site image keys only when changed (FR-146-08, FR-146-09). Own review found the page's changed icon was a clickable icon the keyboard never reaches; it is now `ResetField`. Spec, plan and tasks brought in line with the code: `StringField.vue` slots instead of `SiteImageField.vue`, the lock on every save, the SQLite note, test file names, the I5 interpretations above.
- 2026-12-29: browser check of the Site images page (T-146-16) in a throwaway install at 390 and 1280 px, light and dark, without SE and with SE: passed, see tasks.md. A direct load of `/admin/site-images` returned 404 because the web route was missing; fixed test-first (`PagesTest`).
- 2026-12-29: implementation rebased onto Q-146-10 B and its CodeRabbit follow-ups (#5207 up to 663a8f59). Test-first: an upload in All settings on a background fills its `_mode` with `static`, also when it is `static` already (`ConfigGroup.vue`); `SliderField.vue` follows a pending edit of its key made by another field; `SettingsState.applyConfigs()` keeps that `_mode` pending through a reload while the marker is (`ConfigGroup.test.ts`, `Settings.test.ts`). Covered by unit tests; the browser check above ran before this and did not cover it.
- 2026-12-29: implementation rebased onto master after #5207 was merged. Browser check of the All settings source switch (Q-146-10 B, part of T-146-16) in a throwaway install at 390 and 1280 px, light and dark: passed, see tasks.md.
- 2026-12-31: maintainer review asked for a config type instead of a key list (T-146-18): `ConfigType::SITE_IMAGE` with a migration replaces `App\Enum\SiteImageKey` and `is_site_image`; `SiteImageField.vue` replaces the `StringField.vue` slots; `LandingPageResource` keeps `SiteImages` as a private property.

## Follow-ups / Backlog
- The loading indicator (`LOADING_INDICATOR_URL`) as a site image setting, in a follow-up PR (Q-146-11 B).
- `gallery_header` as a ninth key (Q-146-05 B).
- SVG logos, sanitised (Q-146-03 B), if asked for.
- Store the disk with the file (Q-146-02 B) if switching to S3 after uploading turns out to matter.
