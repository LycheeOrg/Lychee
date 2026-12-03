# Feature Plan 125 – MCP Server

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Complete  
_Last updated:_ 2026-11-30

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An MCP client given `https://<lychee>/mcp` and a user's API token lists, searches and reads the library, looks at photos and edits photo metadata and placement, with exactly the rights that user has on the REST API. Success: S-125-01 … 21 covered by green tests, no REST behaviour change (S-125-21), quality gate green.

## Scope Alignment
- **In scope:** `laravel/mcp` install, `features.mcp`, `/mcp` route and middleware, `may_use_mcp` right (backend, CLI, v7 and v8 admin UI), request bridge, 15 tools (DO-125-01), action extraction from `PhotoController`, `UserResource::mcp_url`, v8 API token dialog section, translations, docs.
- **Out of scope:** OAuth, stdio transport, destructive tools, password unlock, rate limiting, v7 profile changes (spec Non-Goals).

## Dependencies & Interfaces
- **New dependency (approved by the owner on 2026-11-30 through Q-125-01 option A):** `laravel/mcp` ^1.3 (pulls `symfony/yaml`; `illuminate/json-schema` comes with `laravel/framework`). Rationale: official Laravel package, Laravel 13 support, Streamable HTTP, tool primitives and test helpers (ADR-125-01).
- `SessionOrTokenGuard` (bearer token), `FeatureEnabled` middleware, `BaseApiRequest::validateResolved()`.
- Requests reused: `RenamePhotoRequest`, `SetPhotosTagsRequest`, `SetPhotoRatingRequest`, `SetPhotosHighlightedRequest`, `AddAlbumRequest`, `MovePhotosRequest`, `CopyPhotosRequest`, `GetPhotoAlbumsRequest`, `ListTagRequest`, `GetPeopleListRequest`; since I12 the v3 listing requests `GetAlbumCategoryRequest`, `GetScopedAlbumsRequest`, `GetAlbumChildrenDataRequest`, `GetPhotoBucketsRequest`, `GetPhotoRatiosRequest`, `GetSearchV3Request` (they replace `GetSearchRequest`, `GetAlbumHeadRequest`, `GetAlbumChildrenRequest`, `GetAlbumPhotosRequest`).
- Actions and controllers reused: `ListTags`, `Rating`, `MoveOrDuplicate`, `Album\Create`; since I12 the v3 controllers `AlbumSmartController`, `AlbumTagController`, `AlbumPinnedController`, `AlbumPersonController`, `AlbumRootController`, `AlbumChildrenController`, `PhotoChildrenController`, `SearchListingController` (they replace `Top` and the v2 album and search controllers).
- Feature 109 (ADR-109-01): every v3 listing request authorizes only with `features.v8`, so the `mcp` group requires v8 (Q-125-09 A).
- Feature 118 files as the template for a new user right.

## Assumptions & Risks
- **Assumptions:** `BaseApiRequest` subclasses can be built with `Request::create()` and validated outside the HTTP kernel when the container, redirector and user resolver are set (to prove in I3). Request macros `configs()`/`verify()` resolve from the container, not from the current request.
- **Risks / Mitigations:**
  - Pagination in repositories reads the page from the current HTTP request (the JSON-RPC body): tools pass the page explicitly (`paginate(..., page: $page)`) or set the paginator's current page resolver for the call. Proven in I4 tests on page 2.
  - `laravel/mcp`'s `ValidateOrigin` may reject test requests or Lychee behind proxies: covered by the HTTP tests (I2); clients send no `Origin` header.
  - Lychee's `api` group middleware (content type, CSRF, session) must not apply to `/mcp`: separate `mcp` group (I2).
  - Shared Feature_v2 fixtures (ADR-120-02): the new column comes from a migration, so fixtures pick it up; no schema change inside tests.

