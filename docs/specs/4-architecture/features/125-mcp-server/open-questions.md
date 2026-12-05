# Open Questions – Feature 125

Open questions for [Feature 125](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-125-01~~ | 125 | High | Library that implements the MCP protocol. Options (A preferred): A) `laravel/mcp` ^1.3, B) hand-written JSON-RPC controller, C) community `php-mcp/laravel` | Resolved (A; FR-125-02, NFR-125-04, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-02~~ | 125 | High | Transport. Options (A preferred): A) Streamable HTTP endpoint `/mcp` only, B) HTTP and a local stdio artisan command, C) stdio only | Resolved (A; FR-125-02, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-03~~ | 125 | High | How MCP clients authenticate. Options (A preferred): A) existing per-user API token as `Authorization: Bearer`, OAuth later, B) API token and OAuth 2.1 (Passport) now, C) new dedicated MCP tokens | Resolved (A; FR-125-03, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-04~~ | 125 | High | Tool scope of the first release. Options (A preferred): A) read-only, B) read and metadata writes, C) read and all writes | Resolved (B; FR-125-06, FR-125-08, ADR-125-02) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-05~~ | 125 | Medium | Whether tools return image content. Options (A preferred): A) URLs in results, plus one tool returning a small variant as image content, B) URLs and metadata only, C) thumbnails embedded in every result | Resolved (A; FR-125-07, NFR-125-02, ADR-125-02) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-06~~ | 125 | Medium | Enablement and edition. Options (A preferred): A) admin setting, off by default, free edition, B) admin setting, Supporter Edition only, C) always on when bearer token auth is on | Resolved (D; FR-125-01, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-07~~ | 125 | Medium | Who may connect. Options (A preferred): A) any user holding an API token, with their usual rights, B) users with a new admin-granted right, C) also anonymous visitors with guest rights | Resolved (B; FR-125-04, FR-125-05, ADR-125-02) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-08~~ | 125 | Medium | Where users find connection details. Options (A preferred): A) v8 profile page, next to the API token, B) documentation only, C) v7 and v8 profile pages | Resolved (A; FR-125-12, FR-125-13) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-09~~ | 125 | High | Every v3 listing request refuses unless `features.v8` is on (default off). Options (A preferred): A) MCP requires v8, B) move the v8 gate from the v3 requests to the v3 routes, C) tools call the v3 queries and check access themselves | Resolved (A; FR-125-01, FR-125-13, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-10~~ | 125 | Medium | Paging with v3 (whole album lists, photos by date bucket, search capped). Options (A preferred): A) follow v3: buckets for photos, `is_truncated` for search, B) keep page numbers over a full v3 load, C) first photos only, search for the rest | Resolved (A; NFR-125-02, DO-125-01, ADR-125-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-125-11~~ | 125 | Medium | `get_photo` has no album-free v3 equivalent. Options (A preferred): A) keep `GetPhotoAlbumsRequest` (also used by v8), B) require the album id and read the v3 tiers | Resolved (A; DO-125-01) | 2026-11-30 | 2026-11-30 |

## Question Details

### ~~Q-125-01~~ · Library that implements the MCP protocol

**Resolved 2026-11-30: Option A.** Recorded in FR-125-02, NFR-125-04, ADR-125-01.

**Context.** MCP (Model Context Protocol) is JSON-RPC 2.0 over Streamable HTTP or stdio. Lychee has no MCP code. Any library is a new dependency and needs owner approval (AGENTS.md, Dependencies).

- **A) `laravel/mcp` ^1.3 (recommended).** Official Laravel package, MIT. Requires PHP ^8.2 and `illuminate/*` ^12.41 or ^13.0, so it fits Laravel 13 and PHP 8.4. Provides a `Server` class with Tool, Resource and Prompt primitives, input schemas through `illuminate/json-schema` (already shipped by `laravel/framework`), `Mcp::web()` for an HTTP route that takes ordinary middleware, `Mcp::local()` for an artisan stdio server, and test helpers (`Server::tool(...)->assertOk()` and similar).
  - Pros: maintained by the Laravel team and kept in step with the MCP specification, test helpers, little glue code.
  - Cons: adds `laravel/mcp` and `symfony/yaml` (`symfony/process` and `symfony/mime` are already locked). The package API moved quickly (1.0 to 1.3 in under a year).
