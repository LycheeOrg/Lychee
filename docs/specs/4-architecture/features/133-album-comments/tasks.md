# Feature 133 Tasks – Album Comments

_Status: Implemented (browser pass left)_  
_Last updated: 2026-12-15_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Schema, settings, model
- [x] T-133-01 – Migrations `album_comments`, `is_comments_enabled`, comment configs; `ConfigIntegrity::PRO_FIELDS`, `SettingsController::V8_CONFIGS`, setting texts (FR-133-02, FR-133-03, DO-133-01, DO-133-05, DO-133-07). No migration test (owner convention): verified by `php artisan migrate` on the dev DB (no other migration pending, checked 2026-12-15) and the schema read back. Done 2026-12-15: the dev `.env` is SQLite (`database/database.sqlite`, shared with the tests); table, indexes, FKs (cascade / set null / cascade), settings rows (level 2, `Mod Pro`, 30 / 31, `required_keys`) and column checked; phpstan clean. Setting texts added to all 24 locales in English, translated at T-133-30.  
  _Verification commands:_ `php artisan migrate`, `php artisan migrate:status`, `make phpstan`
- [x] T-133-02 – `AlbumComment` model (relations, casts) and factory; `BaseAlbumImpl` attribute, default and cast. Exercised by the I2 … I8 tests.  
  _Verification commands:_ `make phpstan`

### I2 – Policy and rights
- [x] T-133-03 – `CommentRightsTest` red: rights false on free edition, with either switch off, on smart / tag / person / root / Unsorted, for guests unless `comments_guest_enabled`, for users without access; true for logged-in users with access and admins (FR-133-01, FR-133-04, FR-133-11, S-133-04, S-133-06 … 08, S-133-23).  
  _Verification commands:_ `php artisan test --filter=CommentRightsTest` (red)
- [x] T-133-04 – `AlbumPolicy::CAN_READ_COMMENTS`, `CAN_COMMENT` (helper `takesComments`), `AlbumRightsResource::$can_read_comments`, `$can_comment`, `InitConfig::$is_comments_enabled` (ADR-133-01).  
  _Verification commands:_ `php artisan test --filter=CommentRightsTest`, `make phpstan`

