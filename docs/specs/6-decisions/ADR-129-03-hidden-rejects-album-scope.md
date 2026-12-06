# ADR-129-03: Rejected photos are hidden per album, through one album-photos scope

- **Status:** Accepted
- **Date:** 2026-12-06
- **Related features/specs:** Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md)
- **Related open questions:** Q-129-06, Q-129-12, Q-129-13, Q-129-14, Q-129-15, Q-129-16, Q-129-20

## Context

Feature 129 lets curators reject a photo within one album (ADR-129-01) and adds a setting to hide rejected photos (instance default, album override). A rejection is per album: the same photo can be rejected in X and kept in Y.

Lychee serves "the photos of album X" from several places, each with its own query: the v3 listing tiers (`buckets`, ratios, `details`, `urls`, `placeholders`, `statistics`), the stored count `num_photos` (`RecomputeAlbumStatsJob`), album download (`ZipController`, `ZipChunkCount`), the album map header (`ResolvesMapPhotoSource`), the Frame/slideshow with an album (`FrameController::random`), the album embed (`EmbedController::getAlbum`) and RSS items linking into an album (`RSS\Generate`). The v8 photo view opens `/gallery/{album}/{photo}` only when the photo is in the album's loaded list.

## Decision

1. The setting has three values: `shown` (default), `hidden_from_visitors`, `hidden_from_everyone`. An instance config (Pro level) is the default; `albums.rejected_photos_visibility` (nullable) overrides it.
2. "Visitors" are users who cannot see culling values in the album: not admin, the owner (whatever `may_edit`), `grants_edit` or `grants_cull`; holders of `grants_highlight` only are visitors (Q-129-20 A). Hidden rejects never reach visitors: the server leaves them out. With `hidden_from_everyone`, curators still receive them and the browser hides them (`PhotosState.filteredPhotos`, neighbours linked over the filtered list) until "Show rejected" is on or the Rejected filter is chosen.
3. One shared query scope, "photos of album X as this viewer sees them", is applied by every source above and by the others the review found: the v2 album listing (`Album::photos`, used by v7 and by v8 with a tag or person filter), Flow (v2 and v3), `FrameController::get`, the v2 `/Map?album_id` (`PositionData`) and adding an album to the shop basket (`BasketService`). Views that include descendants judge each photo by its own album's row and that album's effective setting. Hiding stops at the album: the photo stays visible in its other albums, smart albums, search, timeline and the global map. Album date range, size, tags, people, RSS categories, `Photo/{id}/albums`, search `album_ids` and an explicit rejected cover or header still reflect the photo (accepted).
4. `num_photos` is the visitor count; changes to cull statuses in hiding albums, to the album value or to the instance value rerun the stats job of the affected albums.
5. A direct link to a hidden reject inside its album does not open it, like any photo id not in the album.
6. Without Pro, nothing is hidden (Q-129-14 B); stored values are kept.

## Consequences

### Positive
- A visitor never gets a hidden reject through the album, whatever the entry point.
- One scope to test instead of one rule per source.
- Curators never lose track of a rejected photo.

### Negative
- Every album-scoped photo source must use the scope; a new source added later must too (noted in the knowledge map).
- Curators see more photos than `num_photos` says in a hiding album.
- Links shared before a photo was rejected stop working inside that album.
- A lapsed Pro licence makes hidden rejects visible again.

## Alternatives Considered

- **Hide also outside the album when every album of the photo hides it** (Q-129-12 B): rejects disappear everywhere; needs a second derived column and touches every album-less listing.
- **Only the listing tiers and the count** (Q-129-15 B): smaller; visitors could still download, embed or see on the map photos the album page hides.
- **Open direct links through an extra fetch** (Q-129-16 B): old links keep working; a second loading path and a visible reject inside the album.
- **Keep hiding without Pro** (Q-129-14 A): no exposure after a lapse; a non-Pro instance would carry a Pro effect it cannot manage.

## Security / Privacy Impact

- Hiding is a presentation choice, not access control: the photo remains reachable to anyone who may see it through other albums, search, the timeline or the global map.
- The server never sends hidden rejects to visitors in album-scoped responses.

## Operational Impact

- Stats recompute when hiding changes; changing the instance value fans out to every album that inherits it (deduplicated `low` queue, Feature 090).
- No new index expected: the hiding condition reads the `photo_album` row the album queries already join.

## Links

- Related spec sections: `docs/specs/4-architecture/features/129-album-photo-culling/spec.md` FR-129-15, FR-129-16, FR-129-18, S-129-21, S-129-24 … 27
- Related ADRs: ADR-129-01, ADR-129-02
- Related issues / PRs: —
