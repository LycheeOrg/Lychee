# Feature 125 Tasks – MCP Server

_Status: Complete_  
_Last updated: 2026-11-30_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – `may_use_mcp` right, backend
- [x] T-125-01 – Failing tests for `may_use_mcp` (FR-125-04, FR-125-05, S-125-20).  
  _Intent:_ create/edit/list user tests expect `may_use_mcp` in requests and `UserManagementResource` (true for admins); `CreateUserCommandTest` expects `--may-use-mcp`.  
  _Verification commands:_ `php artisan test --filter='CreateUserTest|EditUserTest|UserRightsManagementTest|CreateUserCommandTest'` (red).
- [x] T-125-02 – Implement the right (FR-125-04, FR-125-05, S-125-20).  
  _Intent:_ migration, `User`, `UserFactory`, `RequestAttribute`, `AddUserRequest`, `SetUserSettingsRequest`, `Create`, `Save`, `UserManagementController`, `UserManagementResource`, `CreateUser` command.  
  _Verification commands:_ same filter (green); migration up/down on the SQLite test DB; `make phpstan`.

### I2 – Endpoint skeleton
- [x] T-125-03 – Failing HTTP tests `McpEndpointTest` (FR-125-01 … 04, FR-125-11, S-125-01 … 04).  
  _Intent:_ 501 flag off; 401 + `WWW-Authenticate` without token; 403 without right; `initialize` and `tools/list` OK with right and for admin; `GET /mcp` 405.  
  _Verification commands:_ `php artisan test --filter=McpEndpointTest` (red).
- [x] T-125-04 – Install `laravel/mcp`, flag, middleware group, `McpAccess`, route, `LycheeServer` (FR-125-01 … 04, FR-125-11).  
  _Verification commands:_ `php artisan test --filter=McpEndpointTest`; `make phpstan`.

### I3 – Request bridge and base tool
- [x] T-125-05 – Failing unit tests `RequestBridgeTest`, `BaseToolTest` (NFR-125-01, FR-125-10, S-125-18).  
  _Verification commands:_ `php artisan test --filter='RequestBridgeTest|BaseToolTest'` (red).
- [x] T-125-06 – Implement `RequestBridge`, `BaseTool`, result and pagination helpers (NFR-125-01, NFR-125-02, FR-125-10).  
  _Verification commands:_ same filter (green); `make phpstan`.

### I4 – Album read tools
- [x] T-125-07 – Failing tests `McpAlbumToolsTest` (FR-125-06, S-125-06, S-125-07).  
- [x] T-125-08 – Implement `ListAlbumsTool`, `GetAlbumTool`, summary mappers (FR-125-06, NFR-125-02).  
  _Verification commands:_ `php artisan test --filter=McpAlbumToolsTest`; `make phpstan`.

### I5 – Search, photo, tags, people tools
- [x] T-125-09 – Tests then `SearchTool`, `GetPhotoTool`, `ListTagsTool`, `ListPeopleTool` (FR-125-06, FR-125-09, S-125-05, S-125-08, S-125-09, S-125-11).  
  _Verification commands:_ `php artisan test --filter='McpSearchToolTest|McpPhotoReadToolsTest|McpTagPeopleToolsTest'`; `make phpstan`.

### I6 – Photo image tool
- [x] T-125-10 – Tests then `GetPhotoImageTool` (FR-125-07, S-125-10).  
  _Verification commands:_ `php artisan test --filter=McpPhotoImageToolTest`; `make phpstan`.

### I7 – Extract photo actions
- [x] T-125-11 – Baseline: run the Photo Feature_v2 tests for rename, tags, highlight, rating (S-125-21).  
  _Verification commands:_ `php artisan test --filter='PhotoRenameTest|PhotoTagsTest|PhotoHighlightTest|RatingTest'` (adjust to the actual class names).
- [x] T-125-12 – Move logic into `Rename`, `SetTags`, `SetHighlighted`, `Rate` actions; controller delegates (NFR-125-01, NFR-125-03, S-125-21).  
  _Verification commands:_ same filter (green); `make phpstan`.

### I8 – Photo write tools
- [x] T-125-13 – Failing tests `McpPhotoWriteToolsTest` (FR-125-08, S-125-12 … 15).  
- [x] T-125-14 – Implement rename, description (+ `SetDescription` action), tags, rating (`shouldRegister`), highlight tools (FR-125-08, FR-125-09, S-125-05).  
  _Verification commands:_ `php artisan test --filter=McpPhotoWriteToolsTest`; `make phpstan`.

### I9 – Album write tools
- [x] T-125-15 – Tests then `CreateAlbumTool`, `MovePhotosTool`, `CopyPhotosTool` (FR-125-08, S-125-16, S-125-17).  
  _Verification commands:_ `php artisan test --filter=McpAlbumWriteToolsTest`; `make phpstan`.

