# Feature Plan 146 – Site Images

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Ready – Q-146-01 … Q-146-10 answered (Q-146-06 C, Q-146-08 B, Q-146-09 B, Q-146-10 B, the others A); implementation not started  
_Last updated:_ 2026-12-29

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An admin uploads the watermarks, logos, landing backgrounds and social media card next to their settings or on one Site images page; the files live in `site/` on the uploads disk, survive Ghostbuster and are removed when replaced (G1 … G4). Success: S-146-01 … S-146-21 covered by the tests named in the spec; `vp check --fix`, `vp run typecheck`, `vp test` green; `php artisan test --filter=` the PHP classes below green; `make phpstan` clean; browser check done.

## Scope Alignment
- **In scope:** FR-146-01 … FR-146-17, NFR-146-01 … NFR-146-06.
- **Out of scope:** N1 … N5 (v7, SVG/GIF/AVIF and image editing, a media library, other image settings, moving existing settings).

## Dependencies & Interfaces
- Backend: `app/Enum/` (new `SiteImageKey`), `app/Services/` (new `SiteImages`), `app/Http/Requests/Settings/` (new `UploadSiteImageRequest`), `app/Http/Controllers/Admin/` (new `SiteImageController`), `app/Http/Resources/Models/` (new `SiteImageResource`, `ConfigResource`), `routes/api_v2.php`, `app/Http/Controllers/Admin/SettingsController.php` (`setConfigs`), `app/Http/Resources/GalleryConfigs/InitConfig.php`, `app/Http/Resources/GalleryConfigs/LandingPageResource.php`, `app/View/Components/Meta.php`, `app/Image/Watermarker.php`, `app/Actions/Diagnostics/Pipes/Checks/WatermarkerEnabledCheck.php`, `app/Console/Commands/Ghostbuster.php`.
- Frontend: `resources/js/v8/services/` (new `site-image-service.ts`), `resources/js/v8/components/forms/settings/` (new `SiteImageField.vue`), `resources/js/v8/components/settings/ConfigGroup.vue`, `resources/js/v8/components/landing/LandingBackgroundField.vue`, `resources/js/v8/views/admin/WatermarkPreview.vue`, `resources/js/v8/views/admin/` (new `SiteImages.vue`), `resources/js/router/paths.ts`, `resources/js/v8/router/routes.ts`, `resources/js/v8/composables/useAdminTiles.ts`, `resources/js/lychee.d.ts` (regenerated).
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
  - Two saves that touch site image keys at once could delete a file the other one just referenced → `setConfigs` locks the site image key rows for the read, the file check and the update, and again after the commit for the reference recheck and the delete; a save that writes a marker either commits first (the recheck keeps the file) or waits and gets a 422 (FR-146-11). The test suite runs SQLite in one process, so the interleaving is checked in review; the 422 for a missing file is tested.
  - Rolling back to a release without this feature while site images are saved → the older Watermarker reads a marker as an unknown photo ID and skips, and an older Ghostbuster with deletion on removes `site/` files as orphans → the upgrade notes say to first copy `site/` from the active uploads disk (local `uploads/site/` or the S3 bucket), then clear the site image settings (clearing deletes the files, FR-146-11), then roll back (T-146-17).
  - The Site images page and the in-place editors edit the same settings → each loads `getAll` when opened and sends its site image keys (and the background modes) only when changed, so the last save wins per key and an editor left open never resends a marker whose file a later save deleted (422, FR-146-11). Today `LandingConfig.vue` sends both backgrounds and `WatermarkPreview.vue` the light watermark on every save; FR-146-08 and FR-146-09 change that, a background always together with its mode (T-146-11, T-146-12).
  - An upload on a background whose source is a photo or an album changes the landing page source → on the Site images page the row says so before the upload, in All settings the mode field shows URL after the upload, marked changed when the saved mode is another, and Save writes both keys, the `static` kept pending through a reload (FR-146-07, FR-146-16, Q-146-08 B, Q-146-10 B).
  - Without SE the watermark rows cannot be saved → locked in the UI (FR-146-17); `ConfigKeyRequireSupportRule` rejects level-1 writes on the server as today.
  - The `images` disk does not throw on a failed write or delete → `store()` and `release()` check the return value as well as catching (FR-146-01, FR-146-11).
  - A file with a valid header and broken pixel data → `store()` decodes it with `ImageHandler::load()` before writing; one decode per admin upload (FR-146-01).
  - `secure_image_link_enabled` with a web server that blocks `uploads/` → site images are public assets and use the plain URL (FR-146-04); noted in the PR.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against code and tests, record a Requirement → Code → Tests table here, rerun the commands of every increment, and note the browser check.

