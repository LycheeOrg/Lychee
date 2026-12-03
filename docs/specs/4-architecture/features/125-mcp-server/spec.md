# Feature 125 – MCP Server

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-11-30 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #125 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Lychee exposes a Model Context Protocol (MCP) server at `POST /mcp` so that AI assistants (Claude Code, Claude Desktop, Cursor, VS Code and other MCP clients that can send a header) can browse, search and tidy a user's library. Each request authenticates with the user's existing API token and goes through the same request validation, policies and actions as the REST API, so an assistant can see and change only what that user may see and change in the gallery. Affected layers: a new MCP server and tools (built on `laravel/mcp`, ADR-125-01; read tools on the v3 listing API, so MCP needs v8), a `features.mcp` flag, a new `may_use_mcp` user right (ADR-125-02) with its admin UI in v7 and v8, a few photo actions extracted from `PhotoController`, and the MCP connection details in the v8 API token dialog.

## Goals
- An MCP client configured with the Lychee MCP URL and a user's API token can list, search and read albums and photos, look at a photo, and edit photo metadata and album placement.
- Every tool enforces the same validation and access rules as the matching REST route.
- The endpoint is off unless the operator turns on `features.mcp` (with `features.v8`), and only users granted `may_use_mcp` (or admins) can use it.
- Users find the URL and a ready-to-paste client configuration in the v8 API token dialog.