### I3 – Album switch
- [x] T-133-05 – `AlbumCommentsSwitchTest` red: editor sets / clears it, non-editor 403, free edition 422, field absent leaves it, editable resource returns it (FR-133-03).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentsSwitchTest` (red)
- [x] T-133-06 – `RequestAttribute`, `UpdateAlbumRequest`, `AlbumController::updateAlbum`, `EditableBaseAlbumResource`.  
  _Verification commands:_ `php artisan test --filter=AlbumCommentsSwitchTest`, `make phpstan`

### I4 – Read endpoint
- [x] T-133-07 – `AlbumCommentListTest` red: oldest-first page of the 50 newest, cursor for older, `photo_id` filter, `has_photo`, 403 without right, 422 on smart album or foreign photo, `author_name` for guest vs user readers, `can_edit` / `can_delete`, fixed query count (FR-133-07, NFR-133-01, NFR-133-06, S-133-09, S-133-22, S-133-26).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentListTest` (red)
- [x] T-133-08 – `GetAlbumCommentsRequest`, `AlbumCommentController::index`, `CommentResource`, `CommentPageResource`, v3 route (`support:pro`) (API-133-01, DO-133-02).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentListTest`, `make phpstan`

### I5 – Write endpoint
- [x] T-133-09 – `AlbumCommentStoreTest` red: writes with and without photo, foreign photo 422, content 0 / 2001 characters 422, guest name required for guests and refused for users, guests refused while the setting is off, 6th guest post in 10 minutes 429, logged-in not throttled, reply carries the photo (FR-133-05, FR-133-06, FR-133-14, S-133-01, S-133-02, S-133-05, S-133-10, S-133-27, S-133-28).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentStoreTest` (red)
- [x] T-133-10 – `StoreCommentRequest`, controller `store`, `comments-guest` rate limiter, v2 route (API-133-02, DO-133-03, D18).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentStoreTest`, `make phpstan`

### I6 – Edit and delete
- [x] T-133-11 – `AlbumCommentUpdateTest` and `AlbumCommentDeleteTest` red: author edits (sets `edited_at`), admin / album owner / other 403, guest comment not editable; author deletes own, admin deletes any, album owner 403 on others, mixed ids 403 and nothing deleted, 0 / 501 / duplicate / unknown ids 422, 500 ids in one call (FR-133-10, FR-133-13, NFR-133-03, S-133-12 … 14, S-133-24, S-133-25).  
  _Verification commands:_ `php artisan test --filter='AlbumCommentUpdateTest|AlbumCommentDeleteTest'` (red)
- [x] T-133-12 – `UpdateCommentRequest`, `DeleteCommentsRequest`, controller `update` / `destroy`, log line TE-133-01, v2 routes (API-133-03, API-133-05).  
  _Verification commands:_ same, green; `make phpstan`

### I7 – Admin listing
- [x] T-133-13 – `CommentModerationListTest` red: admin only, newest first, 100 per page, `album_id` filter, `album_title` (FR-133-12).  
  _Verification commands:_ `php artisan test --filter=CommentModerationListTest` (red)
- [x] T-133-14 – `ListCommentsRequest`, `CommentModerationController::index`, v3 route (API-133-04).  
  _Verification commands:_ same, green; `make phpstan`

### I8 – Reference lifecycle
- [x] T-133-15 – `CommentReferenceLifecycleTest` red: photo removed from the album, deleted everywhere, moved out (references cleared in the origin only); copied, or "moved" within the same album (kept); albums merged (comments moved to the target); album deleted; user deleted; photo purged (FR-133-06, D9, D19, NFR-133-07, S-133-16 … 18, S-133-31).  
  _Verification commands:_ `php artisan test --filter=CommentReferenceLifecycleTest` (red)
- [x] T-133-16 – `App\Actions\Comment\CommentReferences`, hooks in `Trash::fromAlbum`, `Trash::everywhere`, `MoveOrDuplicate::do`, `Merge`.  
  _Verification commands:_ `php artisan test --filter=CommentReferenceLifecycleTest`, neighbours `--filter='PhotoDelete|Trash|MoveOrDuplicate|Merge'`, `make phpstan`

### I9 – Types and services
- [x] T-133-17 – `php artisan typescript:transform`; check `lychee.d.ts` gains the comment types and rights.  
  _Verification commands:_ `vp run typecheck`
- [x] T-133-18 – `resources/js/services/comment-service.ts`, `album-service.ts` field `is_comments_enabled`.  
  _Verification commands:_ `vp run typecheck`

### I10 – Panel in the album view
- [x] T-133-19 – Vitest red: left column tree ⇄ comments with restore (D16), list oldest first and "Show older" (D5), writing box limits, HTML as text, guest name field, reply chip sends the photo (FR-133-08, FR-133-14, S-133-19 … 21, S-133-27, S-133-30).  
  _Verification commands:_ `vp test <files>` (red)
- [x] T-133-20 – `useTogglablesStateStore` left-column state, comment store/composable (D7).  
  _Verification commands:_ `vp test <files>`, `vp run typecheck`
- [x] T-133-21 – `CommentPanel.vue`, `CommentItem.vue`, `CommentComposer.vue`; `AlbumNavPanel.vue` shares the column; album-header button (UI-133-01, UI-133-02, UI-133-04, UI-133-09, UI-133-10).  
  _Verification commands:_ `vp test`, `vp run typecheck`, `vp check --fix <changed files>`

### I11 – Edit, delete, toggle
- [x] T-133-22 – Vitest red: edit mode saves and cancels, delete asks and removes, toggle reloads with `has_photo` (FR-133-10, FR-133-13, D17, S-133-26).  
  _Verification commands:_ `vp test <files>` (red)
- [x] T-133-23 – Actions in `CommentItem.vue`, header toggle (UI-133-05).  
  _Verification commands:_ `vp test`, `vp run typecheck`, `vp check --fix <changed files>`

### I12 – Photo view
- [x] T-133-24 – Vitest red: list follows the open photo, writes carry its id (FR-133-09, S-133-02, S-133-03, S-133-19).  
  _Verification commands:_ `vp test <files>` (red)
- [x] T-133-25 – Dock button, panel on the start side of `PhotoPanel.vue` (UI-133-03, D8).  
  _Verification commands:_ `vp test`, `vp run typecheck`, `vp check --fix <changed files>`

### I13 – Bulk deletion, album toggle, translations
- [x] T-133-26 – Vitest red: `v8/utils/shiftRangeSelection.ts` (click toggles, Shift range both directions, cap 500) (FR-133-12, S-133-15, S-133-29).  
  _Verification commands:_ `vp test <file>` (red)
- [x] T-133-27 – `shiftRangeSelection.ts`; panel selection mode for admins (D15, UI-133-07).  
  _Verification commands:_ `vp test`, `vp run typecheck`
- [x] T-133-28 – Moderation "Comments" tab (UI-133-08).  
  _Verification commands:_ `vp test`, `vp run typecheck`, `vp check --fix <changed files>`
- [x] T-133-29 – Album edit drawer toggle in `AlbumProperties.vue` (UI-133-06).  
  _Verification commands:_ `vp run typecheck`
- [x] T-133-30 – Strings in the other 23 locales (NFR-133-05).  
  _Verification commands:_ `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`

### I14 – Docs and drift gate
- [x] T-133-31 – Knowledge map, roadmap, session file.
- [x] T-133-32 – Drift gate report in plan.md; quality gate rerun.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, scoped PHP tests, `vp check --fix <changed files>`, `vp run typecheck`, `vp test`

### I15 – Shared writes and chat bubbles
- [x] T-133-33 – `AlbumCommentListTest::testOwnFlag` (red), then `CommentResource::$is_own`, `typescript:transform` (DO-133-02, D22).  
  _Verification commands:_ `php artisan test --filter=AlbumCommentListTest`, `make phpstan`, `vendor/bin/php-cs-fixer fix`
- [x] T-133-34 – `useComments.test.ts`: two instances of one album share sent, edited and deleted comments within their scopes (red), then the change channel in `useComments.ts` (D21, S-133-32).  
  _Verification commands:_ `vp test resources/js/tests/v8/composables/useComments.test.ts`
- [x] T-133-35 – `CommentPanel.test.ts`: own comments on the end side, others and guests on the start side (red), then the bubbles in `CommentItem.vue` (D22, S-133-33, UI-133-01).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/comments`, `vp run typecheck`, `vp check --fix <changed files>`

