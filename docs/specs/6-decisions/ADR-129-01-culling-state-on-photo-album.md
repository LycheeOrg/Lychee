# ADR-129-01: Highlight and culling state live on the photo-in-album; `photos.is_highlighted` is derived

- **Status:** Accepted
- **Date:** 2026-12-06
- **Related features/specs:** Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md), Feature 092 (docs/specs/4-architecture/features/092-bucketing-refactor/spec.md)
- **Related open questions:** Q-129-01, Q-129-02

## Context

A photo can be linked into several albums through the `photo_album` pivot (Feature 064, copy in `MoveOrDuplicate`). Its highlight is one `photos.is_highlighted` flag, yet highlight drives behaviour that belongs to one album: the album's automatic cover (`Thumb`, `RecomputeAlbumStatsJob`), its sort order, and the `photo_album.bucket_key` of its rows (Feature 092 already stores that key per pivot row for this reason). Highlighting a photo for one album changes every other album it is in, and `SetHighlighted` recomputes the bucket keys of all of them.

Feature 129 also adds culling values, cull status (picked, rejected) and colour label, which are decisions about a photo within one selection: a pick in a client selection is not a pick in a portfolio.

Many readers have no album: unsorted photos (no pivot row), smart, tag and person albums, search, timeline, map, Insights, MCP and the Highlighted smart album. They read `photos.is_highlighted`, which is covered by five indexes on `photos`.

## Decision

1. `photo_album` gains `is_highlighted` (boolean, default false), `cull_status` (integer: `-1` rejected, `0` unflagged by default, `1` picked; not null, Q-129-23) and `colour_label` (`red`, `yellow`, `green`, `blue`, null). One shared value per photo-in-album; no per-user state.
2. Every album-scoped reader (album listing, sort, bucket key, cover) uses the row through which the photo belongs to the album: for album X, X's row for photos directly in X, a descendant's row for photos only in that descendant. The automatic cover is looser (Q-129-27): it reads every row of X and its descendants on its own, so a photo in X and in a descendant counts through either row, which keeps the cover query free of a correlated subquery.
3. `photos.is_highlighted` stays, as a derived value: true when at least one `photo_album` row of the photo is highlighted. Only the code that writes `photo_album` (highlight toggle, move, copy, unlink, album delete, photo delete) updates it; nothing sets it directly. Album-less readers keep reading it unchanged and only display it.
4. Highlighting needs a regular album: unsorted photos cannot be highlighted, and the Highlighted smart album is no longer an upload target.
5. Move, copy (with `from_id`) and merge carry the three values to the destination row (Q-129-07, Q-129-17); re-linking a photo already in the album (re-upload, import, copy without a source) keeps the existing row. A copy naming a source the caller may not access is refused (403); the highlight is carried from an accessible source, cull status and colour label only for a caller who receives the source's culling values (`culling_visibility`, Q-129-32), otherwise they start clean (Q-129-21 B).
6. The migration copies each highlighted photo's flag onto all its pivot rows, then recomputes the derived column (highlighted unsorted photos lose their highlight).

## Consequences

### Positive
- Highlighting in one album never changes another; a toggle recomputes one bucket key.
- Album listings get the three values from the pivot row they already join: no extra join, one cache entry per album.
- The Highlighted smart album, search, Insights, sorting in smart albums and the existing `photos` indexes keep working unchanged.

### Negative
- Two copies of highlight: every write path on `photo_album` must keep `photos.is_highlighted` in step (one test per path, NFR-129-02).
- Unsorted photos can no longer be highlighted.
- State is shared: two curators of one album overwrite each other; per-user picking (client proofing with separate choices) needs another table later.

## Alternatives Considered

- **Per user per album table** (Q-129-01 B): independent picks per person; costs a viewer-keyed join, per-user caches and cleanup on deletes.
- **No column on `photos`** (Q-129-02 B): single source of truth, no leak; costs a correlated `EXISTS` with access checks in every album-less listing, slow highlight sorting in smart albums, and the five indexes.
- **Derived column plus own highlight for unsorted photos** (Q-129-02 C): keeps highlighting unsorted photos; makes the column mean two things and complicates moves.

## Security / Privacy Impact

- A visitor can see a photo as highlighted (flag only) because it is highlighted in an album the visitor cannot see. The album itself is not revealed.
- Cull status and colour labels are never exposed by album-less readers; within an album they are sent only to users with highlight or cull rights (FR-129-08).

## Operational Impact

- One migration touches every `photo_album` row of highlighted photos and recomputes `photos.is_highlighted`; it runs in chunks (NFR-129-03).
- No new indexes on `photos`. `photo_album` gains `(album_id, is_highlighted)` only if the cover query plan on MySQL scans `photo_album` for a large album (checked in T-129-17).

## Links

- Related spec sections: `docs/specs/4-architecture/features/129-album-photo-culling/spec.md` FR-129-01 … 06, FR-129-09, FR-129-10, NFR-129-01, NFR-129-02
- Related ADRs: ADR-092-01
- Related issues / PRs: —
