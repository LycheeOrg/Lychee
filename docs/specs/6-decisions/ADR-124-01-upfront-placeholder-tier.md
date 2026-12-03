# ADR-124-01: Whole-album placeholder tier loaded upfront

- **Status:** Accepted (amended 2026-12-03: client walk simplified to a flat `offset`/`limit` top-to-bottom slice — viewport-aware ordering and bucket windows dropped; see the Decision and Consequences below)
- **Date:** 2026-12-02
- **Related features/specs:** Feature 124 (docs/specs/4-architecture/features/124-tile-placeholders/spec.md), Feature 102 (docs/specs/4-architecture/features/102-asset-endpoint-speedup/spec.md), Feature 064 (docs/specs/4-architecture/features/064-photo-listing-struct-of-arrays/spec.md)
- **Related open questions:** Q-124-01 … Q-124-13

## Context

v8 lists an album's photos in three tiers (Features 064/065): buckets and ratios for the whole album, then direct tile URLs for the tiles about to render (`Photos/urls`, Feature 102, ADR-102-01), then details on demand. A tile shows a "no image" icon until its URL is known, then the image downloads. Viewers with secure links or signed URLs get no direct URL and load every tile through `/Asset`, the slowest path.

The placeholder size variant (`SizeVariantType::PLACEHOLDER`, behind `low_quality_image_placeholder`) is a 16 px webp stored as base64 (at most 252 characters) in `size_variants.short_path`. It has no file, no signing, no watermark and no S3 copy. v2 sends it inside every photo resource. No v3 photo tier sends it.

The owner wants tile rectangles drawn with a blurred placeholder before `Photos/urls` or `Photos/details` is asked for them, so a user scrolling quickly sees placeholders, not icons.

## Decision

A new v3 tier, `GET /api/v3/Albums/{album_id}/Photos/placeholders`, returns the placeholders of the album's photos visible to the viewer, for the whole album or for a set of buckets (`bucket_ids[]`, as the ratios tier), optionally sliced by `offset`/`limit` (at most 1,000 photos, counted in display order with photos that have no placeholder, so slices line up with the bucket counts). The v8 client asks for them when the album opens, without waiting on them: the layout renders from the ratios tier as before, and each tile shows its placeholder as soon as it is in memory, until its own image has loaded.

The v8 client walks a source (an album, or `timeline`) by flat `offset`/`limit` slices of at most 1,000 photos, top-to-bottom in display order, one request at a time (Q-124-06, Q-124-12). It needs only the source's photo count: an album's from the ratios tier, the timeline's from the sum of the bucket counts — buckets play no part in the slicing, and the client sends no `bucket_ids[]` (the server still accepts the parameter; the client no longer uses it). The timeline's walk covers the whole library in the background (Q-124-05, Q-124-07). The answer is parallel `ids[]` and `placeholders[]` arrays, like the other v3 tiers (Q-124-02). The client keeps placeholders by photo id for the page's lifetime, never clearing them (not even on a viewer change, which only resets the completed-window records), and remembers completed windows, so revisits cost nothing; it uses no HTTP client cache for this tier (Q-124-09, Q-124-13).

> **Amendment (2026-12-03).** The original decision ordered the walk around the viewport (visible windows first, then outward, a bucket brought into view jumping the queue) and built windows from runs of consecutive buckets (or slices of a larger bucket), starting as soon as `Photos/buckets` answered. The owner dropped viewport-aware ordering as not worth its complexity; bucket-aligned windows existed only to serve that ordering, so they went with it. The walk is now the flat top-to-bottom `offset`/`limit` slice described above, started once the photo count is known (the ratios tier on an album). The server tier is unchanged. Trade-off: on a deep-linked timeline or album, the viewport's placeholders arrive after the slices above them, instead of first; the real tile images still load viewport-first through the unchanged `Photos/urls` tier.

The tier authorizes the album and resolves the photos like the other `/Photos` tiers (`ResolvesPhotoSource`), and answers nothing when `low_quality_image_placeholder` is off; `Gallery::Init` exposes the setting so the client does not ask at all (Q-124-04).

## Consequences

### Positive
- Placeholders are known before any tile scrolls into view, whatever the URL tier does.
- The ratios tier stays as lean as Features 064/065 made it, and the layout never waits for placeholders.
- Viewers on `/Asset` (secure links, signed URLs) get placeholders too: the tier does not depend on direct URLs.
- Placeholders do not expire, so the tier is cached on the server (managed cache, per-album and per-bucket tags) and kept in the client store for the page's lifetime.

### Negative
- Every album open pays for the placeholders of every photo, scrolled to or not. This departs from ADR-102-01's "payload grows with what is viewed". Measured on 7,000 distinct placeholders encoded like `PlaceholderEncoder` from random crops of the test sample photos (median 120 base64 characters): 1.04 MB raw, 539 KB gzip (79 B per photo), against 229 KB gzip for the ratios tier (ADR-102-01); one 1,000-photo window is 149 KB raw, 78 KB gzip.
- More requests per album open: one per 1,000-photo slice.
- On the timeline, the background walk downloads the placeholders of the whole library on each visit (about 7.7 MB gzip for 100,000 photos at the measured 79 B per photo; cached afterwards) and keeps them in memory.
- The walk is not viewport-aware (amended 2026-12-03): on a deep-linked view the viewport's placeholders are not fetched first. A small queue is still maintained (one request in flight, completed slices remembered).

## Alternatives Considered

- **Placeholders in the ratios tier:** placeholders at first render with no extra request, but the layout waits for the extra bytes on every open, the ratios query gains a join, and they cannot be cached or skipped apart from the ratios.
- **Placeholders in `Photos/urls`:** only viewed tiles pay, but the placeholder arrives with the URL, so it does not meet the goal. The URL store's "no direct URLs" switch would also have to stop applying to placeholders.
- **A per-batch placeholder endpoint sent with `Photos/urls`:** independent of direct URLs, but the same timing as `Photos/urls` and twice the requests.

## Security / Privacy Impact

- No new exposure: the tier answers only for photos the viewer may already list in that album, under the same authorization as the ratios tier. v2 already sends the same placeholders inside every photo resource.
- A placeholder is a 16 px image: it reveals no more than the blurred tile shown before the thumbnail.
- After a logout, placeholders fetched for the previous viewer stay in the page's memory; they are only drawn on tiles the current viewer's listing returns.

## Operational Impact

- One query per album open (`size_variants` of type placeholder for the visible photos), cached by the managed cache when enabled.
- Photos encoded while `low_quality_image_placeholder` was off have no placeholder; the existing `lychee:encode_placeholders` command and the size-variant maintenance backfill them.

## Links

- Related spec sections: `docs/specs/4-architecture/features/124-tile-placeholders/spec.md#functional-requirements`
- Related ADRs: ADR-102-01