## Implementation Drift Gate
_Run 2026-11-30 (agent). Result: pass, spec updated for the shipped result shapes._

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-125-01 … 04, FR-125-11 | `config/features.php` (`mcp`), `Kernel` (`mcp` group, `mcp_access`), `McpAccess`, `UserPolicy::canUseMcp`, `routes/mcp.php`, `LycheeServer` | `McpEndpointTest` (8) |
| FR-125-05, DO-125-02, CLI-125-01 | migration `2026_11_30_000001_add_may_use_mcp_to_users`, `User`, `AddUserRequest`, `SetUserSettingsRequest`, `Create`, `Save`, `UserManagementController`, `UserManagementResource`, `CreateUser`; v7/v8 `CreateEditUser.vue`, v8 `Users.vue`, v7 `Users.vue` + `ListUser.vue` | `McpRightManagementTest` (8), `CreateUserCommandTest::testMayUseMcpOption`, existing user management tests updated (payload carries `may_use_mcp`) |
| FR-125-06, NFR-125-02 | `ListAlbumsTool`, `GetAlbumTool`, `SearchTool`, `GetPhotoTool`, `ListTagsTool`, `ListPeopleTool`, `Paging`, `Present` | `McpAlbumToolsTest` (8), `McpSearchToolTest` (4), `McpPhotoReadToolsTest` (4), `McpTagPeopleToolsTest` (3) |
| FR-125-07 | `GetPhotoImageTool` | `McpPhotoImageToolTest` (5), `GetPhotoImagePickTest` (4) |
| FR-125-08, FR-125-09 | `RenamePhotoTool`, `SetPhotoDescriptionTool` (+ `SetPhotoDescriptionRequest`, `SetDescription`), `SetPhotoTagsTool`, `SetPhotoRatingTool`, `SetPhotoHighlightedTool`, `CreateAlbumTool`, `MovePhotosTool`, `CopyPhotosTool` | `McpPhotoWriteToolsTest` (11), `McpAlbumWriteToolsTest` (8) |
| FR-125-10, NFR-125-01 | `BaseTool`, `RequestBridge`; `Rename`, `SetTags`, `SetHighlighted` extracted, embed dispatch moved into `Rating` | `BaseToolTest` (4), `RequestBridgeTest` (4); regression: 15 photo classes, `EmbedMetadataJobTest` |
| FR-125-12, FR-125-13 | `UserResource::mcp_url`, v8 `ApiToken.vue`, `mcpClientConfig.ts`, 9 strings × 23 locales | `McpUserResourceTest` (5), `mcpClientConfig.test.ts` (2), `LangTest` |

Commands (all green): `php artisan test` over the 13 MCP classes and 32 related classes (305 tests; the 2 `PhotoEditTest` failures are the known local timezone ones, red on clean master too), `make phpstan`, php-cs-fixer on 66 changed PHP files, `vp check --fix` on the 10 changed frontend files, `vp run typecheck`, `vp test mcpClientConfig.test.ts`, migration rollback and re-run on the SQLite test database.

Drift found and fixed in the spec: result shapes of `list_albums`, `get_album`, `search`, `get_photo` and the album summary (DO-125-01); `set_photo_description` gained its own request class instead of tool-local checks; `get_photo_image` accepts all five sizes up to `medium` and falls back to smaller ones last; `GET`/`DELETE /mcp` answer a bodied 405 (`FixStatusCode` turns empty bodies into 204); tool tests run over HTTP instead of the `laravel/mcp` test helper.

_I12 re-run 2026-11-30 (agent). Result: pass._

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-125-01, FR-125-13 (v8 required) | `Kernel` `mcp` group + `feature:v8`, `UserResource::mcpUrl()`, `config/features.php` and `.env.example` comments | `McpEndpointTest::testV8OffAnswers501`, `McpUserResourceTest::testNullWhenV8IsOff` |
| FR-125-06, NFR-125-01, NFR-125-02 (v3 reads) | `ListAlbumsTool`, `GetAlbumTool`, `SearchTool` on the v3 requests and controllers; `Present` from the v3 resources; `Paging::slice()` (`Paging::run()` removed); `LycheeServer` instructions | `McpAlbumToolsTest` (12), `McpSearchToolTest` (5) |

Commands (all green): `php artisan test --filter='Tests\\Mcp\\|McpUserResourceTest|McpRightManagementTest|CreateUserCommandTest'` (86 tests), `make phpstan`, php-cs-fixer on the 13 changed PHP files. No frontend change: the v8 dialog already hides the MCP section when `mcp_url` is null.