### I16 – Album switch Default / On / Off
- [x] T-133-36 – Migrations 000002 (nullable, default `NULL`) and 000003 (`comments_default`) edited in place; SQLite test database recreated (DO-133-05, DO-133-07).
- [x] T-133-37 – `CommentRightsTest` cases for Default / On / Off against `comments_default` and `comments_enabled` (red), then `AlbumPolicy::takesComments` (FR-133-03, FR-133-11, S-133-34).  
  _Verification commands:_ `php artisan test --filter=CommentRightsTest`
- [x] T-133-38 – `AlbumCommentsSwitchTest` and `UpdateAlbumRequestTest` for `null` (red), then `UpdateAlbumRequest`, `AlbumController`, `BaseAlbumImpl`, `EditableBaseAlbumResource`, `typescript:transform` (FR-133-03, S-133-35).  
  _Verification commands:_ `php artisan test --filter='AlbumCommentsSwitchTest|UpdateAlbumRequestTest'`, `make phpstan`
- [x] T-133-39 – `comments_default` in `ConfigIntegrity`, both `SettingsController` lists, `all_settings.php` in every locale (FR-133-02, NFR-133-05).  
  _Verification commands:_ `php artisan test --filter='ConfigTranslationKeysTest|LangTest'`
- [x] T-133-40 – v8 `AlbumProperties.test.ts` select cases (red), then the Default / Enabled / Disabled select in `AlbumProperties.vue`, strings in every locale (UI-133-06).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/forms/album`, `vp run typecheck`, `vp check --fix <changed files>`

### I17 – Guest comments per album
- [x] T-133-41 – Migrations 000002 (`is_guest_comments_enabled` nullable, default `NULL`) and 000003 (`comments_guest_default`) edited in place; SQLite test database recreated (DO-133-05, DO-133-07).
- [x] T-133-42 – `CommentRightsTest` guest cases for Default / On / Off against `comments_guest_default` and `comments_guest_enabled` (red), existing guest tests given `comments_guest_default`, then `AlbumPolicy::mayJoinComments` (FR-133-05, FR-133-07, FR-133-11, S-133-38).  
  _Verification commands:_ `php artisan test --filter='Comment'`, `make phpstan`.
- [x] T-133-43 – `AlbumCommentsSwitchTest` and `UpdateAlbumRequestTest` for the guest field (red), then `UpdateAlbumRequest`, `AlbumController`, `BaseAlbumImpl`, `EditableBaseAlbumResource`, `InitConfig::$is_guest_comments_enabled`, `typescript:transform` (FR-133-03, S-133-39).  
  _Verification commands:_ `php artisan test --filter='AlbumCommentsSwitchTest|UpdateAlbumRequestTest|InitConfig'`, `make phpstan`.
- [x] T-133-44 – `comments_guest_default` in `ConfigIntegrity`, both `SettingsController` lists, `all_settings.php` in every locale (FR-133-02, NFR-133-05).  
  _Verification commands:_ `php artisan test --filter='ConfigTranslationKeysTest|LangTest|ConfigIntegrity'`.
- [x] T-133-45 – v8 `AlbumProperties.test.ts` guest select cases (red), then the select in `AlbumProperties.vue`, strings in every locale (UI-133-06).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/forms/album`, `vp run typecheck`, `vp check --fix <changed files>`.

