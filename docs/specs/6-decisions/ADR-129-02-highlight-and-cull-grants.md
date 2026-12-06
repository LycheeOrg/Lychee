# ADR-129-02: Highlight and cull are album permissions; `photos_star_visibility` is removed

- **Status:** Accepted
- **Date:** 2026-12-06
- **Related features/specs:** Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md), Feature 072 (move grant, ADR-0011)
- **Related open questions:** Q-129-03, Q-129-04, Q-129-11

## Context

Highlight moves from the photo to the photo-in-album (ADR-129-01), and Feature 129 adds culling (cull status, colour label) on the same row. Today one instance setting, `photos_star_visibility` (`anonymous`, `authenticated`, `editor`), decides who may highlight anywhere; it feeds `PhotoPolicy::canHighlight`, the global `AlbumPolicy::canHighlight` and `RootAlbumRightsResource::$can_highlight`, which v7 and v8 read in a dozen places. With state per album, an instance-wide rule cannot express "this client may pick in this album only".

Lychee already has per-album rights as grants on `access_permissions` (user, group and public rows), and Feature 072 added `grants_move` the same way (ADR-0011).

## Decision

1. `access_permissions` gains `grants_highlight` and `grants_cull` (boolean, default false), on user, group and public permissions. User and group grants are set through the sharing endpoints; public grants through the owner-only protection policy.
2. Order: admin > owner > edit > highlight / cull. Whoever `AlbumPolicy::CAN_EDIT` allows may highlight and cull; otherwise a `grants_highlight` or `grants_cull` on the user's, a group's or the public permission of the album gives that right alone. Highlight and cull do not imply each other.
3. Culling is Pro: `can_cull` is false and `grants_cull = true` is refused (422, `BooleanRequireSupportRule` with `Status::PRO_EDITION`) on other editions; stored grants are kept.
4. Cull status and colour labels are readable by everyone who may highlight or cull in the album.
5. `photos_star_visibility` is removed. A migration converts its value once: `anonymous` → `grants_highlight` on every permission, public included; `authenticated` → on every user and group permission; `editor` → none. The config, `PhotoHighlightVisibilityType`, the global `canHighlight` and `RootAlbumRightsResource::$can_highlight` go; the frontends read the album's `can_highlight`.

## Consequences

### Positive
- One rule for who may write per-album state, managed where owners already manage access.
- Client proofing over a link: a guest can pick in one album through `grants_cull` on its public permission.
- Albums shared before the upgrade keep the behaviour the instance setting gave them.

### Negative
- Albums shared after the upgrade start without highlight rights for non-editors until the owner ticks the grant; there is no instance-wide switch any more.
- Two more grant columns flow through every grant-carrying class (about 30 files, the Feature 072 list).
- Guests holding `grants_cull` on a public permission write shared album state.

## Alternatives Considered

- **Highlight keeps `photos_star_visibility` checked against the album, culling needs edit** (Q-129-03 A): no schema change for rights; no per-album delegation.
- **Everything needs edit** (Q-129-03 B): simplest; loses guest and user highlighting.
- **Remove the setting without conversion** (Q-129-11 B): simplest migration; instances that let users or guests highlight lose it.
- **Keep the setting as an instance-wide extra** (Q-129-11 C): one switch opens highlighting everywhere; two rules, and the grant means nothing under `anonymous`.

## Security / Privacy Impact

- Granting stays bound by the existing rules on who may give which grant; the public permission stays owner-only.
- Culling values become readable by holders of either grant, including guests when granted on the public permission.
- The upgrade may add `grants_highlight` to public permissions (`anonymous`), matching what guests could already do.

## Operational Impact

- One migration adds the columns, converts the setting and deletes the config row; reversible (rollback restores the config at `editor`).
- Rights stay resolved once per album per request; the search tokens need an SQL twin of the read rule, pinned by a parity test.

## Links

- Related spec sections: `docs/specs/4-architecture/features/129-album-photo-culling/spec.md` FR-129-07, FR-129-08, FR-129-15, FR-129-20, NFR-129-06
- Related ADRs: ADR-129-01, ADR-0011
- Related issues / PRs: —