- **B) Hand-written JSON-RPC controller.** One controller answering `initialize`, `ping`, `tools/list` and `tools/call` over stateless Streamable HTTP.
  - Pros: no dependency, full control.
  - Cons: Lychee owns protocol compliance (version negotiation, capability flags, error codes, future specification revisions). No test helpers and more code to maintain.
- **C) Community `php-mcp/laravel`.**
  - Pros: older and feature-rich.
  - Cons: third-party maintenance, overlaps with the official package.

### ~~Q-125-02~~ · Transport

**Resolved 2026-11-30: Option A.** Recorded in FR-125-02, ADR-125-01.

- **A) Streamable HTTP endpoint only (recommended).** `POST /mcp` on the Lychee server, stateless (no MCP session, no server-sent events), behind the usual web middleware.
  - Pros: works for Docker and remote installs, where the MCP client is on another machine. One code path to test. Stateless requests suit FrankenPHP/Octane workers.
  - Cons: the client must reach the server over the network (self-hosters behind a VPN are fine).
- **B) HTTP and a local stdio command.** Option A plus `php artisan mcp:start lychee`, acting as a user chosen on the command line.
  - Pros: a client on the server itself needs no token or network setup.
  - Cons: a second authentication path (the command picks a user without a credential, so whoever can run artisan can act as anyone). Rarely useful in Docker installs.
- **C) stdio only.**
  - Pros: smallest surface, no network exposure.
  - Cons: useless when Lychee runs in Docker or on another machine, which is most installs.

### ~~Q-125-03~~ · How MCP clients authenticate

**Resolved 2026-11-30: Option A.** Recorded in FR-125-03, ADR-125-01.

**Context.** Each user already has one optional API token (`users.token`, SHA-512 hashed, created and reset from the profile page). `SessionOrTokenGuard` reads it from `Authorization: Bearer …` when `ENABLE_BEARER_TOKEN_AUTH` is on (default). Clients that let the user set a header (Claude Code, Claude Desktop config, Cursor, VS Code) can use it. Web connectors such as claude.ai or ChatGPT only offer OAuth or no authentication. `laravel/mcp`'s OAuth routes rely on Laravel Passport.

- **A) Existing API token, OAuth later (recommended).** The `/mcp` route runs the `lychee` guard; a bearer token authenticates the user. OAuth is a non-goal of this feature and a candidate follow-up.
  - Pros: no new tables, no Passport, no consent screen. Reuses an authentication path that is already tested.
  - Cons: web connectors (claude.ai, ChatGPT) cannot connect. The token grants the user's full rights, the same as the REST API.
- **B) API token and OAuth 2.1 now.** Option A plus Passport, dynamic client registration, protected-resource metadata and a consent screen in v8.
  - Pros: every MCP client can connect, including web connectors.
  - Cons: a second new dependency, several new tables, a consent UI. Roughly doubles the feature.
- **C) New dedicated MCP tokens.** New table, several named tokens per user, each read-only or read-write, revocable one by one.
  - Pros: an AI client never holds the full-rights token. Tokens can be revoked per client.
  - Cons: a new persistence model, a second token UI and a second guard path. Little value if Q-125-04 picks read-only.

### ~~Q-125-04~~ · Tool scope of the first release

**Resolved 2026-11-30: Option B.** Recorded in FR-125-06, FR-125-08, ADR-125-02.

**Context.** Tools call the existing actions and policies, so every tool sees what the user would see in the gallery. Lychee's search already understands `tag:`, `date:`, `rating:`, `type:`, `ratio:`, colour and field filters (`SearchTokenParser`).

- **A) Read-only (recommended).** List the root and child albums, read an album, search photos and albums with the existing search syntax, read a photo (title, description, dates, EXIF, tags, location, rating, size variant URLs), list tags, list people (when AI Vision is on).
  - Pros: no risk of an AI client damaging a library. Smaller test matrix. Covers the main use (find photos, describe a collection).
  - Cons: the assistant cannot organise the library.
- **B) Read and metadata writes.** Option A plus: set title, description, tags, rating and star on photos, create an album, move or copy photos into an album. No delete, upload, sharing or admin settings.
  - Pros: useful library chores (tagging, sorting) become possible.
  - Cons: an AI client can rewrite metadata in bulk with the user's rights. Each write tool needs validation and tests mirroring the REST request classes.