## Non-Goals
- OAuth 2.1, dynamic client registration and protected-resource metadata; web connectors (claude.ai, ChatGPT) cannot connect yet (Q-125-03, candidate follow-up feature).
- A local stdio transport or artisan MCP command (Q-125-02).
- Destructive or outward-facing tools: delete, upload, import, sharing and permissions, album properties other than creation, admin settings, user management (Q-125-04, ADR-125-02).
- Unlocking password-protected albums: the endpoint is session-less, so a password-protected album is reachable only when it is accessible to the user without its password.
- MCP resources, prompts and server-to-client features (sampling, elicitation, notifications): tools only.
- A dedicated rate limit: the endpoint follows the REST API, which has none.
- v7 profile page changes (Q-125-08).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-125-01 | Feature flag `features.mcp` (`MCP_ENABLED`, default `false`) gates the endpoint, together with `features.v8` (`V8_ENABLED`): the read tools bridge the v3 listing requests, which refuse without v8 (ADR-109-01). | Both flags on: `POST /mcp` serves MCP JSON-RPC. | — | Either flag off: every `/mcp` request answers 501 through the existing `feature:` middleware (`feature:mcp`, then `feature:v8`). | None. | Q-125-06 (D), Q-125-09 (A), ADR-125-01 |
| FR-125-02 | `POST /mcp` is a stateless Streamable HTTP endpoint (protocol handled by `laravel/mcp`): JSON responses, no MCP session id, no server-sent event stream. `GET` and `DELETE /mcp` answer 405 with `Allow: POST` and a JSON-RPC error body (an empty body would be turned into 204 by the global `FixStatusCode` middleware). | Client `initialize`, `tools/list`, `tools/call` succeed. | Origin and MCP header validation by `laravel/mcp`. Malformed JSON-RPC answers JSON-RPC errors. | — | None. | Q-125-01 (A), Q-125-02 (A), ADR-125-01 |
| FR-125-03 | Authentication uses the user's API token in `Authorization: Bearer <token>` (existing `SessionOrTokenGuard`). The route group starts no session and reads no cookie. | Valid token: the request acts as that user. | — | No token: 401 with `WWW-Authenticate: Bearer`. Unknown token with the `Bearer` scheme: 400 as on the REST API. `ENABLE_BEARER_TOKEN_AUTH=false`: every request is unauthenticated, so 401. | None. | Q-125-03 (A), ADR-125-01 |
| FR-125-04 | New user right `may_use_mcp` (boolean, default `false`). Admins (`may_administrate`) may always use MCP. | Users with the right, or admins: requests proceed. | — | Authenticated user without the right: 403. | None. | Q-125-07 (B), ADR-125-02 |
| FR-125-05 | Admins grant `may_use_mcp` in the user create/edit forms (v7 and v8) and the user list shows it (v7 list column, v8 table column). `lychee:create_user` gains `--may-use-mcp`. New users created by OAuth or LDAP do not get it. | Saved value reflected in `UserManagementResource::may_use_mcp` (true for admins). | Boolean, required on create and edit. | Non-admin: 403 as for the other rights. | None. | Q-125-07 (B) |
| FR-125-06 | Read tools: `list_albums`, `get_album`, `search`, `get_photo`, `list_tags`, `list_people` (see DO-125-01). Each runs the same request validation and authorization as the REST route named in DO-125-01 and returns compact JSON. Album and search reads use the v3 listing routes (owner directive 2026-11-30: v2 is to be retired); `get_photo` and `list_tags` stay on the v2 requests that v8 itself still calls, as v3 has no equivalent yet (Q-125-11). | Results contain only albums and photos the user may see. `get_photo` carries the size variant URLs as the gallery would serve them (no original when the user has no full-photo access); list summaries carry no URL, as the v3 list tiers have none. | Invalid ids or arguments: tool error result naming the invalid field. | Not found: tool error "not found". Not allowed: tool error "insufficient privileges". | None. | Q-125-04 (B), ADR-125-02 |
| FR-125-07 | `get_photo_image(photo_id, size)` returns one size variant as MCP image content. `size` is `thumb`, `thumb2x` (default), `small`, `small2x` or `medium`; when the photo has no such variant, or its file is not on disk, the next larger one up to `medium` is used, then the smaller ones. The bytes are those of the file the gallery URL points to (watermarked when watermarking applies to the user). | Image content with the variant's MIME type. | Unknown size: validation error. | No variant up to `medium`, or video without thumbnail: tool error. Photo not visible: tool error "insufficient privileges". Variant above 5 MB: tool error. | None. | Q-125-05 (A) |
| FR-125-08 | Write tools: `rename_photo`, `set_photo_description`, `set_photo_tags`, `set_photo_rating`, `set_photo_highlighted`, `create_album`, `move_photos`, `copy_photos` (see DO-125-01). Each runs the same request validation, authorization and action (with the same events, jobs and bucket recomputes) as the REST route named in DO-125-01. | Change applied, tool returns a short confirmation with the affected ids (and the new album id for `create_album`). | As the REST route. | As the REST route, returned as tool errors. Nothing is changed when validation or authorization fails. | None. | Q-125-04 (B), ADR-125-02 |
| FR-125-09 | Tools whose feature is off are not listed: `set_photo_rating` needs `rating_enabled`; `list_people` needs `features.ai-vision`, `features.v8`, `ai_vision_enabled` and `ai_vision_face_enabled`. | `tools/list` shows only usable tools. | — | Calling an unlisted tool: JSON-RPC error "tool not found". | None. | Q-125-04 (B) |
| FR-125-10 | Tool errors: Lychee exceptions with a 4xx status become tool error results (`isError: true`) carrying their message. Other exceptions become "An internal server error occurred." and are reported to the log (message shown only with `APP_DEBUG`). | — | Validation errors list the failing fields. | — | Server errors reported through the exception handler. | ADR-125-01 |
| FR-125-11 | Server metadata: name "Lychee", version = Lychee version, instructions describing ids, smart album ids, pagination and the search syntax. | `initialize` returns them. | — | — | None. | Q-125-01 (A) |
| FR-125-12 | The v8 API token dialog shows an "MCP server" section when `UserResource::mcp_url` is not null (flag on and user may use MCP): the MCP URL with a copy button, and a client configuration snippet with a copy button. The snippet contains the freshly created token right after "Create"/"Reset", otherwise the placeholder `<API token>`. | Copy puts the text on the clipboard and shows the existing "copied" toast. | — | Flag off or no right: section hidden. | None. | Q-125-08 (A) |
| FR-125-13 | `UserResource` gains `mcp_url: ?string` = absolute URL of `/mcp` when `features.mcp` and `features.v8` are on and the user may use MCP, else `null`. | — | — | — | None. | Q-125-08 (A), Q-125-09 (A) |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-125-01 | No access rule is re-implemented in the MCP layer: each tool builds the REST route's `BaseApiRequest` from its arguments and runs `validateResolved()` (validation, then authorization), then calls the same action or controller method as the route (the v3 one where v3 has the read). Logic currently inside `PhotoController` (rename, tags, highlight, rating metadata embedding) moves to actions shared by both. | One source of truth for access rules. | Code review; Feature tests call each tool as a user without rights and expect the same refusal as the REST route. | `App\Mcp\Support\RequestBridge`, photo actions. | ADR-125-01 |
| NFR-125-02 | Results stay bounded and follow the v3 listing tiers. Album lists (`list_albums` albums, `get_album` sub-albums) come whole from v3 and are sliced by a `page` argument (1-based) and `albums_per_page`, with `page`, `per_page`, `total` and `has_more`. Album photos come per date bucket: `get_album` lists the buckets (`bucket_id`, `label`, `count`) and returns the first `photos_per_page` photos with `photos_truncated`, or, with `bucket_id`, that whole bucket (as v8 loads it). In an album with no buckets (sorted by owner) only the first photos are listed; `search` with `album_id` reaches the rest. `search` returns at most `search_result_limit` photos with `photos_truncated`. | Keep tool results small for the model's context, one bounded v3 query per list. | Tests on page 2, `has_more`, a bucket read and `photos_truncated`. | v3 listing routes (Features 066, 069, 092, 109) | Q-125-05 (A), Q-125-10 (A) |
| NFR-125-03 | Adding the endpoint does not change the behaviour of any REST route. Extracted actions keep the controllers' observable behaviour. | Refactor safety. | Existing Feature_v2 photo tests (rename, tags, highlight, rating, move, copy, album create) stay green. | — | AGENTS.md |
| NFR-125-04 | New dependencies limited to `laravel/mcp` ^1.3 (and its `symfony/yaml` requirement). | Dependency policy. | `composer.json` diff. | Owner approval (Q-125-01, plan). | AGENTS.md |
| NFR-125-05 | PHPStan at the configured level and php-cs-fixer pass on all new PHP files; `vp check` and `vp run typecheck` pass on changed frontend files. | Quality gate. | CI. | — | AGENTS.md |

