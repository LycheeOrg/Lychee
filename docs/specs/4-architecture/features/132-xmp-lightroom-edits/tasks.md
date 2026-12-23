# Feature 132 Tasks – XMP Import and Lightroom Edits

_Status: Done (#5114 merged 2026-12-13, #5117 merged 2026-12-14)_
_Last updated: 2026-12-18_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Schema, enum, settings

- [x] T-132-01 – `LightroomAccess` enum with `allows()` ladder, unit test first (F-132-07, F-132-08).
  _Intent:_ `App\Enum\LightroomAccess` (guest, authenticated, owner, admin, none); a pure helper deciding a level for (logged in, is owner, is admin), `none` refusing admins.
  _Verification commands:_ `php artisan test --filter=LightroomAccessTest`, `make phpstan`.

- [x] T-132-02 – Table `photo_lightroom_edits`, model, relation (F-132-02, F-132-16).
  _Intent:_ migration (`photo_id` char(24) primary, FK cascade, `settings` JSON nullable, timestamps); `App\Models\PhotoLightroomEdit` (array cast); `Photo::lightroom_edit()` HasOne. No migration test (owner rule); run on the dev DB.
  _Verification commands:_ `php artisan migrate` (dev DB), `make phpstan`.

- [x] T-132-03 – Six settings in the `Image Processing` category (F-132-06).
  _Intent:_ `BaseConfigMigration` (category `Image Processing`, orders 47–52; first planned as a category of its own, dropped on owner request) with `lightroom_enabled`, `lightroom_visibility`, `lightroom_preset_export` (level 1, `required_keys`), `xmp_import_rating`, `xmp_import_colour_label`, `xmp_backfill_rating` (level 0); category row; `ConfigIntegrity::SE_FIELDS`; `lang/*/all_settings.php` documentation and details (English copied to every locale).
  _Verification commands:_ `php artisan migrate` (dev DB), `php artisan test --filter=ConfigIntegrityTest`, `--filter=ConfigTranslationKeysTest`, `--filter=LangTest`.

- [x] T-132-04 – Governance check of I1.
  _Intent:_ php-cs-fixer, phpstan, the three governance tests; record the dev DB migration in the notes.
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`.

### I2 – Purple and label names (backend)

- [x] T-132-05 – Failing tests for purple and `fromXmpLabel()` (F-132-04, F-132-17, S-132-09, S-132-23).
  _Intent:_ `ColourLabelTest` (English, localised, case, trim, unknown, empty); `Photo::colourLabel` accepts `purple`; `label:purple` search token.
  _Verification commands:_ `php artisan test --filter=ColourLabelTest` (red), the Feature 129 colour label and search classes (red on purple).

- [x] T-132-06 – `ColourLabel::PURPLE`, `ColourLabel::fromXmpLabel()` (F-132-04, F-132-17).
  _Intent:_ enum case and Appendix A table; `php artisan typescript:transform`.
  _Verification commands:_ tests of T-132-05 green, `make phpstan`.

### I3 – Purple in v8

- [x] T-132-07 – Failing Vitest for purple in `culling.ts` (F-132-17, S-132-23).
  _Intent:_ `COLOUR_LABELS` lists purple last; each record has a purple class.
  _Verification commands:_ `vp test` (red).

- [x] T-132-08 – Purple in `culling.ts`, filter labels, translations (F-132-17).
  _Intent:_ the four records and the list; `PhotoThumbPanelControl.vue` label map; `gallery.php` `colour_purple` and `label_purple` in every locale.
  _Verification commands:_ `vp test`, `vp check --fix <changed files>`, `vp run typecheck`, `php artisan test --filter=LangTest`.

- [x] T-132-09 – Walk every Feature 129 surface for purple (F-132-17).
  _Intent:_ dock colour buttons, context menu, filters, thumbnail shadow, photo frame, keybindings help unchanged (no key); note results.
  _Verification commands:_ `vp run typecheck`.

### I4 – Extractor reads XMP and sidecars

- [x] T-132-10 – Fixtures FX-132-01 … 03 and failing `ExtractorXmpTest` (F-132-01, S-132-03).
  _Intent:_ build `xmp-label.jpg`, `xmp-rejected.jpg`, `xmp-sidecar/` from `fin de journée.jpg` with exiftool, checking personal data; tests for rating, label, raw settings, sidecar winning over embedded.
  _Verification commands:_ `php artisan test --filter=ExtractorXmpTest` (red).

- [x] T-132-11 – `Extractor`: `xmpSidecar: true`, three XMP fields (F-132-01).
  _Intent:_ every `Reader::factory()` call in `Extractor` (main, native fallback) passes `xmpSidecar: true`; fields from `$exif->xmp`.
  _Verification commands:_ `--filter=ExtractorXmpTest`, `--filter=PanoramaDetectorTest`, `make phpstan`.

### I5 – Store the edit at import

- [x] T-132-12 – Failing `ImportLightroomEditTest` (F-132-02, F-132-15, F-132-16, S-132-01, S-132-02, S-132-10, S-132-11, S-132-21, S-132-22).
  _Intent:_ row with settings, row with `NULL`, free edition and `lightroom_enabled` off still store, resync replaces, failing writer keeps the photo, cascade on delete.
  _Verification commands:_ `php artisan test --filter=ImportLightroomEditTest` (red).

- [x] T-132-13 – Pipe `Shared\StoreLightroomEdit` (F-132-02, F-132-05).
  _Intent:_ standalone after `SaveStatistics`, live partner after `SetParent`, duplicate resync after `SaveStatistics`; 1 MiB cap; catch and log (TE-132-01).
  _Verification commands:_ `--filter=ImportLightroomEditTest`, `make phpstan`.

### I6 – Apply rating, reject and label at import

- [x] T-132-14 – Extract the rating write from `Rating::do` (F-132-03).
  _Intent:_ a helper that writes `photo_ratings`, statistics, `rating_avg`, bucket job and `PhotoRatingChanged`, used by `Rating::do` (which keeps the embed job and its exception wrapping).
  _Verification commands:_ `php artisan test --filter=PhotoRatingSyncTest`, the rating test classes, `make phpstan`.

- [x] T-132-15 – Failing `ImportXmpMappingTest` (F-132-03, F-132-04, S-132-04 … S-132-09, S-132-11).
  _Intent:_ owner rating, no embed job, 0 ignored, -1 reject in a regular album and nothing in Unsorted, settings off, `rating_enabled` off, label mapping incl. purple and localised, Unsorted label ignored, existing values kept, failure keeps the photo.
  _Verification commands:_ `php artisan test --filter=ImportXmpMappingTest` (red).

- [x] T-132-16 – `ApplyXmpMapping` and its pipe (F-132-03, F-132-04, F-132-05).
  _Intent:_ small steps (rating, reject, label) each a straight-line helper; events `PhotoCullingChanged`, `RecomputeAlbumStatsJob` for a reject.
  _Verification commands:_ `--filter=ImportXmpMappingTest`, `make phpstan`.

- [x] T-132-17 – Resync, sidecar server import, existing upload suites (S-132-03, S-132-10).
  _Intent:_ duplicate resync fills only; server import with FX-132-03; rerun upload suites using rated samples and adjust rating assertions (note each change).
  _Verification commands:_ `php artisan test --filter='ImportXmpMappingTest|ImportFromServerTest|SyncTest|PhotoAddTest|PhotosAddHandlerImagickTest|PhotosAddHandlerGDTest|RawUploadImagickTest|WatermarkerTest'`.

### I7 – Abilities and album rights

- [x] T-132-18 – Failing `LightroomRightsTest` (F-132-07, F-132-08, F-132-09, S-132-18).
  _Intent:_ each level × guest / logged-in / album owner / admin; export `none`; visibility failing blocks export; smart album at `owner`; not SE; `lightroom_enabled` off; album head rights fields.
  _Verification commands:_ `php artisan test --filter=LightroomRightsTest` (red).

- [x] T-132-19 – `AlbumPolicy::CAN_SEE_LIGHTROOM`, `CAN_EXPORT_LIGHTROOM_PRESET` (F-132-07, F-132-08).
  _Intent:_ SE, switch, `CAN_ACCESS`, `LightroomAccess::allows()`; `before()` must not bypass the `none` rule.
  _Verification commands:_ `--filter=LightroomRightsTest`, `make phpstan`.

- [x] T-132-20 – Rights resource and v8 adapters (F-132-09).
  _Intent:_ `can_see_lightroom`, `can_export_lightroom_preset`; `adaptAlbumChildTile.ts`, `adaptCategoryTile.ts`; `typescript:transform`.
  _Verification commands:_ `--filter=LightroomRightsTest`, `vp run typecheck`.

### I8 – Lightroom endpoint

- [x] T-132-21 – Failing `LightroomEditTest` (F-132-10, S-132-12 … S-132-15).
  _Intent:_ levels, smart album / Unsorted owner rule, photo not in album 403, not SE 402, disabled 403, unknown 404, no edit `null`, never-checked `null`, `can_export_preset`.
  _Verification commands:_ `php artisan test --filter=LightroomEditTest` (red).

- [x] T-132-22 – `LightroomEditResource` and value-object resources (F-132-10, NFR-132-03).
  _Intent:_ Spatie Data mirror of `PHPExif\LightroomEdit`; round-trip unit test.
  _Verification commands:_ `--filter=LightroomEditResourceTest`, `make phpstan`.

- [x] T-132-23 – Request, controller, route (F-132-10).
  _Intent:_ `GetLightroomEditRequest` (shared photo-of-album rule), `LightroomController::show`, `support:se` route.
  _Verification commands:_ `--filter=LightroomEditTest`, `make phpstan`.

### I9 – Preset endpoint

- [x] T-132-24 – Failing `LightroomPresetTest` (F-132-11, S-132-16, S-132-17).
  _Intent:_ export levels, `none` refuses admins, visibility failing refuses, 404 without edit, headers, body parses back with php-exif.
  _Verification commands:_ `php artisan test --filter=LightroomPresetTest` (red).

- [x] T-132-25 – Request, controller, route without JSON middleware (F-132-11, NFR-132-05).
  _Intent:_ `GetLightroomPresetRequest`, `LightroomController::preset`, D3 file name.
  _Verification commands:_ `--filter=LightroomPresetTest`, `make phpstan`.

### I10 – Details-tier flag

- [x] T-132-26 – Failing `PhotoDetailsLightroomFlagTest` and Vitest for `mergePhotoDetail()` (F-132-18, S-132-25).
  _Intent:_ flag only on SE with the switch on, true only with a non-null edit; merge copies it.
  _Verification commands:_ `php artisan test --filter=PhotoDetailsLightroomFlagTest` (red), `vp test` (red).

- [x] T-132-27 – `QueryPhotoDetails`, `PhotoDetailResource`, `PhotoResource`, `mergePhotoDetail()` (F-132-18).
  _Intent:_ primary-key `EXISTS` subselect; `typescript:transform`.
  _Verification commands:_ `--filter=PhotoDetailsLightroomFlagTest`, the existing details-tier classes, `vp test`, `vp run typecheck`, `make phpstan`.

- [x] T-132-28 – Cache flush when `lightroom_enabled` changes (F-132-18).
  _Intent:_ same mechanism as `rejected_photos_visibility`; test first.
  _Verification commands:_ `--filter=PhotoDetailsLightroomFlagTest`.

### I11 – Maintenance backfill

- [x] T-132-29 – Failing `LightroomEditsMaintenanceTest` and `ExtractXmpDataJobTest` (F-132-12, S-132-19, S-132-20).
  _Intent:_ count on every edition, admin only, limit honoured, RAW before ORIGINAL, label on every unlabelled row, rating and reject only with `xmp_backfill_rating`, unreadable file → `NULL` row, `PhotoSaved` after an edit.
  _Verification commands:_ `php artisan test --filter='LightroomEditsMaintenanceTest|ExtractXmpDataJobTest'` (red).

- [x] T-132-30 – `ExtractXmpDataJob`, `Maintenance\LightroomEdits`, route (F-132-12, F-132-05).
  _Intent:_ reuse `ApplyXmpMapping` with "every row" targets; temporary copy for non-local disks.
  _Verification commands:_ tests of T-132-29 green, `make phpstan`.

- [x] T-132-31 – v8 maintenance card, service, strings (F-132-14, UI-132-03).
  _Intent:_ `MaintenanceLightroomEdits.vue`, `maintenance-service.ts`, `maintenance.php` in every locale with the switch description.
  _Verification commands:_ `vp check --fix <changed files>`, `vp run typecheck`, `php artisan test --filter=LangTest`.

### I12 – v8 Lightroom drawer

- [x] T-132-32 – Failing Vitest for the drawer data and controls (F-132-13, S-132-24).
  _Intent:_ grouping, zero-value omission, dock button only with flag and right, `d` with right only, smart-album owner check.
  _Verification commands:_ `vp test` (red).

- [x] T-132-33 – Service and `LightroomEditDrawer.vue` (F-132-13, UI-132-01, UI-132-02).
  _Intent:_ `lightroom-service.ts` (v3, cached per photo), drawer with groups, tone curve SVG, loading / error / empty states, preset download.
  _Verification commands:_ `vp test`, `vp run typecheck`.

- [x] T-132-34 – Dock button, `d` key, mutual exclusion, keybindings help (F-132-13, D9).
  _Intent:_ toggle state in the togglables store; opening the drawer closes details and back.
  _Verification commands:_ `vp test`, `vp check --fix <changed files>`, `vp run typecheck`.

- [x] T-132-35 – Drawer and key strings in every locale (NFR-132-04).
  _Verification commands:_ `php artisan test --filter=LangTest`.

### I13 – Docs and drift gate

- [x] T-132-36 – Knowledge map, roadmap, `_current-session.md`.
  _Verification commands:_ —

- [x] T-132-37 – Full quality gate and drift gate report in plan.md.
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `vp check --fix <changed files>`, `vp run typecheck`, scoped `php artisan test` per touched class, `make phpstan`.

### I14 – One `Verify` per request

- [x] T-132-38 – Failing `ResolveVerifyTest` cases (I14).
  _Intent:_ a `VerifyInterface` resolved before the middleware is the one `ResolveVerify` stores and every later lookup returns; `forgetScopedInstances()` gives a new one.
  _Verification commands:_ `php artisan test --filter=ResolveVerifyTest` (red).

- [x] T-132-39 – Scoped `Verify`, alias, middleware reuse, injection in `QueryPhotoDetails` (I14).
  _Verification commands:_ `php artisan test --filter=ResolveVerifyTest`, the edition-swapping classes, `make phpstan`.

### I15 – Label names from the translations

- [x] T-132-40 – `ColourLabelTest` against the lang files and a language added at run time (F-132-04, S-132-09).
  _Verification commands:_ `php artisan test --filter=ColourLabelTest` (red).

- [x] T-132-41 – `fromXmpLabel()` over the shipped locales; `colour_purple` / `label_purple` translated (F-132-04, F-132-17).
  _Verification commands:_ `php artisan test --filter='ColourLabelTest|ImportXmpMappingTest|ExtractXmpDataJobTest|LangTest'`, `make phpstan`.

### I16 – Backfill failures (Q-132-11 A)

- [x] T-132-42 – Failing tests: failure recorded and counted apart, retry re-queues failed photos, a successful read clears the failure (F-132-12, S-132-19, S-132-26).
  _Verification commands:_ `php artisan test --filter='LightroomEditsMaintenanceTest|ExtractXmpDataJobTest'` (red).

- [x] T-132-43 – `failure` column in migration `000001`, `XmpReadFailure`, model, `SaveLightroomEdit`, job, controller, retry route, resource (F-132-12).
  _Verification commands:_ the classes of T-132-42, `ImportLightroomEditTest`, `make phpstan`.

- [x] T-132-44 – v8 card with both counts and the retry button, service, strings in every locale (F-132-14, UI-132-03).
  _Verification commands:_ `vp check --fix <changed files>`, `vp run typecheck`, `php artisan test --filter=LangTest`.

### I17 – Lightroom requests on ids (owner directive 2026-12-13)

- [x] T-132-45 – Standalone `GetLightroomEditRequest` / `GetLightroomPresetRequest` on ids: no photo load, lean album for non-admins only; `AlbumPolicy` Lightroom abilities take the photo id (F-132-10, F-132-11).
  _Verification commands:_ `php artisan test --filter='Tests\\Feature_v3\\Lightroom|LightroomRightsTest'` (46 green, incl. `testLoadsNoPhotoAndNoAlbumForAdmins`), `make phpstan` on the changed files.

### I18 – Translations (owner request 2026-12-13)

- [x] T-132-46 – The 138 strings of Feature 132 translated in the 23 non-English locales (`all_settings` 12, `gallery.lightroom` 119, `dialogs` 1, `maintenance.lightroom-edits` 6).
  _Intent:_ six agents wrote JSON per locale (never `lang/` directly); one script validated (keys, `%d`, literal option values) and applied them.
  _Verification commands:_ `php -l lang/*/{all_settings,gallery,dialogs,maintenance}.php`, `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`.
  _Notes:_ terms the agents were unsure of (e.g. "Upright" kept in English in most locales, Vibrance, Tint, Colour grading, Preset) are listed in the session's agent reports; native speakers may refine them.

### I19 – Lightroom-like drawer (owner requests 2026-12-13)

- [x] T-132-47 – No title header (aria-label kept); the wheel over the drawer never changes photo; smooth tone curves (UI-132-01).
  _Verification commands:_ `vp test LightroomEditDrawer wheelTarget toneCurvePath`, `vp run typecheck`.
- [x] T-132-48 – Gauges: scales, coloured tracks (temperature, tint, saturation/vibrance, HSL, calibration), `gauge` on every ranged row, HSL split into Hue / Saturation / Luminance (UI-132-01).
  _Verification commands:_ `vp test lightroomScales lightroomEdit LightroomGauge`.
- [x] T-132-49 – Colour grading wheels: hue disk, dot at hue and saturation, luminance gauge, one line dark to light (owner 2026-12-13), Global only when set (UI-132-01).
  _Verification commands:_ `vp test lightroomScales lightroomEdit LightroomColourWheel`.
- [x] T-132-50 – Tone curve: All / Red / Green / Blue selector, single channel over its diagonal tint, quarter grid, control points (UI-132-01).
  _Verification commands:_ `vp test LightroomToneCurve`.
  _Notes:_ points small (r 2.5) and shown only while the graph is hovered; HSL and Calibration tracks muted (60% saturation); every gauge marks its value with a small triangle (6 × 4 px), plain ones also fill their active part in primary; colour grading wheels on one line with a dashed line toward the hue (owner 2026-12-13).
- [x] T-132-51 – Lightroom panel headers (title at the end, filled triangle, rule between panels); new strings (`luminance`, `midtones`, `global`, `channel_all`) in every locale.
  _Verification commands:_ `vp check <changed files>`, `vp run typecheck`, `php artisan test --filter=LangTest`.
  _Notes:_ checked in the running app (Playwright on system Chromium, admin login, SQLite dev DB), light and dark, every panel open, Red channel selected; full Vitest 100 files / 711 tests green, repo-wide `vp check` 0 errors.
- [x] T-132-52 – "Show all" switch at the top: zero values, every panel holding one, all four wheels; `show_all` string in every locale (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test lightroomEdit`, `vp run typecheck`, `php artisan test --filter=LangTest`.
- [x] T-132-53 – Every panel open by default; the panels the user closes and the "Show all" switch are kept in the togglables store (`lightroom_collapsed`, `lightroom_show_all`), so they stay as left across closing and reopening the drawer and across photos (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test ModalsState.lightroom LightroomEditDrawer`, `vp run typecheck`.
- [x] T-132-54 – Tone curve channel selector on the panel's header line (`LightroomCurveChannels.vue`, channel held by the drawer, `LightroomToneCurve` takes it as a prop) (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test LightroomCurveChannels LightroomToneCurve LightroomEditDrawer`, `vp run typecheck`.
- [x] T-132-55 – Rows in Lightroom's clusters, one section per cluster, no vertical gap inside, a gap between; short labels inside the Detail, Grain and Calibration clusters in every locale (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test lightroomEdit LightroomEditDrawer`, `php artisan test --filter=LangTest`.
- [x] T-132-56 – Pure histogram helpers (`v8/utils/histogram.ts`): count, smooth, scale on 1–254, area path, combined channels (UI-132-01, Q-132-12 A, Q-132-14 A).
  _Verification commands:_ `vp test histogram`.
- [x] T-132-57 – Pixels of the shown image (`v8/utils/imagePixels.ts`, ≤ 512 px, `null` when unreadable) and `usePhotoHistogram` (medium else small, not for videos, cached per photo, stale results dropped).
  _Verification commands:_ `vp test photoHistogram`.
- [x] T-132-58 – `LightroomHistogram.vue` at the top of the drawer (transparent background, additive R/G/B, never shrunk by the drawer's flex column); histogram behind the tone curve (All grey, a channel in its colour) (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test LightroomHistogram LightroomToneCurve LightroomEditDrawer`, `vp run typecheck`.
- [x] T-132-59 – Histogram hover: five regions, the hovered one lit with its name and value, the matching Basic row lit (UI-132-01, owner 2026-12-13).
  _Verification commands:_ `vp test histogram lightroomEdit LightroomHistogram LightroomEditDrawer`, `vp run typecheck`.

### I20 – SE preview (FR-132-19, Q-132-15 A, Q-132-16 A)

- [x] T-132-60 – `previewEdit(photoId)`: a plausible edit, every panel populated, seeded by the photo id (`v8/utils/lightroomPreview.ts`).
  _Verification commands:_ `vp test lightroomPreview`.
- [x] T-132-61 – `lightroomControls` preview gate: SE preview, logged in, own photo → `d` and the dock button; keybindings help lists `d`.
  _Verification commands:_ `vp test lightroomEdit KeybindingsHelp`.
- [x] T-132-62 – Drawer in preview: no request, the generated edit, a banner, Preset disabled with an SE tooltip; `preview_text` and `preset_only_se` in every locale (UI-132-06).
  _Verification commands:_ `vp test LightroomEditDrawer`, `vp run typecheck`, `php artisan test --filter=LangTest`.

### I21 – Escape and the drawers (Q-132-17 A)

- [x] T-132-63 – Escape no longer closes the Lightroom nor the details drawer in Album, Timeline, Tag and Search; it goes back, the drawers staying open (FR-132-13).
  _Verification commands:_ `vp run typecheck`, `vp check`, the photo view in the browser (Escape with each drawer open goes back to the album).
  _Notes:_ typecheck, repo-wide `vp check` and the full Vitest run green; the views' Escape handlers have no unit test, and the browser check could not run (the dev database had no photos left, 2026-12-13): to confirm by hand.

### I22 – PR #5114 review (CodeRabbit review 6321817615 on 2c1929abd, 19 findings)

- [x] T-132-64 – Rating write against the database and fill-only mode (F-132-03, S-132-30).
  _Intent:_ `WriteRating::do()` / `fill()`; the average compared with the stored value read under lock and written by query, never the caller's model; `fill()` keeps an existing rating, checked under the statistics lock; `ApplyXmpMapping` uses `fill()` and drops its unlocked check.
  _Verification commands:_ `php artisan test --filter='WriteRatingTest|ImportXmpMappingTest|PhotoRatingSyncTest|PhotoRatingConcurrencyTest'` (`WriteRatingTest` red first, 4 cases).
- [x] T-132-65 – Maintenance: failed count and retry leave out trashed photos; retry takes the least recently tried first (F-132-12, S-132-28).
  _Verification commands:_ `php artisan test --filter=LightroomEditsMaintenanceTest` (2 cases red first).
- [x] T-132-66 – Backfill job: never replaces a completed check (`SaveLightroomEdit::backfill()`, insert-or-ignore then update of a failed row, `isBackfillPending()`), mapping before the row so a failed step leaves the photo for the next run (`ApplyXmpMapping::do()` returns whether every step succeeded), read errors php-exif reports only to its logger count as `unreadable` (`ReadErrorLogger`), `failed()` helper renamed `readFailure()` (F-132-12, S-132-27).
  _Verification commands:_ `php artisan test --filter=ExtractXmpDataJobTest` (6 cases red first).
- [x] T-132-67 – Duplicate resync that gives or takes the edit dispatches `PhotoSaved` (`SaveLightroomEdit::do()` returns whether the has-edit state changed) (F-132-18, S-132-29).
  _Verification commands:_ `php artisan test --filter=ImportLightroomEditTest` (1 case red first).
- [x] T-132-68 – Preset route without Accept check (F-132-11, S-132-31).
  _Verification commands:_ `php artisan test --filter=LightroomPresetTest` (1 case red first).
- [x] T-132-69 – `LightroomSettingsTest` moved to `tests/Unit/Config` (static arrays, `AbstractTestCase` is the Unit base).
  _Verification commands:_ `php artisan test --filter=LightroomSettingsTest`.
- [x] T-132-70 – Tone curve channels as a radio group: one tab stop, arrows move selection and focus (mirrored in RTL), never reach the gallery (UI-132-01).
  _Verification commands:_ `vp test LightroomCurveChannels` (4 cases red first).
- [x] T-132-71 – Drawer: stale replies ignored (numbered loads); mobile overlay marked for the wheel guard (`SCROLLING_DRAWER_CLASS` through `menu.ui.content`) (F-132-13, UI-132-01).
  _Verification commands:_ `vp test LightroomEditDrawer wheelTarget` (4 cases red first).
- [x] T-132-72 – Maintenance card: errors without response, loading cleared in `finally` (F-132-14).
  _Verification commands:_ `vp test MaintenanceLightroomEdits` (new file, 2 cases red first).
- [x] T-132-73 – Histogram read once the photo's image URL arrives; a missing URL is not cached (UI-132-01).
  _Verification commands:_ `vp test photoHistogram` (1 case red first).
- [x] T-132-74 – Smart-album Lightroom controls per photo (Q-132-18 A, F-132-07, F-132-13, S-132-32).
  _Intent:_ `InitConfig::$lightroom_visibility` → `LycheeState.lightroom_visibility`; `lightroomLevelAllows()` mirrors `LightroomAccess::allows()`; `lightroomControls` applies it per photo in smart albums with `isAdmin`.
  _Verification commands:_ `php artisan test --filter=LightroomRightsTest` (`testInitSendsTheVisibilityLevel` red first), `vp test lightroomEdit` (2 cases red first), `vp run typecheck`.
- [x] T-132-75 – SE preview on the v2 loader through the album's owner (Q-132-19 C, F-132-19, S-132-33).
  _Intent:_ `HeadAlbumResource::$owner_id` (logged-in users only); `lightroomControls` takes `photoOwnerId ?? albumOwnerId`.
  _Verification commands:_ `php artisan test --filter=LightroomRightsTest` (`testAlbumHeadCarriesItsOwnerForLoggedInUsers` red first), `vp test lightroomEdit` (1 case red first), `php artisan typescript:transform` then `vp check --fix resources/js/lychee.d.ts`.
- [x] T-132-76 – Narrow-screen drawers after Escape: Nuxt UI's rule kept and documented (Q-132-20 A, F-132-13). No code.
  _Verification commands:_ —

### I23 – Explicit deletion of the XMP data (owner 2026-12-13)

- [x] T-132-77 – The trash purge deletes `photo_lightroom_edits` rows itself, as it does the photo's other rows, instead of leaving them to the cascade alone; the trash keeps them (F-132-16, S-132-22).
  _Verification commands:_ `php artisan test --filter='PurgeTrashServiceTest|PurgeTrashMaintenanceTest|PurgeTrashCommandTest|TrashDeleteTest|ImportLightroomEditTest'` (`testThePurgeDeletesTheLightroomEditExplicitly` red first), `make phpstan`.

### I24 – PR #5114 second review (CodeRabbit review 6322140599 on 260f39744, 5 findings)

- [x] T-132-78 – No-SE test cases pin the free edition (`requireSe(Status::FREE_EDITION)`) instead of `resetSe()`, which picks up a local licence: `LightroomRightsTest`, `LightroomEditTest`, `LightroomPresetTest`, `PhotoDetailsLightroomFlagTest`, `ImportLightroomEditTest`.
  _Verification commands:_ the five cases (4 red locally first, green after).
- [x] T-132-79 – `StoreLightroomEdit` right after the first `Save`, before `SetParent` (standalone, live partner): the first `PhotoSaved` already sees the edit (F-132-02, F-132-18, S-132-34).
  _Verification commands:_ `php artisan test --filter=ImportLightroomEditTest` (`testTheEditIsStoredBeforeThePhotoIsAnnounced` red first).
- [x] T-132-80 – `SaveLightroomEdit::do()` writes with one upsert, so a backfill insert between its read and its write is replaced instead of colliding (F-132-02, D6, S-132-34).
  _Verification commands:_ `php artisan test --filter=ImportLightroomEditTest` (`testAResyncStoresItsEditWhenTheBackfillInsertsTheRowMeanwhile` red first, `ModelDBException`).
- [x] T-132-81 – SE preview owner on the v2 loader: the album-owner fallback kept, moved photos documented (Q-132-21 A, F-132-19). No code.
  _Verification commands:_ —
- [x] T-132-82 – Mapping effects after a dispatch fails post-commit: left to the recompute maintenance, documented (Q-132-22 A, F-132-12). No code.
  _Verification commands:_ —

### I25 – Backfill command (owner 2026-12-13, Q-132-23 … 25 A)

- [x] T-132-83 – Failing `ExtractXmpDataCommandTest` (F-132-20, S-132-35 … 37).
  _Intent:_ sync: `batches` × limit in id order, no photo twice (jobs faked), error below 1; database and redis: every unchecked photo queued once; `--retry`: failed photos least recently tried first (sync), all failed out of the trash (async).
  _Verification commands:_ `php artisan test --filter=ExtractXmpDataCommandTest` (red).
- [x] T-132-84 – `XmpBackfillCandidates` (unchecked, failed, next ids, all ids lazily), used by `Maintenance\LightroomEdits` (F-132-12, F-132-20).
  _Verification commands:_ `php artisan test --filter=LightroomEditsMaintenanceTest`, `make phpstan`.
- [x] T-132-85 – `lychee:extract_xmp_data` command (F-132-20, CLI-132-01).
  _Verification commands:_ `php artisan test --filter=ExtractXmpDataCommandTest`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.
- [x] T-132-86 – `docs/specs/1-concepts/photos.md`, knowledge map, roadmap.
  _Verification commands:_ —

## Notes / TODOs

- No migration tests (owner rule): migrations are run on the dev DB and recorded here.
- `vp check --fix` is scoped to changed files (a repo-wide run rewrites `EmbedCodeDialog.vue`).
- Local PHP is 8.6, CI 8.4: run new test classes also with `php8.4 artisan test` when language features are involved.
- `php artisan typescript:transform` writes Prettier formatting: follow it with `vp check --fix resources/js/lychee.d.ts` so the diff keeps only real changes.
- Dev DB: migrations `2026_12_13_000001` … `000003` run 2026-12-13; later taken back to batch 208 outside this session (Feature 129 and 132 migrations pending there).
- T-132-17: the 39 test classes using `night.jpg`, `jxl.jxl` or `undefined-exif-tag.jpg` pass, no rating assertion needed changing. `PhotoZipUploadTest` (2 cases) fails on local PHP 8.6 only: `Safe\fclose()` on a zip entry stream in `SafeZipExtractor::extract()` (line 204) returns false there; it passes on PHP 8.4 (CI). Unrelated to this feature.
- `WriteRating` is not `readonly`: Mockery cannot extend a readonly class (NFR-132-01 test mocks it).
- I3 follow-up found in I12: `PhotoThumbPanelControl.test.ts` and `PhotoRatingOverlay.test.ts` expected four colours; updated to five (purple). Full Vitest run 682/682 green.
- Commit 060687cc1 picked up an edit to `ApplyXmpData` made after its tests ran (staged without rereading the file): an early return that skips the mapping unless both import settings are on, which drops the rating when only the label setting is off (`ImportXmpMappingTest::testLabelSettingOffWritesNoLabel` red, locally and in CI). Fixed 2026-12-13: the guard skips the mapping only when both settings are off (`||`). Reread every staged file and rerun its tests right before committing.
- CI (PR #5114, JS front-end) failed `vp check` with 15 `no-explicit-any` errors in `lychee.d.ts`: the groups of `LightroomEditResource` (`array<string,mixed>`) were generated as `Record<string, any>`. Fixed with `#[LiteralTypeScriptType]` per group. Locally the lint result was hidden by reading only the last line of `vp check --fix`: read the whole output, and run a repo-wide `vp check` (no `--fix`) as CI does before pushing.
- I12: the `d` key is registered with Nuxt `defineShortcuts` in the drawer (not `definePanelShortcuts`, which would register the zoom and sphere keys a second time). Escape never closes the Lightroom nor the details drawer in Album, Timeline, Tag and Search: it goes back (Q-132-17 A, T-132-63). Mutual exclusion (D9) is two watchers in the drawer, not covered by a Vitest.
- I22 (2026-12-13): `public/uploads` holds 128 folders owned by `www-data` (the dev web server) that the test user cannot write to. An upload whose random path lands in one fails with `MediaFileOperationException` while the request still answers 201, so upload-based classes (`ExtractXmpDataJobTest`, `ImportLightroomEditTest`, …) fail at random with `ModelNotFoundException`. Environmental, not code; a rerun passes. Locally `resetSe()` leaves SE on (this checkout's licence), so the "without SE" cases of `LightroomRightsTest`, `LightroomEditTest`, `LightroomPresetTest` and `PhotoDetailsLightroomFlagTest` fail locally and pass in CI.