Drift found and fixed in the spec: list summaries carry no `thumb_url` any more (v3 list tiers have no URL; `get_photo` keeps the size variant URLs), album summaries carry `is_own` and the raw `min_taken_at`/`max_taken_at` instead of the owner name and formatted dates, category albums (smart, tag, person, pinned) are `{ id, title }`.

Lessons: Lychee's `PrefixAbstractClassRule` crashes PHPStan ("Call to a member function getMessage() on string") on an abstract class not prefixed `Base`/`Abstract`; the MCP base tool is therefore `BaseTool`. Large sample images (`night.jpg`) exceed the 5 MB image cap, use `photosphere-partial.jpg` in image tests. SQLite reads an unknown double-quoted column as a string literal, so `Album::query()->where('title', …)` (the title lives in `base_albums`) passed locally and failed on PostgreSQL in CI: query album titles through `BaseAlbumImpl`.

## Increment Map

1. **I1 – `may_use_mcp` right, backend** (FR-125-04, FR-125-05; S-125-20)
   - _Steps:_ failing tests in `CreateUserTest`, `EditUserTest`, `UserRightsManagementTest`, `CreateUserCommandTest`; migration (column after `may_edit`, default false), `User` docblock, `UserFactory`, `RequestAttribute::MAY_USE_MCP_ATTRIBUTE`, `AddUserRequest`, `SetUserSettingsRequest`, `Create`, `Save`, `UserManagementController`, `UserManagementResource` (`|| may_administrate`), `lychee:create_user --may-use-mcp`. OAuth/LDAP provisioning keep the default.
   - _Commands:_ `php artisan test --filter='CreateUserTest|EditUserTest|UserRightsManagementTest|CreateUserCommandTest'`, migration up/down on the SQLite test DB, `make phpstan`.
2. **I2 – Endpoint skeleton** (FR-125-01 … 04, FR-125-11; S-125-01 … 04)
   - _Steps:_ `composer require laravel/mcp:^1.3`; `features.mcp` (+ `.env.example`); `mcp` middleware group (`ResolveConfigs`, `ResolveVerify`, `installation:complete`, `feature:mcp`, `mcp_access`); `McpAccess` middleware (401 + `WWW-Authenticate: Bearer`, 403 without right); `routes/mcp.php` registered before `web_v2.php`; `LycheeServer` (name, version, instructions). HTTP tests first in `tests/Feature_v3/Mcp/McpEndpointTest`.
   - _Commands:_ `php artisan test --filter=McpEndpointTest`, `make phpstan`.
3. **I3 – Request bridge and base tool** (NFR-125-01, FR-125-10; S-125-18)
   - _Steps:_ unit tests for `RequestBridge` (validation error, authorization error, success) and `BaseTool` error mapping; implement `App\Mcp\Support\RequestBridge`, `App\Mcp\Tools\BaseTool` (wraps `handle` → `run`, maps `LycheeException`/`HttpExceptionInterface` 4xx to `Response::error`), JSON result helper, pagination helper.
   - _Commands:_ `php artisan test --filter='RequestBridgeTest|BaseToolTest'`.
4. **I4 – Album read tools** (FR-125-06; S-125-06, S-125-07; NFR-125-02)
   - _Steps:_ tests `McpAlbumToolsTest`; `ListAlbumsTool` (`Top`), `GetAlbumTool` (head/children/photos requests through the bridge, repositories as in the v2 controllers), album and photo summary mappers.
5. **I5 – Search, photo, tags, people tools** (FR-125-06, FR-125-09; S-125-05, S-125-08, S-125-09, S-125-11)
   - _Steps:_ tests `McpSearchToolTest`, `McpPhotoReadToolsTest`, `McpTagPeopleToolsTest`; `SearchTool`, `GetPhotoTool`, `ListTagsTool`, `ListPeopleTool` (`shouldRegister` on the AI Vision flags).
6. **I6 – Photo image tool** (FR-125-07; S-125-10)
   - _Steps:_ tests `McpPhotoImageToolTest`; `GetPhotoImageTool` (variant fallback helper, watermark-aware path, 5 MB cap, MIME type).