### I18 – PR #5132 review fixes
- [x] T-133-46 – `RandomIDRuleTest`, `AlbumCommentStoreTest` (non-string ids, UTC times) and `AlbumCommentDeleteTest` (oversized list unread, ids looked up at once) red, then `RandomIDRule`, `DeleteCommentsRequest`, `AlbumComment` with `UTCBasedTimes` (D12, NFR-133-03).  
  _Verification commands:_ `php artisan test --filter='RandomIDRuleTest|AlbumCommentStoreTest|AlbumCommentDeleteTest'`.
- [x] T-133-47 – `CommentReferenceLifecycleTest` (model-level photo delete, comment written during a merge) and `AlbumCommentStoreTest` (photo leaving before the write) red, then `Photo::performDeleteOnModel`, `Merge`, `MoveOrDuplicate` (cleanup last), `AlbumCommentController::store` (shared lock on the link) (FR-133-06, D19).  
  _Verification commands:_ `php artisan test --filter='CommentReferenceLifecycleTest|AlbumCommentStoreTest'`.
- [x] T-133-48 – v8 tests red (`useCommentsShortcut`, `wheelTarget`, `PhotoPanel` dock, `KeybindingsHelp` late settings, `AlbumCommentColumn` side, `leftColumn` `areCommentsShown`), then the `c` key in the album view's one registration, the wheel guard, the dock, the reactive help, the start-side slide-over, the tree opener (D11, FR-133-08, FR-133-09).  
  _Verification commands:_ `vp test run resources/js/tests/v8`.