## UI / Interaction Mock-ups

### v8 API token dialog (`ApiToken.vue`), MCP section shown

```
┌──────────────────────────────────────────────────────────┐
│  A token is set but cannot be displayed again.           │
│  Reset token                                             │
│ ──────────────────────────────────────────────────────── │
│  MCP server                                              │
│  Connect AI assistants with this URL and your API token. │
│  ┌──────────────────────────────────────────────┐ ┌────┐ │
│  │ https://photos.example.com/mcp               │ │ ⧉  │ │
│  └──────────────────────────────────────────────┘ └────┘ │
│  Client configuration                             ┌────┐ │
│  ┌──────────────────────────────────────────────┐ │ ⧉  │ │
│  │ {                                            │ └────┘ │
│  │   "mcpServers": {                            │        │
│  │     "lychee": {                              │        │
│  │       "type": "http",                        │        │
│  │       "url": "https://photos.example.com/mcp"│        │
│  │       "headers": {                           │        │
│  │         "Authorization": "Bearer <API token>"│        │
│  │       } } } }                                │        │
│  └──────────────────────────────────────────────┘        │
├──────────────────────────────────────────────────────────┤
│  [ Close ]                        [ Disable token ]      │
└──────────────────────────────────────────────────────────┘
```

Right after Create/Reset, the token field is shown above the MCP section (existing warning kept) and `<API token>` is replaced by the new token in the snippet. With no token set, the snippet keeps the placeholder and the section notes that a token must be created first.

### Admin user form (v7 and v8 `CreateEditUser.vue`)

```
  [x] Upload   [x] Share   [x] Edit
  [ ] Use the MCP server (AI assistants)
```

