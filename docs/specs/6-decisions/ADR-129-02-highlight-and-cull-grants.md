# ADR-129-02: Highlight and cull are album permissions; `photos_star_visibility` is removed

- **Status:** Accepted
- **Date:** 2026-12-06 (amended the same day after Q-129-18 … 21, Q-129-24 and Q-129-25; amended 2026-12-07 after Q-129-32 and Q-129-34: reading culling values follows an instance setting; amended 2026-12-08 after Q-129-36 and Q-129-37: a display-only highlight visibility setting)
- **Related features/specs:** Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md), Feature 072 (move grant, ADR-0011)
- **Related open questions:** Q-129-03, Q-129-04, Q-129-11, Q-129-18, Q-129-19, Q-129-20, Q-129-21, Q-129-24, Q-129-25, Q-129-32, Q-129-34, Q-129-35, Q-129-36, Q-129-37

## Context

Highlight moves from the photo to the photo-in-album (ADR-129-01), and Feature 129 adds culling (cull status, colour label) on the same row. Today one instance setting, `photos_star_visibility` (`anonymous`, `authenticated`, `editor`), decides who may highlight anywhere; it feeds `PhotoPolicy::canHighlight`, the global `AlbumPolicy::canHighlight` and `RootAlbumRightsResource::$can_highlight`, which v7 and v8 read in a dozen places. With state per album, an instance-wide rule cannot express "this client may pick in this album only".

Lychee already has per-album rights as grants on `access_permissions` (user, group and public rows), and Feature 072 added `grants_move` the same way (ADR-0011).

## Decision

1. `access_permissions` gains `grants_highlight` and `grants_cull` (boolean, default false), on user, group and public permissions. User and group grants are set through the sharing endpoints; public grants through the owner-only protection policy. Giving either needs edit rights (`may_edit`), as for `grants_edit`. Both fields are required in every request (Q-129-24): the v8 forms send the values shown, the v7 forms send false.
2. Order: admin > owner > edit > highlight / cull. Whoever `AlbumPolicy::CAN_EDIT` allows may highlight and cull (an owner only with the `may_edit` user right, as for every other content right; without it the owner needs a grant like anyone else); otherwise a `grants_highlight` or `grants_cull` on the user's, a group's or the public permission of the album gives that right alone. Highlight and cull do not imply each other. Every write also needs access to the album (`CAN_ACCESS`: a locked album must be unlocked).
3. Culling is Pro: `can_cull` is false and `grants_cull = true` is refused (422, `BooleanRequireSupportRule` with `Status::PRO_EDITION`) on other editions, a stored true included: the grants stay in the database without effect until the next save of their share or visibility dialog, which sends false without Pro (Q-129-25).
4. Who reads cull statuses and colour labels is no grant's business: one instance setting, `culling_visibility` (level 2, Pro to change, applied on every edition), names `anonymous` (anyone who may access the album), `authenticated` (logged-in users who may access it) or `editor` (default: users who may edit it, `CAN_EDIT`); admins always read them (Q-129-32 B, Q-129-34 A, superseding Q-129-04 A and Q-129-20 A). `grants_cull` and `grants_highlight` are write rights only: a culler outside the setting's audience sets values without seeing them.
5. Who sees highlights is display only (Q-129-36 A, Q-129-37 A): `highlight_visibility` (same levels as `culling_visibility`, default `editor`, level 2) gives the album right `can_see_highlight`, which shows the ⚑ thumbnail flag and the highlighted filter; `grants_highlight` holders keep seeing the state they toggle through `can_highlight`. `is_highlighted` reaches anyone who sees the photo, as before Feature 129: sort order, flag buckets, covers and the Highlighted smart album reveal highlights anyway.
5. `photos_star_visibility` is removed. A migration converts its value once: `anonymous` → `grants_highlight` on every permission, public included; `authenticated` → on every user and group permission, not on public ones (logged-in users lose highlighting in albums they reach only through public access until the owner ticks the guest grant); `editor` → none. The config, `PhotoHighlightVisibilityType`, the global `canHighlight` and `RootAlbumRightsResource::$can_highlight` go; the frontends read the album's `can_highlight`.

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
- **Owner always may, whatever `may_edit`** (Q-129-18 B): matches "owner above edit" literally; highlight and cull would be the only content rights `may_edit` does not control.
- **`authenticated` also converted onto public permissions** (Q-129-19 B): logged-in users keep highlighting everywhere; guests gain it in every public album.

## Security / Privacy Impact

- Granting stays bound by the existing rules on who may give which grant; the public permission stays owner-only.
- Culling values become readable by holders of `grants_cull`, including guests when granted on the public permission.
- Copying with a source album the caller may not access is refused, and linking carries the values whoever links (Q-129-35): a user outside `culling_visibility`'s audience who copies photos into an album they edit may read the source's values there (accepted).
- The upgrade may add `grants_highlight` to public permissions (`anonymous`). Guests could already highlight there, and that is all the grant gives them: they do not read culling values or see hidden rejects (Q-129-20 A).

## Operational Impact

- One migration adds the columns, converts the setting and deletes the config row; reversible (rollback restores the config at `editor`).
- Rights stay resolved once per album per request; the search tokens need an SQL twin of the read rule, pinned by a parity test.

## Links

- Related spec sections: `docs/specs/4-architecture/features/129-album-photo-culling/spec.md` FR-129-07, FR-129-08, FR-129-15, FR-129-20, NFR-129-06
- Related ADRs: ADR-129-01, ADR-0011
- Related issues / PRs: —
