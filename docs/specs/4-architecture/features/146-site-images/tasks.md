# Feature 146 Tasks – Site Images

_Status: In progress – Q-146-01 … Q-146-10 answered (Q-146-06 C, Q-146-08 B, Q-146-09 B, Q-146-10 B, the others A)_  
_Last updated: 2026-12-31_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Service, config type, Ghostbuster

- [x] T-146-01 – Service and Ghostbuster tests, red (FR-146-02, FR-146-03, FR-146-04, FR-146-12, S-146-06, S-146-07, S-146-12).  
  _Intent:_ `tests/Unit/Services/SiteImagesTest.php` with `Storage::fake()`: a photo ID and a URL pass `url()` unchanged; a valid marker gives the disk URL; `site:../x.png`, `site:a/b.png`, a 24-character name with `.svg` and a valid marker followed by `"\n"` give `''` from `url()` and `null` from `file()`; `store()` writes `site/<name>` with the extension and MIME type of the detected type; a `put()` that returns `false` throws `FileOperationException`. `UpdateSettingsTest`: `site_logo` = `site:../x.png` → 422. `GhostbusterTest`: a file under `site/` held by `site_logo` survives `--dryrun=0`, an unheld one is removed.  
  _Verification commands:_ `php artisan test --filter=SiteImagesTest`, `php artisan test --filter=GhostbusterTest` (fail); `php artisan test --filter=UpdateSettingsTest` (fails on the new case).