The v8 users table and the v7 user list gain an "MCP" column (check icon), like the other rights.

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-125-01 | `features.mcp` off, or `features.v8` off: `POST /mcp` answers 501. |
| S-125-02 | Flag on, no `Authorization` header: 401 with `WWW-Authenticate`. |
| S-125-03 | Flag on, valid token, user without `may_use_mcp`: 403. |
| S-125-04 | Flag on, valid token, user with `may_use_mcp`: `initialize` and `tools/list` succeed; admin without the column set also succeeds. |
| S-125-05 | `tools/list` hides `set_photo_rating` when `rating_enabled` is off and `list_people` when AI Vision is off. |
| S-125-06 | `list_albums` returns the user's own albums (`is_own`), shared albums, smart and tag albums, not other users' private albums; page 2 and `has_more` work. |
| S-125-07 | `get_album` on an accessible album returns its metadata, its sub-albums, its photo buckets and its first photos; `photos_truncated` is set when more photos exist; `bucket_id` returns that bucket's photos; smart and tag album ids work; an inaccessible album or an invalid id gives a tool error. |
| S-125-08 | `search` with a term and with `tag:` returns matching visible photos (with the album they were found in) and albums only; with a regular `album_id` it searches that album; a tag or smart album id gives a tool error; `photos_truncated` is set beyond `search_result_limit`; an empty term gives a validation error. |
| S-125-09 | `get_photo` returns metadata and size variant URLs for a visible photo, without the original when the user lacks full-photo access; an invisible photo gives a tool error. |
| S-125-10 | `get_photo_image` returns image content for a visible photo; falls back to a larger variant when `thumb2x` has no row or no file; a photo with no file up to `medium` gives a tool error; refuses a file over 5 MB, an invisible photo and `size=original`. |
| S-125-11 | `list_tags` returns the user's visible tags. `list_people` returns people when AI Vision is on. |
| S-125-12 | `rename_photo` and `set_photo_description` change the photo for its owner; refused for a user without edit rights (photo unchanged). |
| S-125-13 | `set_photo_tags` adds tags, and with `shall_override` replaces them; refused without edit rights. |
| S-125-14 | `set_photo_rating` stores the user's rating 0–5; out of range gives a validation error. |
| S-125-15 | `set_photo_highlighted` toggles the highlight; refused without the highlight right. |
| S-125-16 | `create_album` creates a top-level or child album and returns its id; refused under a parent the user cannot edit. |
| S-125-17 | `move_photos` moves photos between the user's albums; `copy_photos` duplicates them, and without `album_id` gives a validation error; both refused into an album the user cannot edit. |
| S-125-18 | A tool throwing an unexpected exception returns "An internal server error occurred." (non-debug) and the exception is reported. |
| S-125-19 | `UserResource::mcp_url` is the absolute `/mcp` URL for an allowed user with `features.mcp` and `features.v8` on, `null` otherwise. |
| S-125-20 | Admin creates and edits users with `may_use_mcp`; non-admin cannot set it; `lychee:create_user --may-use-mcp` sets it. |
| S-125-21 | Existing REST tests for rename, tags, highlight, rating, move, copy and album create stay green after the action extraction. |

## Test Strategy
- **`Mcp` suite (`tests/Mcp/`, owner directive 2026-11-30):** standalone like Feature_v3, its own phpunit suite and CI job. `Base/BaseMcpTest` (shared Feature_v2 fixtures, `features.mcp` on) posts JSON-RPC to `/mcp` with a bearer token.
- **Unit (`tests/Mcp/Unit/`):** MCP error mapping (4xx Lychee exception → tool error with message, other → generic message); `get_photo_image` variant fallback order. `tests/Mcp/Support/RequestBridgeTest`: validation error, authorization error, success yields the processed request.
- **Endpoint (`tests/Mcp/McpEndpointTest`):** S-125-01 … 05 and S-125-18 over real HTTP, so middleware, guard and right checks are exercised end to end. phpunit sets `V8_ENABLED=true`; S-125-01 turns each flag off.
- **Tools (`tests/Mcp/Tools/`):** one test class per tool group (albums, search, photos, image, tags/people, photo writes, album writes), all calling `tools/call` over HTTP with a bearer token (`BaseMcpTest`), so the request attributes, the managed cache and the guard run as in production. Covers S-125-06 … 17.
- **Feature_v2 (rights):** extend `UserManagement` tests (create, edit, list) and `CreateUserCommandTest` for `may_use_mcp`; `Feature_v2/User/McpUserResourceTest` for `mcp_url` (S-125-19, S-125-20).
- **Regression:** existing Photo Feature_v2 tests for the extracted actions (S-125-21).
- **Frontend (v8, v7):** `vp run typecheck`; Vitest for the v8 snippet builder (placeholder vs token, URL).
- **Migration:** no test (memory rule); verify up and down on the SQLite test database.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-125-01 | MCP tool catalogue (below). Argument names follow `RequestAttribute` keys so the bridged REST request reads them unchanged. | `app/Mcp/Tools` |
| DO-125-02 | `users.may_use_mcp` boolean, default `false`, after `may_edit`. Exposed as `UserManagementResource::may_use_mcp` (`|| may_administrate`). | migration, `User`, user actions, requests, resources |
| DO-125-03 | `UserResource::mcp_url: ?string`. | `UserResource`, `lychee.d.ts` |

#### DO-125-01 · Tool catalogue