7. **I7 – Extract photo actions** (NFR-125-01, NFR-125-03; S-125-21)
   - _Steps:_ run the existing Photo Feature_v2 tests (baseline), move rename, tags, highlight and rating-embed logic from `PhotoController` into `App\Actions\Photo\Rename`, `SetTags`, `SetHighlighted`, `Rate` (wrapping `Rating` + embed dispatch); controller delegates; rerun.
8. **I8 – Photo write tools** (FR-125-08, FR-125-09; S-125-05, S-125-12 … 15)
   - _Steps:_ tests `McpPhotoWriteToolsTest`; `RenamePhotoTool`, `SetPhotoDescriptionTool` (+ `App\Actions\Photo\SetDescription`), `SetPhotoTagsTool`, `SetPhotoRatingTool` (`shouldRegister` on `rating_enabled`), `SetPhotoHighlightedTool`.
9. **I9 – Album write tools** (FR-125-08; S-125-16, S-125-17)
   - _Steps:_ tests `McpAlbumWriteToolsTest`; `CreateAlbumTool`, `MovePhotosTool`, `CopyPhotosTool`.
10. **I10 – Frontend** (FR-125-05, FR-125-12, FR-125-13; S-125-19, S-125-20)
    - _Steps:_ test for `UserResource::mcp_url`; resource field, `typescript:transform`; v8 `ApiToken.vue` MCP section (snippet builder in a small composable with Vitest); v7 and v8 `CreateEditUser.vue`, v8 `Users.vue`, v7 `ListUser.vue`; `user-management-service.ts`; strings in all locales.
    - _Commands:_ `vp check --fix <changed paths>`, `vp run typecheck`, `vp test <spec>`, `php artisan test --filter=LangTest`.
11. **I11 – Docs and drift gate**
    - _Steps:_ knowledge map, roadmap, `_current-session.md`, drift gate report, commit preparation.
12. **I12 – Follow-up: standalone suite, read tools on v3** (owner directive 2026-11-30; FR-125-01, FR-125-06, FR-125-13, NFR-125-02; S-125-01, S-125-06 … 08, S-125-19)
    - _Steps:_ move the MCP tests to `tests/Mcp` (own phpunit suite and CI job). Then, from Q-125-09 … 11 (all A): failing tests for v8 off (endpoint 501, `mcp_url` null), `list_albums` on the v3 category and root tiers, `get_album` buckets and `bucket_id`, `photos_truncated` in `get_album` and `search`; `feature:v8` on the `mcp` group, `UserResource::mcp_url` needs v8; `ListAlbumsTool`, `GetAlbumTool`, `SearchTool` bridge the v3 requests and call the v3 controllers; `Present` builds summaries from the v3 Struct-of-Arrays resources; `Paging::run` (v2 paginator override) removed; server instructions describe buckets.
    - _Commands:_ `php artisan test --filter='McpAlbumToolsTest|McpSearchToolTest|McpEndpointTest|McpUserResourceTest'`, then all `Tests\\Mcp\\`; `make phpstan`; php-cs-fixer on the changed files.
13. **I13 – PR review follow-up** (2026-12-03; FR-125-07, DO-125-01; S-125-08, S-125-10, S-125-17)
    - _Steps:_ failing tests, then: `get_photo_image` treats a size whose file is not on disk as missing; `search` refuses a tag or person `album_id`; `copy_photos` requires `album_id`.
    - _Commands:_ `php artisan test --filter='McpPhotoImageToolTest|McpSearchToolTest|McpAlbumWriteToolsTest|GetPhotoImagePickTest'`; `make phpstan`; php-cs-fixer on the changed files.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-125-01 … 04 | I2 / T-125-03, T-125-04; I12 / T-125-21 (v8 off) | `McpEndpointTest` |