- [x] T-146-02 – Config type and service (FR-146-02, FR-146-03, FR-146-04, DO-146-01 … DO-146-03).  
  _Intent:_ `ConfigType::SITE_IMAGE` on the eight keys (DO-146-01, T-146-18); `app/Services/SiteImages.php` with `UrlGenerator` constructor-promoted `protected readonly`; disk `s3` when `Features::active('use-s3')`, else `StorageDiskType::LOCAL`; name as album tracks (`strtr(base64_encode(random_bytes(18)), '+/', '-_')`) plus `png`, `jpg` or `webp` from `$file->getMimeType()`; `put()` with `ContentType` set to that type, and its return value checked (the `images` disk does not throw); one pattern constant (`\A … \z`) used by `url()`, `file()`, `release()` and a branch in `Configs::sanity()` that rejects a non-matching `site:` value of a `site_image` config.  
  _Verification commands:_ `php artisan test --filter=SiteImagesTest`, `--filter=UpdateSettingsTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

- [x] T-146-03 – Ghostbuster branch (FR-146-12, NFR-146-03).  
  _Intent:_ in `Ghostbuster::isInUse()`, before the watermarked-copy lookup: `str_starts_with($filename, 'site/')` → `Configs::query()->where('type_range', '=', ConfigType::SITE_IMAGE->value)->where('value', '=', 'site:' . substr($filename, 5))->exists()`. With deletion on, a `site/` file is checked and deleted inside one `DB::transaction` that locks the site image key rows (FR-146-11).  
  _Verification commands:_ `php artisan test --filter=GhostbusterTest`, `make phpstan`.

### I2 – Upload endpoint and config resource

- [x] T-146-04 – Upload and settings list tests, red (FR-146-01, FR-146-10, NFR-146-01, S-146-01 … S-146-05, S-146-13).  
  _Intent:_ `tests/Feature_v2/Settings/UploadSiteImageTest.php`: admin PNG → 201 with `value` and `url`, file on the faked disk, no config changed; SVG, text named `.png`, a PNG signature without a readable size, a PNG with a valid header and broken pixel data (nothing stored), over 10 MB → 422; user → 403; guest → 401. `GetAllSettingsTest`: `type` and `preview_url` per key.  
  _Verification commands:_ `php artisan test --filter=UploadSiteImageTest`, `php artisan test --filter=GetAllSettingsTest` (fail).

- [x] T-146-05 – Request, controller, resource, route (FR-146-01, DO-146-04, API-146-01).  
  _Intent:_ `UploadSiteImageRequest` (authorize as `GetAllConfigsRequest`; rules `RequestAttribute::FILE_ATTRIBUTE` → `required`, `file`, `mimetypes:image/png,image/jpeg,image/webp`, `dimensions:min_width=1,min_height=1`, `max:10240`; the file taken in `processValidatedValues()`); `SiteImageController::upload` calls `SiteImages::store()`, which loads the file with `ImageHandler::load()` first and turns its `MediaFileOperationException` into `MediaFileUnsupportedException` (422) and returns `SiteImageResource`; `Route::post('/Settings::uploadSiteImage', …)->withoutMiddleware(['content_type:json'])->middleware(['content_type:multipart'])` next to `Settings::setCSS`, as `Album::tracks`. No `abort()`: a write failure throws `FileOperationException`.  
  _Verification commands:_ `php artisan test --filter=UploadSiteImageTest`, `make phpstan`.

- [x] T-146-06 – Config resource fields (FR-146-10, DO-146-05).  
  _Intent:_ `ConfigResource::$preview_url` (the `type` tells site image keys); `getAll` and `setConfigs` get `SiteImages` injected and pass it to `new ConfigCategoryResource($cat, $site_images)`, which passes it to each `new ConfigResource($config, $site_images)` (no `collect()` there, no service resolved inside a resource); `php artisan typescript:transform`.  
  _Verification commands:_ `php artisan test --filter=GetAllSettingsTest`, `make phpstan`, `vp run typecheck`.

### I3 – Readers, watermark, release

- [x] T-146-07 – Reader, watermark and release tests, red (FR-146-05, FR-146-06, FR-146-11, S-146-08 … S-146-11).  
  _Intent:_ markers in `site_logo` (init response), `landing_logo`, `landing_header_logo`, a static background (`LandingPageContentTest`) and `sm_card_image_url` plus the background fallback (`MetaTest`) give the file URL. `WatermarkerTest` and `WatermarkLightDarkTest`: a marker watermark is applied, light and dark pick between two files, a missing file skips. `WatermarkerDiagnosticTest`: marker with and without file. `UpdateSettingsTest`: replace, clear, shared marker, failing delete, failing cleanup transaction (200 with the new values, old file left), a marker whose file does not exist (422, nothing changed).  
  _Verification commands:_ `php artisan test --filter=` each class named (fail).

- [x] T-146-08 – Readers (FR-146-05).  
  _Intent:_ `InitConfig`, `LandingPageResource` (`landing_logo`, `landing_header_logo`, `resolveStatic()`) and `Meta` (card and fallback, before the photo lookup) call `SiteImages::url()`; each resolves the service once.  
  _Verification commands:_ `php artisan test --filter=LandingPageContentTest`, `--filter=MetaTest`, `make phpstan`.

- [x] T-146-09 – Watermarker and diagnostics (FR-146-06).  
  _Intent:_ `Watermarker` keeps one `FlysystemFile` per tone instead of `$size_variant_watermark` and `$size_variant_watermark_dark`, from `SiteImages::file()` for a marker or the original's `getFile()` otherwise, cached by value; `exists()` false → `Log::error` and no watermark. `WatermarkerEnabledCheck::validatePhotoId()` checks the file for a marker in `watermark_photo_id` (the dark key stays unchecked, as today).  
  _Verification commands:_ `php artisan test --filter=WatermarkerTest`, `--filter=WatermarkLightDarkTest`, `--filter=WatermarkerDiagnosticTest`, `make phpstan`.

- [x] T-146-10 – Release on save (FR-146-11).  
  _Intent:_ `SiteImages::release(array $old_values)`: for each valid old marker no site image key holds any more, delete `site/<name>`; a failure (`delete()` returns `false` or throws) logs a warning. In `setConfigs`, on every save: a first `DB::transaction` that locks the site image key rows (`lockForUpdate()`), reads their old values, rejects a changed key whose new valid marker has no file (`SiteImages::file($value)->exists()` false → `ValidationException`) and runs the update; after its commit a second one that locks the same rows, rechecks which old markers no key holds and calls `release()` for those, after `invalidateCache()` and the flush events; an exception from it is caught and logged, the response stays the committed update (service injected into the action, as `DockerVersionInfo`).  
  _Verification commands:_ `php artisan test --filter=UpdateSettingsTest`, `--filter=SiteImagesTest`, `make phpstan`.

### I4 – Editors and strings

- [x] T-146-11 – Editor tests, red (FR-146-07, FR-146-08, FR-146-09, NFR-146-05, S-146-14 … S-146-16).  
  _Intent:_ `SiteImageUpload.test.ts` and the site image cases of `ConfigGroup.test.ts` (upload emits `filled` with the marker, thumbnail from `preview_url`, loading while the upload runs, a 422 or 413 shows a toast and keeps the value, labels present; an upload on a background also fills its mode with `static`, also when the mode is `static` already, and the mode field shows it; typing fills only the background); `Settings.test.ts` (after an upload on a background whose saved mode is `static`, a General write whose reload brings another editor's mode keeps the pending `static`, which the mode field shows as changed and Save sends with the marker; a reverted mode and a typed marker bring none; a marker the reload returns as stored is no longer pending, and its mode stays pending while it differs from the stored one: the upload's `static` and a mode picked after the upload); `LandingBackgroundField.test.ts` (button only in `static` mode; upload sets `value` and `resolvedUrl` and the watcher keeps the URL; a saved marker and a marker copied from another key show their `preview_url`; an unknown marker gives `''`; a URL passes as today); `LandingConfig.test.ts` (a background and its mode are sent both or neither: neither when both are unchanged, both when only one changed); `WatermarkPreview.siteImage.test.ts` (upload sets input and preview; saved marker shows `preview_url`; refresh and Enter on a marker call no `getPhoto()`; refresh on a saved marker reloads `getAll`; unknown marker shows the load error; save without `watermark_photo_id` when unchanged, with it when changed). `SiteImageService` mocked.  
  _Verification commands:_ `vp test` (those files, fail).

- [x] T-146-12 – Service and editors (FR-146-07, FR-146-08, FR-146-09, DO-146-06).  
  _Intent:_ `site-image-service.ts` (FormData, `transformRequest` as `track-service.ts`); `SiteImageUpload.vue` (`UFileUpload` whose default slot renders an icon `UButton` that calls the slot's `open()`, `accept="image/png,image/jpeg,image/webp"`, `loading` while it runs, toast on 422 or 413) in `SiteImageField.vue` (text input, 20 px thumbnail on mid-grey, reset); `ConfigGroup.vue` branch `config.type === 'site_image'` before the generic string branch (after the Old settings style branch, which stays first), and an upload on a background also fills its mode with `static`, which the mode field (`SliderField.vue`) shows, and `applyConfigs` in `SettingsState.ts` keeps the mode beside a pending marker pending through a reload (FR-146-07); the same button in the trailing slot of the URL input of `LandingBackgroundField.vue` (static mode, plus the marker → URL map in its value watcher, FR-146-08) and of both inputs of `WatermarkPreview.vue` (plus the marker-to-URL map used by `loadOriginal()`, FR-146-09); `save()` in `LandingConfig.vue` and `WatermarkPreview.vue` sends those keys only when changed, a background always with its mode (FR-146-08, FR-146-09).  
  _Verification commands:_ `vp test` (those files), `vp check --fix`, `vp run typecheck`.

- [x] T-146-13 – Strings (FR-146-13, S-146-17).  
  _Intent:_ `settings.site_image.upload`, `.preview`, `.upload_failed`, `.title`, `.remove`, `.none`, `.to_static`, `.requires_se` in all 26 `lang/*/settings.php` with the English text (scripted copy). No rewording of other locales.  
  _Verification commands:_ `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.

### I5 – Site images page

- [x] T-146-14 – Page and tile tests, red (FR-146-14, FR-146-15, FR-146-16, FR-146-17, NFR-146-05, S-146-18 … S-146-21).  
  _Intent:_ `resources/js/tests/v8/views/admin/SiteImages.test.ts` with `SettingsService` and `SiteImageService` mocked: eight rows in the fixed order, thumbnail from `preview_url` or a URL value, placeholder for a photo ID, "No image" when empty; an upload marks the row changed and enables Save; Remove sets `''`; Save sends one `setConfigs` call with only the changed keys and shows the response's values; a failed upload shows the toast and leaves the row; a failed save shows the toast and keeps the changes; a background in `random_from_album` mode shows source and hint and no remove, and Save after an upload sends the marker and the mode `static`; in `static` mode a changed background is sent with its mode too; without SE the watermark rows are disabled, never sent, and labelled from `watermark.preview` when `getAll` leaves them out; button labels present. `resources/js/tests/v8/composables/useAdminTiles.test.ts`: tile `site-images` visible with `settings.can_edit` only.  
  _Verification commands:_ `vp test` (those files, fail).

- [x] T-146-15 – Page, route and tile (FR-146-14, FR-146-15, FR-146-16, FR-146-17, DO-146-07).  
  _Intent:_ `paths.ts` entry `site-images` → `/admin/site-images`, mapped to `SiteImages.vue` in `v8/router/routes.ts`; tile after `landing-config` in `useAdminTiles.ts`; `SiteImages.vue` with Nuxt UI components only (icon buttons in `UTooltip` with `aria-label`, the upload as in the editors of T-146-12), rows and changes as local state, the changed icon as `ResetField` (a button, so the keyboard reaches it), one `setConfigs` call on Save, `is_se_enabled` from `LycheeState`.  
  _Verification commands:_ `vp test` (those files), `vp check --fix`, `vp run typecheck`.

### I6 – Gate and docs

- [x] T-146-16 – Browser check (NFR-146-05, NFR-146-06).  
  _Intent:_ local install: upload a site logo, a landscape background and both watermarks, save, reload; watermark a new upload; replace the logo, save, and check the old logo file is gone from `uploads/site/` while the new logo, the background and both watermarks remain; on the Site images page upload and remove, save, reload, and replace a background whose source is an album (landing page shows the upload); the page without SE; run `lychee:ghostbuster` dry and see no site image listed; 390 px width; keyboard reaches every upload and remove button.  
  _Verification commands:_ manual or Playwright script; result noted in the plan.  
  _Result (editors only, 2026-12-28, before I5):_ at 390/1280 px, light and dark, passed: upload 201 multipart, broken PNG and renamed text 422 with nothing stored, replace deletes the old file, clear keeps a file still used by another key, landing editor and page use the image, watermark light/dark picked on import, Ghostbuster dry run lists only unsaved uploads; not tested: save with a real SE licence, S3. The Site images page is checked in the next result.  
  _Result:_ Site images page, 2026-12-29, throwaway install at 390/1280 px, light and dark, without SE and with SE (Verify patch): passed: tile after the landing page and watermark tiles, opened by click and by keyboard; eight rows in FR-146-14 order; upload, revert by click and Enter, save, reload, gallery header logo; remove deletes the file, a marker another key still uses stays; a background in album mode switches to URL on upload, both keys saved, landing page shows it; failed upload toast, row unchanged; watermark rows locked without SE and never sent; with SE both watermarks save and a new import is watermarked; landing editor and watermark page left open save without background or watermark keys and without 422 after the page replaced the file; upload and remove disabled while saving; Ghostbuster dry run lists only unsaved uploads; keyboard reaches every button with visible focus. Found and fixed: a direct load of `/admin/site-images` returned 404 (web route missing, `PagesTest`). axe: only the app-wide contrast of the primary button and of `text-primary` labels (2.7 : 1 in light). Not tested: real SE licence, S3.
  _Result:_ All settings source switch (Q-146-10 B), 2026-12-29, throwaway install at 390/1280 px, light and dark: passed: an upload on a background saved as `random_from_album` or `photo_id` switches its mode to URL, marked changed, and Save sends both keys, which a reload shows stored and the landing page uses; with the mode saved as `static` the mode stays unmarked and Save still sends it; a reverted mode is not sent; typing a URL changes only the background; after an upload, another session's mode change and a General write, the mode still shows URL, marked changed, and Save stores `static`; Old settings style keeps the plain field without upload; Tab reaches the upload button with visible focus. Not tested: the file dialog by keyboard (faked by Playwright).

- [x] T-146-17 – Docs and drift gate.  
  _Intent:_ knowledge map entry "Site images (Feature 146)", ADR-146-01 to Accepted, roadmap row, drift gate table in the plan; rollback note for the upgrade docs (copy `site/` from the active uploads disk, local or S3, then clear the site image settings, then roll back).  
  _Verification commands:_ full gate of AGENTS.md: `vendor/bin/php-cs-fixer fix`, `vp check --fix`, `vp run typecheck`, `php artisan test --filter=` each class above, `make phpstan`.
  _Status (2026-12-29):_ knowledge map, ADR, roadmap, drift gate and the full gate done (plan, drift gate report); the rollback note for the upgrade docs is written for the docs site and goes out with the implementation PR.  
  _Status (2026-12-31):_ the rollback note is LycheeOrg/LycheeOrg.github.io#392 (update page, "Going back to an older version").

### Review

- [x] T-146-18 – Maintainer review 2026-12-31: site_image config type (FR-146-03, FR-146-07, FR-146-10, FR-146-12, DO-146-01, DO-146-05).  
  _Intent:_ `ConfigType::SITE_IMAGE = 'site_image'`; migration `2026_12_31_000001_site_image_config_type.php` sets it on the eight keys (`down()`: `string`); `App\Enum\SiteImageKey` deleted, `Configs::sanity()` (markers checked for `site_image` only, no longer for `string`), `SiteImages::lock()` and the `Ghostbuster` in-use check select by `type_range`; `ConfigResource` drops `is_site_image`; new `SiteImageField.vue` chosen by `config.type` in `ConfigGroup.vue`, `StringField.vue` back to its master state; the v7 `ConfigGroup.vue` shows a `site_image` config as its text field (N1); `LandingPageResource` keeps `SiteImages` as a private readonly property.

## Notes / TODOs
- Q-146-01 … Q-146-05 answered with A (2026-12-27); Q-146-06 C (maintainer), Q-146-07 A, Q-146-08 B, Q-146-09 B (2026-12-28); Q-146-10 B (2026-12-29); Q-146-11 B (2026-12-31, follow-up PR); no task waits on a question.
