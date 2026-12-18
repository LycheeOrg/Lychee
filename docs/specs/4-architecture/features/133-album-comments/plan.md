# Feature Plan 133 – Album Comments

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Complete (#5132 merged 2026-12-18, owner closed the feature 2026-12-18; Q-133-14 still open)  
_Last updated:_ 2026-12-18

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

People with access to a regular album where comments are on discuss it, and each of its photos, from a left panel in the v8 album and photo views; admins clear spam in bulk. Success: every FR-133-* has a green test; the quality gate (php-cs-fixer, phpstan, scoped PHP tests, `vp check`, typecheck, Vitest) passes; a browser pass on Pro and free confirms the panel, the photo view and both bulk-delete places.

## Scope Alignment

- **In scope:** FR-133-01 … 14, NFR-133-01 … 07, D1 … D19, ADR-133-01.
- **Out of scope:** N1 … N8 (v7, MCP, notifications, threads, pre-moderation, exports, album-owner moderation, admin edits).

## Dependencies & Interfaces

- Edition: `LycheeVerify` (`support:pro` middleware, `VerifyInterface::is_pro()`), `Tests\Traits\RequirePro`.
- Album access: `AlbumPolicy::canAccess`, `AlbumFactory::findAbstractAlbumForAccessCheckOrFail`, `BasePolicy::before` (admins).
- Settings: `BaseConfigMigration`, `ConfigIntegrity::PRO_FIELDS`, `SettingsController::V8_CONFIGS`, `InitConfig`.
- Album update: `UpdateAlbumRequest`, `AlbumController::updateAlbum`, `EditableBaseAlbumResource`, v8 `AlbumProperties.vue`.
- Photo links: `App\Actions\Photo\Trash` (`fromAlbum`, `everywhere`), `MoveOrDuplicate`, `App\Actions\Album\Merge`; `PurgeTrash` removes photo rows (FK `SET NULL`).
- Types: `spatie/laravel-typescript-transformer` (`php artisan typescript:transform` → `resources/js/lychee.d.ts`).
- v8: `useTogglablesStateStore` (`isNavOpen`), `AlbumNavPanel.vue`, `AlbumPanel.vue`, `PhotoPanel.vue`, `Dock.vue`, `views/admin/Moderation.vue`, `services/*`.
- No new library.

## Assumptions & Risks

- **Assumptions:** SQLite tests enforce foreign keys (`config/database.php` `foreign_key_constraints`), so cascades and `SET NULL` are testable, except where the code turns the checks off: the album delete (`AlbumsToBeDeletedDTO::executeDelete`) disables them, which on MySQL/MariaDB also disables the cascade, while SQLite ignores the pragma inside the transaction. That path deletes the comments explicitly, and only the MariaDB CI job can catch a miss there. Shared Feature_v2 fixtures roll back per test; the new table starts empty.
- **Risks / Mitigations:**
  - The left column already holds the album tree: one state in `useTogglablesStateStore` for both (D16), tested in Vitest before the components change.
  - Reference clearing on every path a photo leaves an album: one service called from the three paths (`Trash`, `MoveOrDuplicate`, `Merge`), each covered by a red test first; one query per album touched (NFR-133-07).
  - Guest throttling must not hit logged-in writers: a named rate limiter that returns `Limit::none()` for logged-in users (D18), tested both ways.
  - Translations: 24 locales; English first, the other locales in one pass at I13 (as Feature 132 did), `LangTest` green.
  - Dev MySQL migrations: run `php artisan migrate` on the dev DB at I1 only after `migrate:status` shows no other feature's migration pending (else ask the owner first).

## Implementation Drift Gate

Run after T-133-* are all checked: map each FR/NFR/S to classes and tests in a table appended below, rerun the quality gate, log divergences in open-questions.md. Commands: `vendor/bin/php-cs-fixer fix`, `make phpstan`, `php artisan test --filter='AlbumComment|CommentModeration|CommentReference|CommentRights'`, `vp check --fix <changed files>`, `vp run typecheck`, `vp test <comment tests>`.

### Drift gate report (2026-12-15)

All T-133-* tasks checked. Quality gate rerun: php-cs-fixer (0 fixes left), `make phpstan` clean, Feature 133 PHP classes 82 green on PHP 8.6 and 8.4, touched neighbours 126 green on 8.4, `vp run typecheck`, `vp check --fix` on changed files (EmbedCodeDialog untouched), Vitest 819 green, `LangTest` and `ConfigTranslationKeysTest` green.

| Spec item | Code | Tests |
|-----------|------|-------|
| FR-133-01 edition | `support:pro` on routes, `AlbumPolicy::takesComments()` | `CommentRightsTest::testWithoutProNobody`, `testWithoutProIsRefused` in List, Store, Update, Delete, ModerationList; `AlbumCommentsSwitchTest::testWithoutProCommentsCannotBeTurnedOn` |
| FR-133-02 settings | migration `2026_12_15_000003`, `ConfigIntegrity::PRO_FIELDS`, `SettingsController` lists | `CommentRightsTest` (instance switch, guest setting), `ConfigTranslationKeysTest` |
| FR-133-03 album switch | `UpdateAlbumRequest`, `AlbumController`, `EditableBaseAlbumResource`, `AlbumProperties.vue` | `AlbumCommentsSwitchTest` (7), `AlbumProperties.test.ts` (3) |
| FR-133-04 album kinds | `takesComments()`, `exists:albums` rules | `CommentRightsTest` tag / smart / root, 422 cases in List and Store |
| FR-133-05 write | `StoreCommentRequest`, `comments-guest` limiter | `AlbumCommentStoreTest` (14) |
| FR-133-06 reference | `exists:photo_album` rule, `CommentReferences` hooks, FK set null | `AlbumCommentStoreTest`, `CommentReferenceLifecycleTest` (9) |
| FR-133-07 read | `GetAlbumCommentsRequest`, `AlbumCommentController::index` | `AlbumCommentListTest` (13), `useComments.test.ts` |
| FR-133-08 album panel | `AlbumCommentColumn`, `CommentPanel`, header button, store left column | `CommentPanel.test.ts`, `leftColumn.test.ts`; layout in the browser pass |
| FR-133-09 photo view | `PhotoCommentDrawer`, photo-header button | `CommentPanel.test.ts` photo case, `useComments.test.ts`, `PhotoHeader.test.ts`; layout in the browser pass |
| FR-133-10 delete | `DeleteCommentsRequest`, `destroy` | `AlbumCommentDeleteTest` (10), `CommentPanel.test.ts` |
| FR-133-11 rights | `AlbumRightsResource`, `InitConfig` | `CommentRightsTest::testAlbumHeadCarriesTheRights`, `testInitConfigTellsWhetherCommentsAreOn` |
| FR-133-12 bulk | `CommentModerationController`, `CommentModerationTab`, panel selection | `CommentModerationListTest` (6), `CommentModerationTab.test.ts` (4), `shiftRangeSelection.test.ts` (6), panel selection (2) |
| FR-133-13 edit | `UpdateCommentRequest`, `update` | `AlbumCommentUpdateTest` (7), `CommentPanel.test.ts` |
| FR-133-14 reply | `CommentItem` reply, `CommentComposer` chip | `CommentPanel.test.ts` (2), `AlbumCommentStoreTest` photo case |
| NFR-133-01 | eager `user`, id cursor | `AlbumCommentListTest::testQueryCountDoesNotGrowWithComments` |
| NFR-133-02 | text interpolation only | `CommentPanel.test.ts` HTML case, `AlbumCommentStoreTest::testContentLimits` |
| NFR-133-03 | one `whereIn` delete in a transaction | `AlbumCommentDeleteTest::testFiveHundredAtOnce` |
| NFR-133-04 | aria labels, `useFocusReturn` | `useFocusReturn.test.ts`; keyboard pass in the browser |
| NFR-133-05 | `lang/*/comments.php`, settings and gallery keys in 24 locales | `LangTest` |
| NFR-133-06 | `CommentResource::authorName()` | `AlbumCommentListTest::testAuthorNames`, `CommentPanel.test.ts` |
| NFR-133-07 | `CommentReferences` (chunked updates) | `CommentReferenceLifecycleTest::testClearingDoesNotGrowWithComments` |

Findings:
- Low, fixed in place: UI-133-08 drew an album drop-down; the tab filters by clicking an album title (spec FR-133-12 and mock-up updated). NFR-133-04 focus handling was missing at first; added (`useFocusReturn`, test first).
- Low, added during implementation and recorded in the spec: D20 (admin moderation whatever the switches); turning the album switch on needs Pro and `comments_enabled` (FR-133-03).
- Not covered by an automated test: the one-line tile-width change in `albumTileWidth.ts`, the wrappers' layout (column, slide-over, drawer side in RTL), and Shift+Space on the selection buttons (relies on the browser carrying the modifier on keyboard clicks). Left to the browser pass.
- Process note: the three `AlbumProperties.test.ts` cases were written after the switch, not red first.
- Local-only noise, not this feature: `ScrubberLabelFormatsSettingsTest` free-instance cases (licence key in this checkout); one upload test in `CullingLinkingTest` failed once in a combined 8.4 run and passed on rerun (known `www-data` upload-folder flake).
- Left: browser pass (Pro and free, guest comments on and off, RTL locale, narrow screen); commit.

## Increment Map

1. **I1 – Schema, settings, model** (FR-133-02, FR-133-03 storage, DO-133-01, DO-133-05, DO-133-07)
   - _Steps:_ no migration test (owner convention, 2026-11-06): migrations `2026_12_15_000001_create_album_comments_table`, `000002_add_is_comments_enabled_to_base_albums`, `000003_add_comment_configs`; `ConfigIntegrity::PRO_FIELDS`, `SettingsController::V8_CONFIGS`; model `AlbumComment` (relations album, photo, user; casts), factory; `BaseAlbumImpl` attribute, default and cast; settings descriptions translated keys (English).
   - _Commands:_ `php artisan migrate` (dev DB), `php artisan migrate:status`, `make phpstan`.
   - _Exit:_ dev DB migrated and the schema read back; the settings and column are exercised by the I2 … I8 tests.
2. **I2 – Policy and rights** (FR-133-01, FR-133-04, FR-133-11, ADR-133-01)
   - _Steps:_ `CommentRightsTest` red: free edition, Pro with each switch off, smart / tag / person / root / Unsorted, guest with and without `comments_guest_enabled`, logged-in without access, admin. Then `AlbumPolicy::CAN_READ_COMMENTS`, `CAN_COMMENT` over one pure helper `takesComments(AbstractAlbum)`; `AlbumRightsResource::$can_read_comments`, `$can_comment`; `InitConfig::$is_comments_enabled` (Pro and `comments_enabled`).
   - _Commands:_ `php artisan test --filter=CommentRightsTest`.
3. **I3 – Album switch** (FR-133-03, UI-133-06 server side)
   - _Steps:_ `AlbumCommentsSwitchTest` red (editor sets it, non-editor 403, free edition 422 through `BooleanRequireSupportRule`, absent field leaves it unchanged, resource returns it); `RequestAttribute::ALBUM_COMMENTS_ENABLED`, `UpdateAlbumRequest`, `AlbumController::updateAlbum`, `EditableBaseAlbumResource`.
   - _Commands:_ `php artisan test --filter=AlbumCommentsSwitchTest`.
4. **I4 – Read endpoint** (FR-133-07, API-133-01, DO-133-02, NFR-133-01, NFR-133-06)
   - _Steps:_ `AlbumCommentListTest` red (order, cursor pages of 50, `photo_id`, `has_photo`, 403 / 422, guest vs user `author_name`, `can_edit` / `can_delete`, fixed query count); `GetAlbumCommentsRequest`, `AlbumCommentController::index`, `CommentResource`, `CommentPageResource`; route in `api_v3.php` with `support:pro`.
   - _Commands:_ `php artisan test --filter=AlbumCommentListTest`.
5. **I5 – Write endpoint** (FR-133-05, FR-133-06 validation, FR-133-14 server side, API-133-02, DO-133-03)
   - _Steps:_ `AlbumCommentStoreTest` red (logged-in writes with and without photo; photo not in album 422; content limits; guest name required for guests, refused for users; guest setting off 401/403; 6th guest post 429, logged-in not throttled); `StoreCommentRequest`, controller `store`, named limiter `comments-guest` in `RouteServiceProvider`; route in `api_v2.php`.
   - _Commands:_ `php artisan test --filter=AlbumCommentStoreTest`.
6. **I6 – Edit and delete** (FR-133-10, FR-133-13, API-133-03, API-133-05, DO-133-04, DO-133-06, TE-133-01, NFR-133-03)
   - _Steps:_ `AlbumCommentUpdateTest`, `AlbumCommentDeleteTest` red (author edits, admin / owner / other 403, `edited_at`; author deletes own, admin any, mixed ids 403 nothing deleted, 0 / 501 / duplicate ids 422, 500 in one call, guest comments only by admins); requests, controller `update` / `destroy`, one `whereIn` delete in a transaction, log line.
   - _Commands:_ `php artisan test --filter='AlbumCommentUpdateTest|AlbumCommentDeleteTest'`.
7. **I7 – Admin listing** (FR-133-12 server side, API-133-04)
   - _Steps:_ `CommentModerationListTest` red (admin only, newest first, 100 per page, `album_id` filter, `album_title`); `ListCommentsRequest`, `CommentModerationController::index`, route in `api_v3.php`.
   - _Commands:_ `php artisan test --filter=CommentModerationListTest`.
8. **I8 – Reference lifecycle** (FR-133-06, D9, D19, NFR-133-07, S-133-16 … 18, S-133-31)
   - _Steps:_ `CommentReferenceLifecycleTest` red (photo removed from album, deleted everywhere, moved out, copied (kept), moved within the same album (kept), album merged (comments moved), album deleted, user deleted, photo purged); service `App\Actions\Comment\CommentReferences` (`clearForLinks`, `clearForPhotos`, `moveAlbums`), called from `Trash::fromAlbum`, `Trash::everywhere`, `MoveOrDuplicate::do`, `Merge`.
   - _Commands:_ `php artisan test --filter=CommentReferenceLifecycleTest`, then the neighbours `--filter='PhotoDelete|Trash|MoveOrDuplicate|Merge'`.
9. **I9 – Types and services** (contracts)
   - _Steps:_ `php artisan typescript:transform`; `resources/js/services/comment-service.ts` (list, store, update, delete, moderation list); `album-service.ts` field.
   - _Commands:_ `vp run typecheck`.
10. **I10 – v8 panel in the album view** (FR-133-08, FR-133-14 UI, D5, D7, D16, D17, UI-133-01, UI-133-02, UI-133-04, UI-133-09, UI-133-10)
    - _Steps:_ Vitest first: left-column state (`useTogglablesStateStore`: tree ⇄ comments, restore, D16), list order and "Show older", writing-box limits, HTML shown as text, reply chip. Then `v8/stores`/composable `useAlbumComments`, components `comments/CommentPanel.vue`, `CommentItem.vue`, `CommentComposer.vue`; `AlbumNavPanel.vue` shares the column; album-header button.
    - _Commands:_ `vp test <files>`, `vp run typecheck`, `vp check --fix <changed files>`.
11. **I11 – Edit, delete, toggle in the panel** (FR-133-10, FR-133-13 UI, D17, UI-133-05)
    - _Steps:_ Vitest first (edit mode, delete confirm, toggle reloads with `has_photo`); then the actions in `CommentItem.vue` and the header toggle.
12. **I12 – Photo view** (FR-133-09, D7, D8, UI-133-03)
    - _Steps:_ Vitest first (list reloads on photo change, writes carry `photo_id`); dock button, panel on the start side of `PhotoPanel.vue`.
13. **I13 – Bulk deletion and translations** (FR-133-12, D15, UI-133-07, UI-133-08, NFR-133-04, NFR-133-05)
    - _Steps:_ Vitest first for `v8/utils/shiftRangeSelection.ts` (click, Shift range both directions, cap 500); panel selection mode (admins); Moderation "Comments" tab; album edit drawer toggle (`AlbumProperties.vue`); English strings, then the other 23 locales; `LangTest`.
    - _Commands:_ `vp test`, `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`.
14. **I14 – Docs and drift gate**
    - _Steps:_ knowledge map, roadmap, drift-gate report here, session file; browser pass (Pro and free, guest on and off) left to the owner if not run.
15. **I15 – Shared writes and chat bubbles** (R10, R11, D21, D22, DO-133-02, S-133-32, S-133-33)
    - _Steps:_ PHP test first: `is_own` in `AlbumCommentListTest` (author true, other user, admin and guest readers false); `CommentResource::$is_own`, `typescript:transform`. Vitest first: two `useComments` of one album share a sent, edited and deleted comment within their scopes; `CommentPanel` places own comments on the end side. Then the change channel in `useComments.ts` and the bubble layout in `CommentItem.vue`.
    - _Commands:_ `php artisan test --filter=AlbumCommentListTest`, `make phpstan`, `vp test <files>`, `vp run typecheck`, `vp check --fix <changed files>`.

16. **I16 – Album switch Default / On / Off** (R12, Q-133-12 B, FR-133-02, FR-133-03, FR-133-11, D10, DO-133-05, DO-133-07, UI-133-06, S-133-34, S-133-35)
    - _Steps:_ migrations 2026_12_15_000002 (nullable, default `NULL`) and 000003 (`comments_default`, order 31, guests 32) edited in place: the dev MySQL database has not run them; the SQLite test database is recreated (AGENTS.md procedure). Tests first: `CommentRightsTest` (Default follows `comments_default`, On and Off override it, `comments_enabled` off wins), `AlbumCommentsSwitchTest` (Default stored as `NULL`, On refused without Pro or the instance switch, Default and Off accepted), `UpdateAlbumRequestTest` rules, v8 `AlbumProperties.test.ts` (select). Then `AlbumPolicy::takesComments`, `UpdateAlbumRequest` (`nullable`, `_provided`), `AlbumController`, `BaseAlbumImpl` default `null`, `EditableBaseAlbumResource` `?bool`, `ConfigIntegrity`, the two `SettingsController` lists, `all_settings.php` in every locale, `AlbumProperties.vue` select (shared Default / Enabled / Disabled helpers with the date scrubber), `album-service.ts`.
    - _Commands:_ `php artisan test --filter='CommentRightsTest|AlbumCommentsSwitchTest|UpdateAlbumRequestTest|ConfigTranslationKeysTest|LangTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp test resources/js/tests/v8/components/forms/album`, `vp run typecheck`, `vp check --fix <changed files>`.

17. **I17 – Guest comments per album** (R16, Q-133-13 A, FR-133-02, FR-133-03, FR-133-05, FR-133-07, FR-133-11, DO-133-05, DO-133-07, UI-133-06, S-133-38, S-133-39)
    - _Steps:_ migrations 2026_12_15_000002 (`is_guest_comments_enabled` nullable, default `NULL`) and 000003 (`comments_guest_default`, order 33, requires `comments_guest_enabled`) edited in place; the SQLite test database is recreated (AGENTS.md procedure; the dev app runs on MySQL, where these migrations are still pending). Tests first: `CommentRightsTest` (guests: Default follows `comments_guest_default`, On and Off override it, `comments_guest_enabled` off wins, logged-in users unaffected), existing guest tests given `comments_guest_default`, `AlbumCommentsSwitchTest` and `UpdateAlbumRequestTest` (guest field), v8 `AlbumProperties.test.ts` (guest select). Then `AlbumPolicy::mayJoinComments`, `UpdateAlbumRequest`, `AlbumController`, `BaseAlbumImpl`, `EditableBaseAlbumResource`, `InitConfig::$is_guest_comments_enabled`, `ConfigIntegrity`, both `SettingsController` lists, `all_settings.php` and `gallery.php` in every locale, `AlbumProperties.vue`, `album-service.ts`, `lychee.d.ts`.
    - _Commands:_ `php artisan test --filter='Comment|AlbumUpdate|UpdateAlbumRequest|ConfigTranslationKeys|LangTest|InitConfig'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp test resources/js/tests/v8/components/forms/album`, `vp run typecheck`, `vp check --fix <changed files>`.

18. **I18 – PR #5132 review fixes** (FR-133-06, FR-133-07, FR-133-08, FR-133-09, FR-133-10, FR-133-12, D11, D12, D19, D21, NFR-133-03)
    - _Steps:_ tests first for each finding kept, then: `RandomIDRule` refuses non-strings (422, not 500); `DeleteCommentsRequest` checks the 500 limit before any per-id rule and looks the ids up in one query; `AlbumComment` stores its times in UTC (`UTCBasedTimes`); `Photo::performDeleteOnModel` clears comment references; `Merge` moves the origins' comments again just before deleting them; `MoveOrDuplicate` clears references after the new links; `AlbumCommentController::store` holds the photo link under a shared lock while writing. v8: the `c` key joins the album view's one `definePanelShortcuts`; the wheel guard covers `#lychee_comments_container`; the dock shows for comment readers; the help builds its rows reactively; the narrow-screen slide-over opens on the start side; the tree opener steps aside only for comments that show (`areCommentsShown`); `useComments` applies its own writes through the scope, loads one older page at a time and replays writes over pages that arrive late; `CommentPanel` keeps a draft typed during a send, closes only its own editor, drops deleted comments from the selection; the Moderation tab reloads page 1 after a delete and clears its rows when the filter changes.
    - _Commands:_ `php artisan test --filter='RandomIDRuleTest|AlbumCommentStoreTest|AlbumCommentDeleteTest|CommentReferenceLifecycleTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

19. **I19 – The author's 10 minutes** (R17, D23, FR-133-10, FR-133-11, FR-133-13, DO-133-02, S-133-40)
    - _Steps:_ tests first: update and delete at 9 and 11 minutes after posting (`travel`), admins deleting later, the list's flags and `changeable_until`; v8 actions going away when the 10 minutes end (fake timers), admins keeping delete. Then `CommentAuthorship::CHANGE_MINUTES`, `mayChange` and `changeableUntil`, used by `UpdateCommentRequest`, `DeleteCommentsRequest` (loads `created_at`) and `CommentResource`; `typescript:transform`; `CommentItem` hides the author actions at `changeable_until`.
    - _Commands:_ `php artisan test --filter='AlbumCommentUpdateTest|AlbumCommentDeleteTest|AlbumCommentListTest|CommentModerationListTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

20. **I20 – PR #5132 review fixes, second round** (FR-133-11, FR-133-12, D20, D21, D23)
    - _Steps:_ tests first for each finding kept, then: `CommentResource::fromModel` takes `$may_comment` (`CAN_COMMENT` on the comment's album), the author's `can_edit` and `can_delete` need it; the admin listing loads its albums (lean, as `findAbstractAlbumForAccessCheckOrFail`) for the gate and the titles. v8: `CommentModerationTab` resets `page` and `lastPage` when rows are deleted, keeps selected only listed rows (`keepListed`), shows a failed page 1 with a "Retry" (`comments.retry`, every locale); `CommentPanel` reads the selection after the confirmation and scrolls after a send only while the list it was sent from shows.
    - _Commands:_ `php artisan test --filter='LangTest|ConfigTranslationKeysTest|Comment'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

21. **I21 – The 10 minutes on the browser's clock, field help on touch** (Q-133-15 A, Q-133-16 A, D23, FR-133-11, DO-133-02, UI-133-06)
    - _Steps:_ tests first: `AlbumCommentListTest` (`changeable_seconds` counts down, 0 when over, `null` on other people's comments); then `CommentAuthorship::secondsLeft`, `CommentResource::$changeable_seconds`, `typescript:transform`. v8 tests first (`received` in `comments.test.ts`, `useAuthorTime` on local deadlines, `CommentPanel` with a browser clock 10 minutes ahead), then `utils/comments.ts` (`Comment` with a local `changeable_until`, `received`), `useComments` (converts on arrival), `useAuthorTime`, `CommentItem`. `FieldHelp.test.ts` first, then `FieldHelp.vue` on `UPopover` `mode="hover"` with `enable-touch`.
    - _Commands:_ `php artisan test --filter='AlbumCommentListTest|CommentModerationListTest|AlbumCommentStoreTest|AlbumCommentUpdateTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`, `php artisan typescript:transform`, `vp test run resources/js/tests/v8`, `vp run typecheck`, `vp check --fix <changed files>`.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-133-01, 02, 03 | I4, I5, I10, I12 / T-133-07 … 10, T-133-19 … 25 | `AlbumCommentStoreTest`, `AlbumCommentListTest`, Vitest |
| S-133-04, 05, 28 | I2, I5 / T-133-03, T-133-09 | guest setting, throttle |
| S-133-38, 39 | I17 / T-133-41 … 45 | `CommentRightsTest`, `AlbumCommentsSwitchTest`, v8 `AlbumProperties.test.ts` |
| S-133-40 | I19 / T-133-50, 51 | `AlbumCommentUpdateTest`, `AlbumCommentDeleteTest`, `AlbumCommentListTest`, v8 `CommentPanel.test.ts` |
| S-133-06, 07, 08, 23 | I2, I3 / T-133-03 … 06 | `CommentRightsTest`, `AlbumCommentsSwitchTest` |
| S-133-09, 10, 11 | I4, I5, I10 / T-133-07, T-133-09, T-133-19 | validation, text rendering |
| S-133-12, 13, 14, 25 | I6 / T-133-11, T-133-12 | `AlbumCommentDeleteTest` |
| S-133-24 | I6 / T-133-11 | `AlbumCommentUpdateTest` |
| S-133-15, 29 | I13 / T-133-26 … 28 | Shift range |
| S-133-16, 17, 18, 31 | I8 / T-133-15, T-133-16 | `CommentReferenceLifecycleTest` |
| S-133-19, 20, 21, 30 | I10, I12 / T-133-19, T-133-24 | left-column state |
| S-133-22, 26 | I4, I11 / T-133-07, T-133-22 | paging, toggle |
| S-133-27 | I5, I10 / T-133-09, T-133-19 | reply carries the photo |

## Analysis Gate

Run 2026-12-15 by the agent, before implementation.

1. Specification completeness — **pass**: goals, FR-133-01 … 14, NFR-133-01 … 07, mock-ups UI-133-01 … 08; Q-133-01 … 11 folded into normative sections.
2. Open questions — **pass**: none open; ADR-133-01 written for the rights model (Q-133-02, 03).
3. Plan alignment — **pass**: plan links spec and tasks; dependencies match the spec wording.
4. Tasks coverage — **pass**: every FR maps to a task (table in tasks.md notes); each increment starts with red tests for success, validation and failure branches; increments ≤ 90 minutes (I10 split into I10/I11/I12).
5. Working agreements — **pass**: spec-first, no new dependency, helpers (`takesComments`, `CommentReferences`, `shiftRangeSelection`) keep branching out of controllers; ADRs reviewed: ADR-133-01, ADR-129-02 (share grants, not extended), ADR-119-01 (trash, the photo row stays until purge: handled by the link hooks, not the FK alone).
6. Tooling readiness — **pass**: commands listed per increment and in the drift gate section.

## Exit Criteria

- All T-133-* checked; quality gate green (php-cs-fixer, phpstan, scoped PHP tests, `vp check` on changed files, typecheck, Vitest).
- `php artisan typescript:transform` rerun after the last resource change.
- Roadmap, knowledge map, ADR index updated; drift gate report appended.

## Follow-ups / Backlog

- Notifications of new comments (N3).
- MCP tools for comments (N1).
- Q-133-14: comments about a photo the reader cannot see (Feature 129 rejects, unvalidated uploads), waiting for the owner.
- A comment's photo outside the loaded grid (a later page, a tag or person filter): Open changes the URL but shows no photo, since `photoStore.load()` only searches the loaded photos. The fix belongs to the album loading (load the photo's page, clear the filter), not to comments.

## Intent Log

- 2026-12-15: owner request (R1 … R9), spec draft, Q-133-01 … 10; answers "A A (B?) A A (B + author delete/edit) C A A (A + toggle + reply)"; Q-133-03 reworded after the owner asked whether a grant is needed given Q-133-05, Q-133-11 logged; answers "A A". ADR-133-01, this plan, tasks, analysis gate. Code read for the plan: `AlbumPolicy`, `AlbumRightsResource`, `UpdateAlbumRequest` / `AlbumController` (date scrubber pattern), `Trash`, `MoveOrDuplicate`, `Merge`, `GetLightroomEditRequest` (v3 request pattern), `RequirePro`, `BaseApiWithDataTest` fixtures, `AlbumNavPanel.vue`, `Moderation.vue`, `Dock.vue`.
- 2026-12-17: MariaDB CI failed `CommentReferenceLifecycleTest::testAlbumDeletedDeletesItsComments` (comments survived the album delete). Cause: `executeDelete` runs with foreign key checks off, so the `album_id` cascade never fires on MySQL/MariaDB; PostgreSQL and SQLite still cascade. Fix: delete `album_comments` explicitly next to `tracks`; spec D9 and the assumptions above updated. Not reproducible locally (SQLite test DB).
- 2026-12-17: owner request R10 (a photo comment shows when going back to the album view), R11 (chat bubbles, right for own, left for others), R12 (album switch Default / On / Off). Cause of R10: `AlbumPanel` stays mounted under `PhotoPanel`, so the album column keeps the list it loaded. R10 and R11 are clear: D21, D22, I15. R12 changes whether `comments_enabled` stays an instance off switch: Q-133-12 logged, waiting. The dev MySQL database has not run the 2026_12_15 migrations (all pending), so migration 000002 can be edited in place once Q-133-12 is answered.
- 2026-12-17: owner answered Q-133-12 "A", then "B": `comments_enabled` stays the off switch, `comments_default` added, album Default / On / Off. Spec, ADR-133-01 and open-questions updated; I16 planned. Migrations edited in place (dev MySQL has not run them), SQLite test database recreated per AGENTS.md.
- 2026-12-17: owner request R13 … R15 (Escape leaves the comment box, `c` toggles comments, the album filter keeps comments without a photo) done as a small UI change without plan entries (committed 83ba46dcf). Owner asked about comment privacy, then R16 (guest comments per album); Q-133-13 logged, owner answered A: `comments_guest_default` and an album guest choice Default / On / Off. Spec, ADR-133-01 and open-questions updated; I17 planned (T-133-41 … 45).
- 2026-12-18: owner asked to check the PR #5132 review (CodeRabbit, 21 inline findings, 3 architecture notes, 2 outside the diff). Each was checked against the code. Kept and fixed as I18 (T-133-46 … 49), tests first. Logged: Q-133-14 (hidden photos). Left out, with reasons: the focus of a drawer that mounts already open (the user opened the photo, not the comments, so the focus stays on the photo); an author edit or delete in flight while the album is merged (a window of milliseconds, by an author who could write a moment before); the photo outside the loaded grid (backlog above). The Reply focus change (composer `focus()`) went in with the merge commit 3f5afcd4b.
- 2026-12-18: owner asked to put the photo of other people's comments after the bubble, where it no longer meets the tail (small UI change, D22 and the mockup updated, `CommentPanel.test.ts` red then green). Owner request R17: authors edit only during the 10 minutes after posting, and delete likewise unless admin. D14 (no time limit) reversed by D23, fixed at 10 minutes in the code; I19 planned (T-133-50, 51).
- 2026-12-18: owner asked to act on the open PR #5132 review threads (7). Kept and fixed as I20 (T-133-52, 53), tests first: the Moderation tab's pagination after a delete (reset at once, page-1 retry on failure) and its selection after the reload; the panel's selection read after the confirmation (pruning on removal was already in I18); the send scroll limited to the list it was sent from; `can_edit` and `can_delete` with `CAN_COMMENT` in the admin listing. Already fixed in I18: the wheel guard of the photo comments drawer. Logged: Q-133-15 (the browser's clock and the 10 minutes), Q-133-16 (field help on touch). The comments button moved from the dock to the photo header before this round (owner, small UI change, D11, FR-133-09, UI-133-03).
- 2026-12-18: owner answered Q-133-15 "A" and Q-133-16 "A". Spec D23, FR-133-11, DO-133-02, UI-133-06 updated; I21 planned (T-133-54 … 56). Q-133-16 A is built on the hover card of `UPopover` (`enable-touch`), which already opens on tap, hover and focus, instead of a click popover with hand-made hover handling.
