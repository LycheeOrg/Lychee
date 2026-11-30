# ADR-125-02: MCP access right and tool scope

- **Status:** Accepted
- **Date:** 2026-11-30
- **Related features/specs:** Feature 125 (docs/specs/4-architecture/features/125-mcp-server/spec.md), Feature 118 (share rights decoupling)
- **Related open questions:** Q-125-04, Q-125-05, Q-125-07

## Context

An MCP client acts with the user's API token, which carries every right of that user. The client is driven by a language model, so the operator should decide who may connect, and the tool set should leave out actions that cannot be undone or that reach other people.

## Decision

- **Right:** new `users.may_use_mcp` boolean, default `false`, granted by admins in the user forms (v7 and v8) and by `lychee:create_user --may-use-mcp`. Admins may always use MCP. Users created by OAuth or LDAP do not get it.
- **Tool scope:** read tools (albums, search, photo details, tags, people) and metadata writes only: photo title, description, tags, rating and highlight, album creation, photo move and copy. No delete, upload, import, sharing, album properties, admin or user management tools.
- **Images:** read results carry size variant URLs; one `get_photo_image` tool returns a single variant up to `medium` (max 5 MB) as MCP image content, from the same file the gallery serves (watermark aware).
- Every tool keeps the rights of the matching REST route (ADR-125-01, request bridge).

## Consequences

### Positive
- The operator opts each user in, so an existing token does not silently gain a new use.
- A model cannot delete photos, share albums or change settings through MCP.
- The model can look at a photo when it needs to, without filling its context with images.

### Negative
- A new user right means a column, a migration and changes in both admin UIs.
- Library clean-up that needs deletion still requires the gallery.

## Alternatives Considered

- **Any token holder:** no new right, but the admin cannot allow the REST API and forbid MCP.
- **Anonymous guest access:** public galleries browsable by any client, but a new scrapeable surface.
- **Read-only scope:** safest, but the assistant cannot organise anything.
- **All writes:** REST parity, but destructive actions driven by a model.
- **No image content / thumbnails in every result:** either the model never sees photos, or results grow too large.

## Security / Privacy Impact

- Destructive and outward-facing actions stay out of the MCP surface.
- Photos are returned only when `PhotoPolicy::CAN_SEE` allows it, and only up to `medium`, never the original.

## Operational Impact

- Admins grant `may_use_mcp` per user; the users list shows who has it.

## Links

- Related spec sections: `docs/specs/4-architecture/features/125-mcp-server/spec.md#functional-requirements` (FR-125-04 … 09)
- Related ADRs: ADR-125-01, ADR-118-01
