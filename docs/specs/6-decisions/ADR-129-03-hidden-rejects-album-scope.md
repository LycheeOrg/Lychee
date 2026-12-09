# ADR-129-03: Rejected photos are hidden per album, through one album-photos scope

- **Status:** Accepted
- **Date:** 2026-12-06 (amended 2026-12-06 by Q-129-22: instance setting only, counts include rejects; amended 2026-12-07 by Q-129-28: hiding on every edition; by Q-129-33 and Q-129-34: visitors are guests, the setting is Pro to change; amended 2026-12-09 by Q-129-41 … 43: the culling switch turns hiding off with the rest of culling)
- **Related features/specs:** Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md)
- **Related open questions:** Q-129-06, Q-129-12, Q-129-13, Q-129-14, Q-129-15, Q-129-16, Q-129-20, Q-129-22, Q-129-26, Q-129-28, Q-129-33, Q-129-34, Q-129-41, Q-129-42, Q-129-43

## Context

Feature 129 lets curators reject a photo within one album (ADR-129-01) and adds a setting to hide rejected photos. The setting is one instance config; an album override was built first and removed (Q-129-22). A rejection is per album: the same photo can be rejected in X and kept in Y.

Lychee serves "the photos of album X" from several places, each with its own query: the v3 listing tiers (`buckets`, ratios, `details`, `urls`, `placeholders`, `statistics`), album download (`ZipController`, `ZipChunkCount`), the album map header (`ResolvesMapPhotoSource`), the Frame/slideshow with an album (`FrameController::random`), the album embed (`EmbedController::getAlbum`) and RSS items linking into an album (`RSS\Generate`). The v8 photo view opens `/gallery/{album}/{photo}` only when the photo is in the album's loaded list.

## Decision

1. The setting has three values: `shown` (default), `hidden_from_visitors`, `hidden_from_everyone`. One instance config (level 2: Pro to change, applied on every edition, Q-129-34) sets it for every album; albums carry no value of their own (Q-129-22).
2. "Visitors" are guests: not logged in, whatever their culling rights (Q-129-33). With `hidden_from_visitors` the server leaves rejects out for guests; logged-in viewers receive them. With `hidden_from_everyone` the server leaves them out for everyone who does not receive the album's culling values (`culling_visibility`, Q-129-32), since the browser can only hide a reject it can identify; those who receive the values get the rejects and the browser hides them (`PhotosState.filteredPhotos`, neighbours linked over the filtered list) until "Show rejected" is on or the Rejected filter is chosen.
3. One shared query scope, "photos of album X as this viewer sees them", is applied by every source above and by the others the review found: the v2 album listing (`Album::photos`, used by v7 and by v8 with a tag or person filter), Flow (v2 and v3), `FrameController::get`, the v2 `/Map?album_id` (`PositionData`) and adding an album to the shop basket (`BasketService`). Views that include descendants judge each photo by its own album's row. Hiding stops at the album: the photo stays visible in its other albums, smart albums, search, timeline and the global map. Album date range, size, tags, people, RSS categories, `Photo/{id}/albums`, search `album_ids` and an explicit rejected cover or header still reflect the photo (accepted).
4. `num_photos` counts every photo of the album, rejects included, whatever the setting (Q-129-22). Only the automatic cover skips rejects, so a cull change to or from `rejected` reruns the album's stats job; a change of the setting flushes the photo listings and recomputes nothing.
5. A direct link to a hidden reject inside its album does not open it, like any photo id not in the album.
6. Hiding does not depend on the edition (Q-129-28 A, superseding Q-129-14 B): without Pro no photo can be rejected and the setting cannot be changed (Q-129-34 A), but stored rejects stay hidden as the stored setting says and off the automatic cover (Q-129-26).
7. An instance switch, `culling_enabled` (level 2, category `Mod Pro`, off by default, Q-129-42 A), turns culling off altogether (Q-129-41 A): while it is off nobody sets or receives cull statuses and colour labels, admins included, the search tokens match nothing, and the scope reads the hide setting as `shown`, so nothing is hidden. Stored values are kept and carried by move, copy and merge. The automatic cover keeps skipping stored rejects whatever the switch, so changing it reruns no stats job. `culling_visibility` and `rejected_photos_visibility` move to `Mod Pro` and require the switch; `highlight_visibility` stays in Gallery (Q-129-43 A).

## Consequences

### Positive
- A visitor never gets a hidden reject through the album, whatever the entry point.
- One scope to test instead of one rule per source.
- Whoever receives the culling values never loses track of a rejected photo.

### Negative
- Every album-scoped photo source must use the scope; a new source added later must too (noted in the knowledge map).
- Visitors see fewer photos than `num_photos` says while rejects are hidden.
- One setting for the whole instance: an owner cannot present one album differently.
- Links shared before a photo was rejected stop working inside that album.
- A non-Pro instance hides stored rejects it can neither un-reject nor stop hiding (Q-129-34).
- Turning the switch off shows hidden rejects to visitors again, and a stored reject still never becomes the automatic cover, with nothing on screen to say why (Q-129-41).

## Alternatives Considered

- **Hide also outside the album when every album of the photo hides it** (Q-129-12 B): rejects disappear everywhere; needs a second derived column and touches every album-less listing.
- **Only the listing tiers and the count** (Q-129-15 B): smaller; visitors could still download, embed or see on the map photos the album page hides.
- **Open direct links through an extra fetch** (Q-129-16 B): old links keep working; a second loading path and a visible reject inside the album.
- **Album override of the instance setting** (Q-129-06 as first recorded, Q-129-22 B): per-album control; an extra column, drawer entry and per-album subquery, and a stats recompute fan-out whenever the instance value changes.
- **Nothing hidden without Pro** (Q-129-14 B, superseded by Q-129-28): no trace of culling without Pro; a lapsed licence exposes the rejects the owner hid.
- **A switch that only stops writing** (Q-129-41 B): stored rejects stay hidden whatever the switch; albums with stored values keep their badges and filters, so off is not off.
- **A switch in v8 only** (Q-129-41 C): no server change; the API, v7 and MCP ignore it.

## Security / Privacy Impact

- Hiding is a presentation choice, not access control: the photo remains reachable to anyone who may see it through other albums, search, the timeline or the global map.
- The server never sends hidden rejects to visitors in album-scoped responses.

## Operational Impact

- Changing the setting flushes the photo listings only; no stats recompute fans out. Changing the switch also flushes the album listings (`can_cull` in the rights), still without a recompute.
- No new index expected: the hiding condition reads the `photo_album` row the album queries already join.

## Links

- Related spec sections: `docs/specs/4-architecture/features/129-album-photo-culling/spec.md` FR-129-15, FR-129-16, FR-129-18, FR-129-21, S-129-21, S-129-24 … 27, S-129-36, S-129-37
- Related ADRs: ADR-129-01, ADR-129-02
- Related issues / PRs: —