- **C) Read and all writes.** Option B plus delete, upload by URL, sharing and admin settings.
  - Pros: full parity with the REST API.
  - Cons: destructive and outward-facing actions driven by a language model. Largest surface and test matrix.

### ~~Q-125-05~~ · Whether tools return image content

**Resolved 2026-11-30: Option A.** Recorded in FR-125-07, NFR-125-02, ADR-125-02.

**Context.** MCP tool results can carry text and base64 image content. Images cost the model many tokens.

- **A) URLs, plus one image tool (recommended).** Search and read tools return size variant URLs. A separate `get_photo_image` tool returns one small variant (thumb2x or small) as image content, so the model can look at a photo it chose. Same rights as downloading that variant.
  - Pros: the model can describe what is in a photo. Token cost is paid only on request.
  - Cons: one more tool and a size cap to enforce. S3-stored variants must be read from the bucket.
- **B) URLs and metadata only.**
  - Pros: simplest.
  - Cons: the model cannot see photos. Signed or private URLs may not be reachable from the client.
- **C) Thumbnails in every result.**
  - Pros: the model always sees the photos.
  - Cons: large results that fill the client's context quickly.

### ~~Q-125-06~~ · Enablement and edition

**Resolved 2026-11-30: Option D, config feature flag `features.mcp`.** Recorded in FR-125-01, ADR-125-01.

**Context.** Lychee keeps runtime settings in the `configs` table, editable on the admin settings page. Supporter Edition features use the `support:se` middleware.

- **A) Admin setting, off by default, free edition (recommended).** New config `mcp_enabled` (default off). When off, `/mcp` answers 404.
  - Pros: no new endpoint is exposed on upgrade. Available to every install.
  - Cons: none beyond one setting.
- **B) Admin setting, Supporter Edition only.** Same as A, plus `support:se`.
  - Pros: an incentive for the Supporter Edition.
  - Cons: fewer users can try it.
- **C) Always on when bearer token auth is on.**
  - Pros: no setting.
  - Cons: a new endpoint appears on every install at upgrade.

### ~~Q-125-07~~ · Who may connect

**Resolved 2026-11-30: Option B.** Recorded in FR-125-04, FR-125-05, ADR-125-02.

- **A) Any user holding an API token (recommended).** The MCP session acts with that user's usual rights and policies. Requests without a token answer 401.
  - Pros: no new right. Behaviour matches the REST API.
  - Cons: the admin cannot allow the REST API but forbid MCP for one user.
- **B) A new admin-granted user right `may_use_mcp`.**
  - Pros: per-user control.
  - Cons: new column, admin UI changes in v7 and v8, one more right to explain.
- **C) Also anonymous visitors, with guest rights.** No token means guest access to public albums.
  - Pros: public galleries become browsable from any MCP client.
  - Cons: a new unauthenticated surface that can be scraped. Needs rate limiting.

### ~~Q-125-08~~ · Where users find connection details

**Resolved 2026-11-30: Option A.** Recorded in FR-125-12, FR-125-13.

- **A) v8 profile page (recommended).** Next to the API token, a short section shows the MCP URL and a copyable client configuration (JSON with the URL and the `Authorization` header). Shown only when `mcp_enabled` is on.
  - Pros: users find it where they create the token.
  - Cons: new strings in 23 locales.
- **B) Documentation only.**
  - Pros: no UI work.
  - Cons: users must build the URL and header themselves.
- **C) v7 and v8 profile pages.**
  - Pros: parity.
  - Cons: work in a frontend being phased out.

### ~~Q-125-09~~ · v3 requests and the `features.v8` gate

**Resolved 2026-11-30: Option A.** Recorded in FR-125-01, FR-125-13, ADR-125-01.

**Context.** Owner directive (2026-11-30): the read tools move from the v2 listing code to the v3 actions, since v2 will be retired. Every v3 listing request (`GetScopedAlbumsRequest`, `GetAlbumCategoryRequest`, `GetAlbumChildrenDataRequest`, `GetPhotoBucketsRequest`, `GetPhotoRatiosRequest`, `GetPhotoDetailsRequest`, `GetSearchV3Request`, `GetPeopleListRequest`…) starts its `authorize()` with `config('features.v8') === true` (Feature 109, ADR-109-01: 403 without v8). `V8_ENABLED` defaults to `false`. Bridged as they are, the read tools would refuse on every install that runs v7.