### I10 – Frontend
- [x] T-125-16 – Test then `UserResource::mcp_url`, `typescript:transform` (FR-125-13, S-125-19).  
  _Verification commands:_ `php artisan test --filter=McpUserResourceTest`; `make phpstan`.
- [x] T-125-17 – v7/v8 admin user forms and lists, `user-management-service.ts` (FR-125-05, S-125-20).  
  _Verification commands:_ `vp check --fix <changed paths>`; `vp run typecheck`.
- [x] T-125-18 – v8 `ApiToken.vue` MCP section with snippet composable + Vitest; strings in all locales (FR-125-12).  
  _Verification commands:_ `vp test <spec>`; `vp check --fix <changed paths>`; `vp run typecheck`; `php artisan test --filter=LangTest`.

### I11 – Docs and drift gate
- [x] T-125-19 – Knowledge map, roadmap, `.env.example`, drift gate report, commit preparation.  
  _Verification commands:_ full quality gate on changed files.

### I12 – Follow-up (owner, 2026-11-30)
- [x] T-125-20 – Move the MCP tests to a standalone `Mcp` suite (`tests/Mcp/`, `Base/BaseMcpTest`), add it to `phpunit.xml`, `phpunit.ci.xml`, the CI matrix (media tools skipped) and `codecov.yml` (`after_n_builds` 11); `McpUserResourceTest` moves to `Feature_v2/User`.  
  _Verification commands:_ `vendor/bin/phpunit --list-tests --testsuite Mcp` (63 tests), `php artisan test --filter='Tests\\Mcp\\|McpUserResourceTest'` (68 green).
- [x] T-125-21 – Failing tests for the v3 read tools (FR-125-01, FR-125-06, FR-125-13, NFR-125-02, S-125-01, S-125-06 … 08, S-125-19).  
  _Intent:_ `McpEndpointTest` 501 with v8 off; `McpUserResourceTest` `mcp_url` null with v8 off; `McpAlbumToolsTest` `is_own`, tag albums, album paging, buckets, `bucket_id`, `photos_truncated`; `McpSearchToolTest` `album_id` on photos, `photos_truncated`.  
  _Verification commands:_ `php artisan test --filter='McpAlbumToolsTest|McpSearchToolTest|McpEndpointTest|McpUserResourceTest'` (red).
- [x] T-125-22 – Read tools on the v3 requests and controllers (FR-125-01, FR-125-06, FR-125-13, NFR-125-01, NFR-125-02).  
  _Intent:_ `feature:v8` on the `mcp` group; `UserResource::mcp_url` needs v8; `ListAlbumsTool`, `GetAlbumTool`, `SearchTool` on the v3 requests; `Present` from the v3 resources; `Paging::run` removed; server instructions; `.env.example`.  
  _Verification commands:_ same filter (green), all `Tests\\Mcp\\` tests, `make phpstan`, php-cs-fixer on the changed files.
- [x] T-125-23 – Docs: knowledge map, roadmap, drift gate, commit preparation.

### I13 – PR review follow-up (2026-12-03)
- [x] T-125-24 – Failing tests then fixes for the PR #5048 review (FR-125-07, DO-125-01, S-125-08, S-125-10, S-125-17).  
  _Intent:_ `get_photo_image` skips a size whose file is not on disk; `search` refuses a tag or person `album_id` (the v3 search would ignore it); `copy_photos` requires `album_id` (a copy to the root copies nothing).  
  _Verification commands:_ `php artisan test --filter='McpPhotoImageToolTest|McpSearchToolTest|McpAlbumWriteToolsTest|GetPhotoImagePickTest'` (red, then green); `make phpstan`; php-cs-fixer on the changed files.

### I14 – Live server check follow-up (2026-12-03)
- [x] T-125-25 – Failing tests then fixes found by checking `https://lychee.test/mcp` (DO-125-01).  
  _Intent:_ `get_photo` gave `exif.iso` `"ISO "` for a photo with no ISO (the formatter keeps the bare label), now `null`; write tools state `destructiveHint` (false only for the additive `create_album` and `copy_photos`) and `set_photo_tags` and `move_photos` gain `idempotentHint`.  
  _Verification commands:_ `php artisan test --filter=McpPhotoReadToolsTest` and `--filter=McpEndpointTest` (red, then green); `McpPhotoWriteToolsTest`, `McpAlbumWriteToolsTest`, `BaseToolTest` green; `make phpstan`; `vendor/bin/php-cs-fixer fix`.

## Notes / TODOs
- `PhotoEditTest::testEditPhotoAuthorizedOwner` and `…OwnerNullTakenDate` fail locally on a clean tree (timezone), not caused by this feature.
- Plan names that changed during implementation: `LycheeTool` → `BaseTool` (PHPStan `PrefixAbstractClassRule`), test base `McpTestCase` (now `Tests\Mcp\Base\BaseMcpTest`), extra test classes `McpUserResourceTest`, `GetPhotoImagePickTest`; no `Rate` wrapper, the embed dispatch moved into `Rating`.
