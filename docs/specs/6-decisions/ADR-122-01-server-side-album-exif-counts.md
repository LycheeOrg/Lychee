# ADR-122-01: Album EXIF counts computed on the v3 photo tier

- **Status:** Accepted
- **Date:** 2026-11-30
- **Related features/specs:** Feature 122 (docs/specs/4-architecture/features/122-album-exif-statistics/spec.md), Feature 064 (photo listing Struct-of-Arrays), Feature 109 (v8 Struct-of-Arrays only)
- **Related open questions:** Q-122-01, Q-122-02, Q-122-03

## Context

The album statistics drawer counted lens, shutter, aperture, ISO and model over the photos loaded in the browser. Since Feature 109, v8 loads photos as Struct-of-Arrays tiles that carry no EXIF until the tier-3 `details` endpoint is called for them, and that tier is fetched per photo on demand (Feature 065, G5). The drawer therefore shows empty tables.

Fetching `details` for every photo when the drawer opens would work, but it moves every photo's size variants, palette and statistics to the browser to count five columns, in GET requests of up to 300 ids each.

## Decision

A new endpoint, `GET /api/v3/Albums/{album_id}/Photos/statistics`, counts the five fields in SQL and the v8 drawer reads it.

- It sits with the Feature 064 photo tiers in `PhotoChildrenController` and reuses `ResolvesPhotoSource::resolvePhotoQuery()`, so it counts exactly the photos the album page lists (direct photos, upload-validation filter for non-admins).
- One `GROUP BY` query per field, images only, empty values skipped. Keys are formatted in PHP as `PreformattedPhotoData` formats them; keys that format alike are merged.
- The response is one `{ keys, counts }` pair per field, following the v3 Struct-of-Arrays shape (ADR-0009).
- Same rights as `Statistics::totalAlbumSpace` (SE, logged in, album access), plus the `features.v8` gate of the v3 photo tiers. Regular albums only.
- v7 keeps counting in the browser.

## Consequences

### Positive
- The drawer works for albums of any size with one small request.
- Visibility rules are shared with the listing, so the counts match the photos the user can see.

### Negative
- v7 and v8 count differently: v7 counts the pages it has loaded, v8 counts the whole album.
- The label formatting now lives on the server for this endpoint while the v3 `details` tier returns raw values.

## Alternatives Considered

- **Fetch `details` for every photo when the drawer opens.** No backend change, but heavy for large albums and the long GET URLs can exceed server request-line limits.
- **Count the album and its descendants (Q-122-01 B).** Matches the total card, but needs visibility filtering over the subtree and changes what the tables mean. Rejected.
- **v2 `Statistics::exifCounts` (Q-122-02 B).** Sits with the other statistics routes, but would have to rebuild the photo visibility rules. Rejected.
- **Feature 085 Insights (`GET /api/v3/Insights?album_id=`).** Already counts devices and lenses, but over the album tree, for the owner only, and as part of a much larger computation. Not a fit for the drawer.

## Security / Privacy Impact

- Gated by `display_exif_data` like the `details` tier: when off, the endpoint returns no EXIF.
- No new trust boundary: album access goes through `AlbumPolicy::CAN_ACCESS`, photo visibility through `resolvePhotoQuery()`.

## Operational Impact

- Five indexed grouped queries per drawer opening. Not cached (Feature 122 N-122-03).

## Links

- Related spec sections: `docs/specs/4-architecture/features/122-album-exif-statistics/spec.md#functional-requirements`
- Related ADRs: ADR-0009, ADR-109-01