_Drift gate record: pending (implementation not started)._

## Increment Map

1. **I1 – Service, enum, Ghostbuster** (FR-146-02, FR-146-03, FR-146-04, FR-146-12, NFR-146-02, NFR-146-03)
   - _Preconditions:_ Q-146-01, Q-146-02 answered.
   - _Steps:_ red: `SiteImagesTest` (S-146-06, S-146-07), the write check in `UpdateSettingsTest`, Ghostbuster cases (S-146-12). Then `App\Enum\SiteImageKey`, `App\Services\SiteImages` (`store`, `url`, `file`), the `Configs::sanity()` branch, the `site/` branch in `Ghostbuster::isInUse()`.
   - _Commands:_ `php artisan test --filter=SiteImagesTest`, `--filter=UpdateSettingsTest`, `--filter=GhostbusterTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ markers resolve, bad markers never touch the disk, Ghostbuster keeps saved files.
2. **I2 – Upload endpoint and config resource** (FR-146-01, FR-146-10, NFR-146-01)
   - _Preconditions:_ I1; Q-146-03 answered.
   - _Steps:_ red: `UploadSiteImageTest` (S-146-01 … 05), `GetAllSettingsTest` cases (S-146-13). Then `UploadSiteImageRequest`, `SiteImageController::upload`, `SiteImageResource`, the multipart route, `ConfigResource` fields with `SiteImages` handed down from `getAll` and `setConfigs`; `php artisan typescript:transform`.
   - _Commands:_ `php artisan test --filter=UploadSiteImageTest`, `--filter=GetAllSettingsTest`, `make phpstan`.
   - _Exit:_ admins upload, everyone else is refused, the settings list knows the keys.
3. **I3 – Readers, watermark, release** (FR-146-05, FR-146-06, FR-146-11)
   - _Preconditions:_ I1; Q-146-04, Q-146-05 answered.
   - _Steps:_ red: reader cases in `LandingPageContentTest`, `MetaTest` and the init test (S-146-08); `WatermarkerTest`, `WatermarkLightDarkTest`, `WatermarkerDiagnosticTest` cases (S-146-09, S-146-10); `UpdateSettingsTest` release cases (S-146-11). Then the readers, the Watermarker members, the diagnostics check, `SiteImages::release()` and its call in `setConfigs`.
   - _Commands:_ `php artisan test --filter=` each class above, `make phpstan`.
   - _Exit:_ every key shows the uploaded file; replaced files are gone.
4. **I4 – Editors and strings** (FR-146-07, FR-146-08, FR-146-09, FR-146-13, NFR-146-04, NFR-146-05)
   - _Preconditions:_ I2; Q-146-06, Q-146-10 answered.
   - _Steps:_ red: `SiteImageField.test.ts` and the `ConfigGroup.test.ts` cases (S-146-14), `LandingBackgroundField.test.ts` (S-146-15), `WatermarkPreview.siteImage.test.ts` (S-146-16); `LangTest` (S-146-17). Then `site-image-service.ts`, `SiteImageField.vue`, the `ConfigGroup.vue` branch before the generic string branch with the mode switch on a background upload, the button in `LandingBackgroundField.vue` and `WatermarkPreview.vue`, the strings in 26 locales.
   - _Commands:_ `vp test` (those files), `php artisan test --filter=LangTest`, `vp check --fix`, `vp run typecheck`.
   - _Exit:_ every editor uploads and previews.
5. **I5 – Site images page** (FR-146-14, FR-146-15, FR-146-16, FR-146-17, NFR-146-05)
   - _Preconditions:_ I2 (resource fields, upload endpoint), I4 (`site-image-service.ts`, strings); Q-146-06 … Q-146-09 answered.
   - _Steps:_ red: `SiteImages.test.ts` (S-146-18 … S-146-21), the tile case in `useAdminTiles.test.ts`. Then the route in `paths.ts` and `routes.ts`, the tile, `SiteImages.vue`.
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

## Follow-ups / Backlog
- `gallery_header` as a ninth key (Q-146-05 B).
- SVG logos, sanitised (Q-146-03 B), if asked for.
- Store the disk with the file (Q-146-02 B) if switching to S3 after uploading turns out to matter.