- [x] T-133-49 – v8 tests red (`useComments` scope of own sends, one older page, late pages; `CommentPanel` draft, editor, selection; `CommentModerationTab` delete and filter; `keepListed`), then `useComments`, `CommentPanel`, `CommentModerationTab`, `shiftRangeSelection` (FR-133-07, FR-133-10, FR-133-12, D21).  
  _Verification commands:_ `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

### I19 – The author's 10 minutes
- [x] T-133-50 – `AlbumCommentUpdateTest`, `AlbumCommentDeleteTest`, `AlbumCommentListTest` red (edit and delete at 9 and 11 minutes, admins delete later, `changeable_until`), then `CommentAuthorship::mayChange`, `UpdateCommentRequest`, `DeleteCommentsRequest`, `CommentResource` (FR-133-10, FR-133-11, FR-133-13, D23, S-133-40).  
  _Verification commands:_ `php artisan test --filter='AlbumCommentUpdateTest|AlbumCommentDeleteTest|AlbumCommentListTest|CommentModerationListTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.
- [x] T-133-51 – `typescript:transform`, then v8 tests red (`CommentPanel`: the author's actions go when the 10 minutes end, admins keep delete), then `CommentItem` (D23, S-133-40).  
  _Verification commands:_ `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

### I20 – PR #5132 review fixes, second round
- [x] T-133-52 – `CommentModerationListTest` red (an admin's own recent comment: editable only where the album takes comments, deletable everywhere), then `CommentResource::fromModel($comment, $reader, $may_comment)`, `AlbumCommentController`, `CommentModerationController` (FR-133-11, D20, D23).  
  _Verification commands:_ `php artisan test --filter='LangTest|ConfigTranslationKeysTest|Comment'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.
- [x] T-133-53 – v8 tests red (`CommentModerationTab`: no "Load more" on old offsets while page 1 reloads or after it fails, "Retry", selection after the reload, failed first page; `CommentPanel`: selection read after the confirmation, send scroll of another photo), then `CommentModerationTab`, `CommentPanel`, `comments.retry` in every locale (FR-133-12, D21).  
  _Verification commands:_ `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

### I21 – The 10 minutes on the browser's clock, field help on touch
- [x] T-133-54 – `AlbumCommentListTest` red (`changeable_seconds`), then `CommentAuthorship::secondsLeft`, `CommentResource`, `typescript:transform` (D23, Q-133-15 A).  
  _Verification commands:_ `php artisan test --filter='AlbumCommentListTest|CommentModerationListTest|AlbumCommentStoreTest|AlbumCommentUpdateTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.
- [x] T-133-55 – v8 tests red (`received`, `useAuthorTime` local deadlines, `CommentPanel` with a skewed browser clock), then `utils/comments.ts`, `useComments`, `useAuthorTime`, `CommentItem` (D23, D21, Q-133-15 A).  
  _Verification commands:_ `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.
- [x] T-133-56 – `FieldHelp.test.ts` red (hover card with touch, help in the card and on the button), then `FieldHelp.vue` (UI-133-06, Q-133-16 A).  
  _Verification commands:_ `vp test run resources/js/tests/v8/components/forms`, `vp run typecheck`, `vp check --fix <changed files>`.

## Notes / TODOs

- T-133-54 … 56 done 2026-12-18 (Q-133-15 A, Q-133-16 A): `AlbumCommentListTest` red then green (`freezeSecond`, 600 / 420 / 0 seconds, `null` on other people's comments); `typescript:transform` (output reformatted with `vp check --fix resources/js/lychee.d.ts`, one field changed); v8 12 red then green (`received`, `useAuthorTime` in milliseconds, a late page replaying a write keeps its arrival deadline, a browser clock in 2031); `FieldHelp.test.ts` 3 red then green (the popover stub declares `enableTouch` as Boolean, as `UPopover` does); 686 v8 tests, 109 PHP tests (`Comment|LangTest`) green; phpstan clean. Not checked in a browser on a touch screen.
- T-133-52, 53 done 2026-12-18 (PR #5132 review, second round): `CommentModerationListTest` 1 red then green (the first run also showed a wrong `AbstractAlbum` import: `::class` on a missing class compiles, the gate then finds no policy); 117 PHP tests (`LangTest|ConfigTranslationKeysTest|Comment`) green on PHP 8.6; v8 `CommentModerationTab` 4 red then 12 green, `CommentPanel` 3 red then green, 682 v8 tests green; phpstan clean. Open: Q-133-15, Q-133-16.
- T-133-50, 51 done 2026-12-18 (R17, D23): `AlbumCommentUpdateTest`, `AlbumCommentDeleteTest`, `AlbumCommentListTest` 3 red then green (`travel` 9 and 11 minutes), 106 comment tests green on PHP 8.6, the four classes on 8.4; `CommentAuthorship::mayChange` used by both requests and the resource, `DeleteCommentsRequest` loads `created_at`; `typescript:transform` (one line after `vp check --fix`); `CommentPanel.test.ts` 2 red then green (fake timers), `useAuthorTime.test.ts` 6 (the long-end case fails with one plain timer); fixtures gain `changeable_until`. Green: phpstan, php-cs-fixer, typecheck, lint on changed files, Vitest 865. Same day, small UI change: the photo of other people's comments moved after the bubble (`order-last` on the leading slot), `CommentPanel.test.ts` red then green.
- T-133-41 … 45 done 2026-12-17 (Q-133-13 A): migrations 000002 (`is_guest_comments_enabled`, the column loop keeps it re-runnable) and 000003 (`comments_guest_default`, order 33) edited in place, SQLite test database recreated; `CommentRightsTest` 3 red then 24 green (guest Default / On / Off, the guest switch wins, logged-in users ignore the guest choice, init flag); `AlbumCommentListTest`, `AlbumCommentStoreTest`, `AlbumCommentUpdateTest` turn `comments_guest_default` on in `setUp` (5 red before); `AlbumCommentsSwitchTest` + `UpdateAlbumRequestTest` 3 red then 13 green; settings tests 3 red then 18 green; v8 `AlbumProperties.test.ts` 4 red then 12 green, reusing the comments select labels; v7 fixture given the field for `vue-tsc`. 25 locales: `comments_guest_default` title and details, new `comments_guest_enabled` details, drawer label and help. Green: 173 PHP tests, phpstan, php-cs-fixer, typecheck, lint, Vitest 836.
- T-133-36 … 40 done 2026-12-17 (Q-133-12 B): migrations 000002 (nullable, `NULL`) and 000003 (`comments_default`, guests moved to order 32) edited in place, SQLite test database recreated; `CommentRightsTest` +3 (1 red: Default ignored `comments_default`), `AlbumCommentsSwitchTest` (3 red) and `UpdateAlbumRequestTest` (red) then green; `AlbumPolicy::takesComments`, request `nullable` + `_provided`, `BaseAlbumImpl` default `null`, `EditableBaseAlbumResource` `?bool`, `comments_default` in `ConfigIntegrity` and both `SettingsController` lists; 2 setting strings + 3 select labels in 25 locales (French `comments_enabled` / `comments_guest_enabled` title and details were swapped, fixed); v8 select (4 cases red then green). 156 PHP tests, phpstan, php-cs-fixer, typecheck, lint, Vitest 825 green.
- T-133-33 … 35 done 2026-12-17: `AlbumCommentListTest::testOwnFlag` red then green (14 tests), `CommentResource::$is_own`, `typescript:transform` (one line after `vp check --fix`); `useComments.test.ts` 3 shared-write cases (2 red, the unregister case green before and after), `CommentPanel.test.ts` bubble side red then green; phpstan, php-cs-fixer, typecheck, lint on changed files, Vitest 823 green. Not checked in a browser: the dev MySQL database has not run the comment migrations.
- FR coverage: FR-133-01 T-03/04; 02 T-01, T-03 (settings read by the rights); 03 T-05/06, T-29; 04 T-03/04; 05 T-09/10; 06 T-09, T-15/16; 07 T-07/08; 08 T-19 … 21; 09 T-24/25; 10 T-11/12, T-22/23; 11 T-03/04; 12 T-13/14, T-26 … 28; 13 T-11/12, T-22/23; 14 T-09, T-19.
- Run PHP tests one command at a time (shared SQLite database).
- Local-only red, not this feature: `ScrubberLabelFormatsSettingsTest` free-instance cases (this checkout has a licence key, as noted in earlier sessions).
- T-133-03/04 done 2026-12-15: `CommentRightsTest` 16 red then green; neighbours LightroomRightsTest, CullingRightsTest, ConfigTranslationKeysTest, LangTest green; phpstan clean.
- T-133-07/08 done 2026-12-15: `AlbumCommentListTest` 13 red then green (first-request settings load excluded from the query count: 7 queries whatever the number of comments); 422 for non-regular albums and foreign photos via `exists` rules; phpstan `ignoreErrors` entry for `$author_name` (keyword `auth`, same as `$authors`).
- T-133-30 … 32 done 2026-12-15: 51 strings translated in 23 locales by four parallel agents (JSON in the scratchpad, keys checked and applied by script, `php -l` clean); knowledge map, roadmap, session file; NFR-133-04 focus handling added test first (`useFocusReturn`); drift gate report in plan.md. Left: browser pass, commit.
- T-133-26 … 29 done 2026-12-15: `shiftRangeSelection.test.ts` (6) and the two panel selection cases red then green; `CommentModerationTab.test.ts` (4) red then green; Moderation page tab shown on Pro (`computed` tab list); edit-drawer switch in `AlbumProperties.vue` (sent only while shown, `LycheeState.is_comments_enabled`) with 3 Vitest cases written after the switch, not red first; new strings in English in every locale. Typecheck, lint (changed files), full Vitest 818 green.
- T-133-19 … 25 done 2026-12-15 (I10 … I12 in one pass, tests first): Vitest `leftColumn.test.ts` (6), `comments.test.ts` (7), `useComments.test.ts` (8), `CommentPanel.test.ts` (13) red then green; store `useTogglablesStateStore` left-column actions; components `CommentPanel`, `CommentItem`, `CommentComposer`, `AlbumCommentColumn`, `PhotoCommentDrawer`; album header button, dock button, tree opener hidden while comments are open, tile width counts the comment column (one line, not unit-tested: checked in the browser pass); `lang/*/comments.php` (English in every locale until T-133-30). Typecheck, lint (changed files), full Vitest 803 green.
- T-133-17/18 done 2026-12-15: `typescript:transform` (output reformatted with `vp check --fix resources/js/lychee.d.ts`, 32 added lines only); `comment-service.ts` (GETs with `cache: false`); tile adapters (`adaptAlbumChildTile.ts`, `adaptCategoryTile.ts`) and the two `AlbumProperties.test.ts` fixtures gain the new fields; typecheck green.
- T-133-15/16 done 2026-12-15: `CommentReferenceLifecycleTest` 3 red (one-album delete, move out, merge; the others already held through FKs and the sync-queue purge) then 9 green; `CommentReferences` injected into `Trash`, `MoveOrDuplicate`, `Merge`; tests building `new Trash()` switched to `resolve(Trash::class)` (TrashActionTest, PurgeTrashCommandTest, PurgeTrashMaintenanceTest, PurgeTrashServiceTest); 175 neighbour tests green; phpstan clean.
- T-133-13/14 done 2026-12-15: `CommentModerationListTest` 6 red then green; album titles in one `pluck` per page; phpstan clean.
- T-133-11/12 done 2026-12-15: `AlbumCommentUpdateTest` 7 + `AlbumCommentDeleteTest` 10 red then green; `CommentAuthorship::isAuthor` shared by the requests and `CommentResource`; D20 (admin moderation whatever the switches) added to the spec; log line TE-133-01 tested with `Log::spy()`.
- T-133-09/10 done 2026-12-15: `AlbumCommentStoreTest` 14 red then green; named limiter `comments-guest` (`Limit::none()` for logged-in users); request property `comment_content` (`$content` clashes with Symfony's `Request`); phpstan clean.
- T-133-05/06 done 2026-12-15: `AlbumCommentsSwitchTest` 6 red (403 case already held) then 7 green; turning on needs Pro and `comments_enabled` (spec FR-133-03 updated); AlbumUpdateTest, UpdateAlbumDateScrubberTest, AlbumUpdateFocusTest green; phpstan clean.