| Tool | Arguments | REST route mirrored (request class) | Result |
|------|-----------|-------------------------------------|--------|
| `list_albums` | `page?` | `GET /api/v3/Albums/smart`, `/Albums/tags` (`GetAlbumCategoryRequest`), `/Albums/pinned`, `/Albums/persons`, `/Albums/root` with `scope` `own` then `shared` (`GetScopedAlbumsRequest`) | `{ smart_albums[], tag_albums[], person_albums[], pinned_albums[], albums[], page, per_page, total, has_more }`; `albums` is the user's root albums followed by the shared ones (album summaries), sliced by `albums_per_page`; the other lists come in full as `{ id, title }` |
| `get_album` | `album_id`, `page?`, `bucket_id?` | `GET /api/v3/Albums/{album_id}/Photos/buckets` (`GetPhotoBucketsRequest`, also gives the album), `/Albums/{album_id}` (`GetAlbumChildrenDataRequest`; not for smart albums), `/Albums/{album_id}/Photos` (`GetPhotoRatiosRequest` with `limit` = `photos_per_page` + 1, or `bucket_ids` = [`bucket_id`]) | `{ album: { id, title, kind (album, tag, person, smart), description, parent_id, is_own }, albums[], albums_page { page, per_page, total, has_more }, buckets[{ bucket_id, label, count }], photos[], photos_truncated }`; `page` slices the sub-albums; `bucket_id` replaces the first photos by that whole bucket (`photos_truncated` false); an unknown `bucket_id` gives no photos |
| `search` | `term`, `album_id?` | `GET /api/v3/Search/albums`, `/Search/Photos` (`GetSearchV3Request`; the tool base64-encodes `term` into `terms`) | `{ albums[], photos[] (photo summary + album_id), photos_truncated }`; at most `search_result_limit` photos; `album_id` must be a regular album (the v3 search drops a tag or person album as origin, so the tool refuses it; smart album ids fail the request validation) |
| `get_photo` | `photo_id` | `GET /api/v2/Photo/{photo_id}/albums` (`GetPhotoAlbumsRequest`, `PhotoPolicy::CAN_SEE`; its album list; v3 reads a photo only inside an album or a search, Q-125-11) | `{ id, title, description, type, mime_type, taken_at, created_at, tags[], is_highlighted, rating { own, average, count }, license, location { latitude, longitude, altitude, name }, exif { make, model, lens, iso, aperture, shutter, focal, resolution, filesize }, albums[{ id, title }], size_variants { <type>: { url, width, height } } }` |
| `get_photo_image` | `photo_id`, `size?` (`thumb`\|`thumb2x`\|`small`\|`small2x`\|`medium`) | `GetPhotoAlbumsRequest` (`PhotoPolicy::CAN_SEE`) | MCP image content |
| `list_tags` | — | `GET /api/v2/Tags` (`ListTagRequest`, `ListTags`) | `{ tags: [{ id, name, num_photos }] }` |
| `list_people` | — | `GET /api/v3/People` (`GetPeopleListRequest`) | `{ people: [{ id, name, face_count }] }` |
| `rename_photo` | `photo_id`, `title` | `PATCH /api/v2/Photo::rename` (`RenamePhotoRequest`) | `{ photo_id, title }` |
| `set_photo_description` | `photo_id`, `description` (nullable) | New `SetPhotoDescriptionRequest` (no route; `PhotoPolicy::CAN_EDIT` and `DescriptionRule` as `PATCH /api/v2/Photo`), `SetDescription` | `{ photo_id, description }` |
| `set_photo_tags` | `photo_ids[]`, `tags[]`, `shall_override` | `PATCH /api/v2/Photo::tags` (`SetPhotosTagsRequest`) | `{ photo_ids[], tags[] }` |
| `set_photo_rating` | `photo_id`, `rating` (0–5) | `POST /api/v2/Photo::setRating` (`SetPhotoRatingRequest`, `Rating`) | `{ photo_id, rating }` |
| `set_photo_highlighted` | `photo_ids[]`, `is_highlighted` | `POST /api/v2/Photo::highlight` (`SetPhotosHighlightedRequest`) | `{ photo_ids[], is_highlighted }` |
| `create_album` | `title`, `parent_id?` | `POST /api/v2/Album` (`AddAlbumRequest`, `Album\Create`) | `{ album_id }` |
| `move_photos` | `photo_ids[]`, `from_id?`, `album_id?` | `POST /api/v2/Photo::move` (`MovePhotosRequest`, `MoveOrDuplicate`) | `{ photo_ids[], album_id }` |
| `copy_photos` | `photo_ids[]`, `album_id` | `POST /api/v2/Photo::copy` (`CopyPhotosRequest`, `MoveOrDuplicate`) | `{ photo_ids[], album_id }`; `album_id` is required: the REST route copies nothing to the root, as a copy keeps the photos' other links |

