# Open Questions – Feature 122

Open questions for [Feature 122](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-122-01~~ | 122 | High | Which photos the EXIF counts cover. Options (A preferred): A) the album's direct photos, B) the album and all its descendants | Resolved (A, FR-122-02, ADR-122-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-122-02~~ | 122 | Medium | Where the endpoint lives and its shape. Options (A preferred): A) v3 `GET /Albums/{album_id}/Photos/statistics`, Struct-of-Arrays per field, B) v2 `GET /Statistics::exifCounts?album_id=`, list of rows per field | Resolved (A, FR-122-01, API-122-01, ADR-122-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-122-03~~ | 122 | Medium | Whether v7 switches to the endpoint. Options (A preferred): A) v7 and v8 both use it and the client aggregation is removed, B) v8 only | Resolved (B, N-122-02) | 2026-11-30 | 2026-11-30 |

## Question Details

### ~~Q-122-01~~ · Photos covered by the EXIF counts

**Resolved 2026-11-30: Option A.** Direct photos only. Recorded in FR-122-02 and ADR-122-01.

**Context.** Since Feature 109, v8 loads album photos as Struct-of-Arrays tiles whose EXIF fields stay empty until tier-3 `details` is fetched per photo, so the drawer's lens, shutter, aperture, ISO and model tables are always empty. The counts move to a server endpoint. Before, the drawer counted the photos loaded on the album page: the album's direct photos (and in v7 only the pages loaded so far). The total card next to it counts the album with its descendants (`Statistics::totalAlbumSpace`).

- **A) Direct photos (recommended).** The photos the album page lists, filtered by the same visibility rules as the v3 photo listing (`ResolvesPhotoSource::resolvePhotoQuery()`).
  - Pros: same set as before, one indexed `photo_album` filter, visibility rules reused as they are.
  - Cons: an album holding only sub-albums shows no EXIF counts.
- **B) Album and descendants.** Every photo in the album's nested-set range.
  - Pros: matches the total card.
  - Cons: needs visibility filtering across the whole subtree (sub-albums the viewer cannot access must be excluded), slower on large trees, and changes what the tables mean.

### ~~Q-122-02~~ · Endpoint location and response shape

**Resolved 2026-11-30: Option A.** v3 `GET /api/v3/Albums/{album_id}/Photos/statistics`, one `{ keys, counts }` pair per field. Recorded in FR-122-01, API-122-01 and ADR-122-01.

- **A) v3 `GET /api/v3/Albums/{album_id}/Photos/statistics` (recommended).** Next to the `buckets`/`ratios`/`details` endpoints, it reuses `ResolvesPhotoSource`. The response holds one Struct-of-Arrays per field: `{ lens: { keys: string[], counts: int[] }, shutter: …, aperture: …, iso: …, model: … }`, sorted by count descending.
  - Pros: v8 is moving to v3. The album resolution and photo visibility used by the listing tiers come for free. The response is compact.
  - Cons: v7 would call a v3 route (v3 routes are not behind the `features.v8` gate unless added).
- **B) v2 `GET /api/v2/Statistics::exifCounts?album_id=`.** Next to `Statistics::totalAlbumSpace`, it reuses `SpacePerAlbumRequest`. The response holds a list of `{ key, value }` rows per field.
  - Pros: sits with the other album statistics endpoints, and the response matches the `DataForTable` shape the drawer already uses.
  - Cons: the photo visibility rules must be rebuilt or imported from the v3 actions, and it adds to the v2 surface.

### ~~Q-122-03~~ · v7 drawer

**Resolved 2026-11-30: Option B.** v8 only; v7 keeps its client aggregation. Recorded in N-122-02.

v7's drawer runs the same client aggregation (`useAlbumsStatistics().getStatistics()`) over `photosStore.photos`. v7 loads full `PhotoResource`s, but paginated, so it only counts the pages loaded so far.

- **A) Both v7 and v8 use the endpoint (recommended).** `getStatistics()` and `PhotoStats` are removed from `albumStatistics.ts`.
  - Pros: fixes v7's page-only counts, and one aggregation remains instead of two.
  - Cons: touches v7, which otherwise works.
- **B) v8 only.** v7 keeps the client aggregation.
  - Pros: smaller change.
  - Cons: two aggregations to maintain, and v7 keeps undercounting paginated albums.