- **A) MCP requires v8 (recommended).** The `mcp` route group adds `feature:v8` (501 like `feature:mcp`), `UserResource::mcp_url` is null without v8, `.env.example` says so. The requirement disappears with the v8 flag once v7 is retired.
  - Pros: Feature 109 untouched, the v3 requests are bridged as they are, smallest change.
  - Cons: installs still on v7 cannot use MCP until they switch to v8.
- **B) Move the v8 gate from the v3 requests to the v3 routes.** Route middleware answers 403 as today; the requests keep only access rules, so MCP works with v8 on or off.
  - Pros: MCP independent of the front end, the gate lives in one place.
  - Cons: changes about 20 request classes and the v3 routes of Feature 109 (ADR-109-01 amended); the ungated routes (`/Asset`, `/Map/album`, `/Albums`) must stay ungated.
- **C) Tools call the v3 queries and check access themselves.**
  - Pros: no v8 coupling, no change to v3.
  - Cons: access rules written twice, against NFR-125-01 and ADR-125-01.

### ~~Q-125-10~~ · Paging with v3

**Resolved 2026-11-30: Option A.** Recorded in NFR-125-02, DO-125-01, ADR-125-01.

**Context.** v3 returns album lists whole (root, children, smart, tag, person, pinned). Album photos come per date bucket (`/Photos/buckets`, then `/Photos?bucket_ids[]=`), by up to 300 ids, or as the first `limit`; albums sorted by owner have no buckets. v3 search returns the first `search_result_limit` photos with `is_truncated`, no page 2. The current tools take a `page` over the v2 paginators.

- **A) Follow v3 (recommended).** `get_album` returns the album, its sub-albums, its photo buckets (`bucket_id`, `label` such as "June 2024", `count`) and the first `photos_per_page` photos; an optional `bucket_id` returns that bucket's photos instead. `search` drops `page` and returns `is_truncated`. Album lists keep `page`, sliced from the whole v3 list.
  - Pros: one bounded v3 query per call, as v8 does; date buckets are easy for a model to use ("photos from June 2024").
  - Cons: in an album sorted by owner only the first photos are listed (`search` with `album_id` reaches the rest); search past the limit needs a narrower query.
- **B) Keep page numbers over a full v3 load.** The tool loads the album's whole photo tier 2 (ids, titles, dates) and returns one page.
  - Pros: same tool contract as today.
  - Cons: every call reads every photo row of the album; search still stops at the limit.
- **C) First photos only.** `get_album` returns the first `photos_per_page` photos and `is_truncated`; the rest through `search` with `album_id`.
  - Pros: simplest.
  - Cons: large albums reachable only through search.

### ~~Q-125-11~~ · `get_photo` with v3

**Resolved 2026-11-30: Option A.** Recorded in DO-125-01.

**Context.** v3 reads photo details inside an album or a search (`/Albums/{album_id}/Photos/details?photo_ids[]=`, `/Search/Photos/details`), as the v8 viewer does. No v3 endpoint reads a photo without that context; v8 still calls v2 `GET /Photo/{photo_id}/albums` (`GetPhotoAlbumsRequest`) for the albums of a photo. `get_photo_image` uses the same request.

- **A) Keep `GetPhotoAlbumsRequest` and `PhotoResource` (recommended).** No album needed; moves to v3 when v3 gains a photo endpoint (v8 needs one too before v2 goes).
  - Pros: simplest contract (photo id only), works for photos found anywhere.
  - Cons: stays on a v2 request class for now.
- **B) Require the album id and read the v3 tiers.** `get_photo(photo_id, album_id)` and `get_photo_image(photo_id, album_id)` bridge `GetPhotoRatiosRequest` and `GetPhotoDetailsRequest` (or the v3 asset request) with `photo_ids=[photo_id]`.
  - Pros: pure v3, same fields and rights as the v8 viewer.
  - Cons: the model must pass the album it found the photo in; photos found by `search` have no album and would need the search term instead.