| S-125-05 | I5, I8 / T-125-09, T-125-14 | `tools/list` filtering |
| S-125-06, 07 | I4 / T-125-07, T-125-08; I12 / T-125-21, T-125-22 (v3) | `McpAlbumToolsTest` |
| S-125-08, 09, 11 | I5 / T-125-09; I12 / T-125-21, T-125-22 (search on v3); I13 / T-125-24 (search scope) | search, photo, tags, people |
| S-125-10 | I6 / T-125-10; I13 / T-125-24 (missing file) | `McpPhotoImageToolTest` |
| S-125-12 … 15 | I8 / T-125-13, T-125-14 | `McpPhotoWriteToolsTest` |
| S-125-16, 17 | I9 / T-125-15; I13 / T-125-24 (copy target) | `McpAlbumWriteToolsTest` |
| S-125-18 | I3 / T-125-05, T-125-06 | `BaseToolTest` |
| S-125-19 | I10 / T-125-16; I12 / T-125-21 (v8 off) | user resource test |
| S-125-20 | I1, I10 / T-125-01, T-125-02, T-125-17 | user management tests, admin UI |
| S-125-21 | I7 / T-125-11, T-125-12 | existing Photo Feature_v2 tests |

## Analysis Gate
_Completed 2026-11-30 (agent self-review, owner answers recorded in open-questions.md)._

1. Specification completeness: pass. FR/NFR populated; Q-125-01 … 08 folded into FR-125-01 … 13 and ADR-125-01/02; ASCII mock-ups for the v8 dialog and admin form.
2. Open questions: pass. No `Open` row in `open-questions.md`; ADR-125-01 and ADR-125-02 written and linked.
3. Plan alignment: pass. Plan links spec and tasks; dependency (`laravel/mcp`) and success criteria match the spec.
4. Tasks coverage: pass. Every FR maps to a task (see Scenario Tracking and tasks.md); each task lists its tests before the implementation step.
5. Working agreements: pass. Dependency approved (Q-125-01 A); access rules reused through `RequestBridge` instead of new branching; controller logic moves to small actions; relevant ADRs (ADR-118-01 for rights) reviewed.
6. Tooling readiness: pass. Commands listed per increment and task.

## Exit Criteria
- All tasks `[x]`; scoped test classes green; `make phpstan`; php-cs-fixer; `vp check` on changed paths; `vp run typecheck`; `php artisan typescript:transform` rerun after resource changes; `LangTest` green.
- Roadmap row updated, knowledge map entry added, drift gate recorded.

## Follow-ups / Backlog
- OAuth 2.1 (Passport + `Mcp::oauthRoutes`) so web connectors can connect.
- Album property tools (description, sorting, cover) and a v2 `PATCH /Photo::description` route if the REST API wants one.
- Per-tool rate limiting if abuse appears.

## Intent Log
- 2026-11-30: owner opened "Feature 125: mcp server on Lychee". Agent read roadmap, session notes, auth guard, `laravel/mcp` v1.3.0 source (registrar, tool, response, error mapping, test helpers), Feature 118 right files, v2 photo/album/search controllers and requests. Logged Q-125-01 … 08; owner answered "A A A B A (D: config feature flag) B A". Spec, ADR-125-01/02, plan and tasks written from those answers.
- 2026-11-30: implementation I1 … I11 in one session on branch `feature-125-mcp-server`; owner approved `laravel/mcp` through Q-125-01 A; `composer require laravel/mcp:^1.3` added only `laravel/mcp` v1.3.0 and `symfony/yaml` v8.1.13.
- 2026-11-30: owner: "Make the tests for the MCP stand alone just like feature v3 is separate / Prefer the v3 actions, we will want to retire v2 at some point." Tests moved to the `Mcp` suite (T-125-20). Agent read the v3 listing routes, requests, controllers and Struct-of-Arrays resources, found the `features.v8` gate in every v3 request, the bucket/limit model for photos and the absence of a v3 photo endpoint without album; logged Q-125-09 … 11; owner answered "9:A 10:A 11:A". Spec, ADR-125-01 (amended), plan and tasks updated before the I12 tests.
- 2026-12-03: owner: "see comments" on PR #5048. Agent read the CodeRabbit threads and checked each against the code. Fixed three in I13: a size variant with a row but no file now falls back like a missing one (it raised an internal error); `search` with a tag or person `album_id` searched the whole gallery, now refused; `copy_photos` with no `album_id` reported success and copied nothing, now required. Not changed: the admin user list reports rights as stored right OR admin, so saving an admin stores `may_use_mcp` true; that is how `may_upload`, `may_share`, `may_edit` and `may_edit_own_settings` have behaved since v6, and the edit form shows the box ticked when an admin is demoted.
