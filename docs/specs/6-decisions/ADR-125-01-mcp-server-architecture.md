# ADR-125-01: MCP server on `laravel/mcp`, stateless HTTP, bearer token, REST requests reused

- **Status:** Accepted
- **Date:** 2026-11-30
- **Related features/specs:** Feature 125 (docs/specs/4-architecture/features/125-mcp-server/spec.md)
- **Related open questions:** Q-125-01, Q-125-02, Q-125-03, Q-125-06, Q-125-09, Q-125-10
- **Amended:** 2026-11-30 (read tools on the v3 listing API, MCP requires `features.v8`)

## Context

Lychee gains a Model Context Protocol (MCP) server so AI assistants can browse and edit a library. MCP is JSON-RPC 2.0 over Streamable HTTP or stdio, and the specification keeps moving. Most installs run in Docker or on a remote machine, behind FrankenPHP/Octane workers. Users already have one optional API token each (`users.token`, SHA-512), read by `SessionOrTokenGuard` from `Authorization: Bearer …`.

Access rules live in the REST layer: each route's `BaseApiRequest` validates its input, then authorizes it (`validateResolved()`), and several write paths keep their logic in `PhotoController`.

## Decision

- **Library:** `laravel/mcp` ^1.3 (owner approved). `App\Mcp\Servers\LycheeServer` lists the tools; each tool is a `Laravel\Mcp\Server\Tool`.
- **Transport:** `Mcp::web('/mcp', LycheeServer::class)` in `routes/mcp.php`, registered by `RouteServiceProvider` before the web catch-all with a new `mcp` middleware group. Stateless: no session middleware, no cookies, JSON responses. No stdio command.
- **Authentication:** the existing `lychee` guard and API token. A new middleware (`mcp_access`) answers 401 with `WWW-Authenticate: Bearer` when no user is resolved and 403 when the user may not use MCP (ADR-125-02). OAuth is left to a follow-up feature.
- **Enablement:** `features.mcp` (`MCP_ENABLED`, default `false`) and `features.v8` (`V8_ENABLED`), checked by the existing `feature:mcp` and `feature:v8` middleware (501 when either is off). v8 is required because the read tools use the v3 listing requests, which refuse without it (Feature 109, ADR-109-01); the requirement goes away with the v8 flag once v7 is retired.
- **Request bridge:** a tool never re-implements validation or authorization. `App\Mcp\Support\RequestBridge` creates the REST route's `BaseApiRequest` subclass from the tool arguments (argument names = `RequestAttribute` keys), attaches the container, redirector and user resolver, and calls `validateResolved()`. The tool then calls the same action as the controller. Read tools bridge the v3 listing requests (owner directive: v2 is to be retired) and call the v3 controllers, so their results follow v3: whole album lists, photos per date bucket, search capped with a truncation flag. Only the reads v3 does not cover yet stay on v2 requests (a photo's details without an album, tags), and the writes stay on v2 requests, as v3 has none. Controller-only logic (photo rename, tags, highlight, rating metadata embedding) moves into actions used by both.
- **Errors:** an MCP base tool converts Lychee exceptions with a 4xx status into tool error results carrying their message; `laravel/mcp` turns other exceptions into a generic message and reports them.

## Consequences

### Positive
- One source of truth for access rules: a fix to a REST request applies to MCP too.
- Protocol compliance, version negotiation and test helpers come from the Laravel-maintained package.
- Stateless requests suit Octane workers and need no session storage.

### Negative
- New dependency with a fast-moving API (`laravel/mcp` 1.0 → 1.3 in under a year).
- Web connectors that require OAuth (claude.ai, ChatGPT) cannot connect.
- Building a `FormRequest` outside the HTTP kernel relies on Laravel's `FormRequest` setup staying stable; covered by unit tests on the bridge.
- Installs that still run v7 cannot use MCP until they turn on v8.

## Alternatives Considered

- **Hand-written JSON-RPC controller:** no dependency, but Lychee owns protocol compliance and spec revisions.
- **`php-mcp/laravel`:** feature-rich, but third-party and overlapping with the official package.
- **Stdio artisan command as well:** a second login path that picks a user with no credential; rarely useful in Docker.
- **OAuth 2.1 now (Passport):** every client could connect, but a second dependency, new tables and a consent screen roughly double the feature.
- **Tools calling policies directly:** simpler tools, but every access rule would exist twice.
- **Read tools on the v2 listing requests:** no v8 requirement, but tied to the API that is to be retired.
- **Moving the v8 gate from the v3 requests to the v3 routes:** MCP independent of the front end, but about 20 request classes of Feature 109 change (Q-125-09 B).

## Security / Privacy Impact

- No new credential: the API token keeps its full user rights, but the MCP tool set is limited (ADR-125-02).
- New endpoint is off by default and limited to users granted the right.
- No session or cookie is read, so a browser session cannot be used against `/mcp` (no CSRF surface). `laravel/mcp`'s `ValidateOrigin` middleware rejects cross-origin browser requests.

## Operational Impact

- Operators set `MCP_ENABLED=true` (with `V8_ENABLED=true`) and grant `may_use_mcp` to the users who need it.
- Tool server errors appear in the Laravel log through `report()`.

## Links

- Related spec sections: `docs/specs/4-architecture/features/125-mcp-server/spec.md#functional-requirements` (FR-125-01 … 03, FR-125-10, NFR-125-01, NFR-125-02)
- Related ADRs: ADR-125-02, ADR-109-01 (v3 requests gated by `features.v8`)