Photo summary (v3 photo tier): `{ id, title, type (image, video, raw, live), taken_at, is_highlighted, rating }` (`rating` = own rating, 0 when none; dates as stored, UTC). Album summary (v3 album tier, regular albums): `{ id, title, description (first 100 characters), num_photos, num_albums, min_taken_at, max_taken_at, is_own, is_public }`. No URL in summaries: `get_photo` gives the size variant URLs and `get_photo_image` the picture. In `get_photo`, an `exif` value the photo lacks (or that `display_exif_data` hides) is `null`, never a bare label such as `ISO `. Results are MCP structured content, mirrored as JSON text. `null` `album_id` means the root (unsorted) as in the REST routes (`move_photos` only). Read tools carry the `readOnly` annotation. Write tools always state `destructive`: `false` for the tools that only add (`create_album`, `copy_photos`), `true` for those that overwrite or remove data (`rename_photo`, `set_photo_description`, `set_photo_tags`, `set_photo_rating`, `set_photo_highlighted`, `move_photos`). Write tools carry `idempotent` where a repeated call changes nothing more (rename, description, tags in both modes, rating, highlight, move).

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-125-01 | MCP over HTTP `POST /mcp` | JSON-RPC 2.0 MCP endpoint, stateless. | `routes/mcp.php`, middleware group `mcp`, `App\Mcp\Servers\LycheeServer` |
| API-125-02 | REST `GET /api/v2/Auth::user` | Adds `mcp_url`. | `UserResource` |
| API-125-03 | REST `POST /api/v2/UserManagement::create`, `PATCH /api/v2/UserManagement` | Accept `may_use_mcp`. | `AddUserRequest`, `SetUserSettingsRequest` |

### CLI Commands / Flags
| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-125-01 | `php artisan lychee:create_user … --may-use-mcp` | Creates the user with `may_use_mcp = true`. |
| CLI-125-02 | `.env` `MCP_ENABLED=true` | Turns on `features.mcp` (`V8_ENABLED=true` is needed as well). |

### Telemetry Events
None. Server errors inside tools are reported through Laravel's exception handler (FR-125-10).

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-125-01 | Feature_v3 base fixtures (`BaseApiWithDataTest`) | Users, albums, photos with known rights reused by the MCP tests. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-125-01 | MCP section hidden | `mcp_url` null. |
| UI-125-02 | MCP section, placeholder token | `mcp_url` set, no token shown. |
| UI-125-03 | MCP section, real token | Right after Create/Reset; snippet carries the token until the dialog closes. |

## Telemetry & Observability
No new events or metrics. Tool server errors are logged through `report()`; 4xx outcomes are returned to the client and not logged, as on the REST API.

## Documentation Deliverables
- Roadmap row (in progress → completed), knowledge map entry for the MCP module and the request bridge.
- ADR-125-01 (MCP server architecture), ADR-125-02 (MCP access and tool scope).
- `.env.example`: `MCP_ENABLED` with a comment.
- `config/features.php`: `mcp` entry with a comment.
- Translations for the new UI strings in all locales.

## Fixtures & Sample Data
No new sample files.

## Spec DSL

```
routes:
  - id: API-125-01
    method: POST
    path: /mcp
    middleware: [mcp]
    gates: [features.mcp, features.v8, auth:bearer, may_use_mcp]
domain_objects:
  - id: DO-125-02
    name: users.may_use_mcp
    type: boolean
    default: false
  - id: DO-125-03
    name: UserResource.mcp_url
    type: string|null
tools:
  read: [list_albums, get_album, search, get_photo, get_photo_image, list_tags, list_people]
  write: [rename_photo, set_photo_description, set_photo_tags, set_photo_rating, set_photo_highlighted, create_album, move_photos, copy_photos]
cli_commands:
  - id: CLI-125-01
    command: php artisan lychee:create_user --may-use-mcp
config:
  - key: features.mcp
    env: MCP_ENABLED
    default: false
```
