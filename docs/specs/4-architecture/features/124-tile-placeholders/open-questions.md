# Open Questions – Feature 124

Open questions for [Feature 124](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-124-01~~ | 124 | High | Which v3 call carries the photo tile placeholders, given the owner goal that tiles show a blurred placeholder before `Photos/urls` or `Photos/details` is asked: a new whole-album `Photos/placeholders` endpoint loaded with tier 1+2 (A, owner proposal); tier 2 `Photos` (ratios) (B); `Photos/urls` (C); a per-batch `Photos/placeholders` endpoint (D) | Resolved (A, owner 2026-12-02, spec G1, FR-124-01, FR-124-05, ADR-124-01) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-02~~ | 124 | Medium | Response shape of `Photos/placeholders`: one JSON object photo id → base64 (A, owner phrasing); parallel `ids[]` and `placeholders[]` arrays like the other v3 tiers (B) | Resolved (B, owner 2026-12-02, spec FR-124-01, DO-124-01) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-03~~ | 124 | Medium | When the v8 album store asks: right after `Album::head`, with buckets and ratios (A); in parallel with `Album::head` (B); after the ratios answer (C) | Resolved (A, owner 2026-12-02, spec FR-124-05, FR-124-06) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-04~~ | 124 | Medium | Setting `low_quality_image_placeholder` off: the client always asks and gets an empty answer (A); a new `Gallery::Init` flag lets the client skip the request (B) | Resolved (B, owner 2026-12-02, spec FR-124-02, FR-124-08) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-05~~ | 124 | High | Which pages use the tier: the album page only, timeline excluded (A); album page and timeline, scoped by `bucket_ids[]` (B); album, timeline and search (C) | Resolved (B, owner 2026-12-02, spec G4, N5, FR-124-01, FR-124-07) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-06~~ | 124 | Medium | Very large albums: whole album in one answer, measured on 7,000 photos (A); `bucket_ids[]` windows, the visible buckets first (B); capped by `limit` (C) | Resolved (B, owner 2026-12-02, spec FR-124-01, FR-124-06, NFR-124-03) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-07~~ | 124 | Medium | Timeline (Q-124-05 B, Q-124-06 B): placeholders follow the timeline's own bucket windows, sent with each ratios window (A); visible buckets first, then the whole library in the background (B); each window plus a few neighbouring buckets (C) | Resolved (B, owner 2026-12-02, spec FR-124-07, S-124-18, ADR-124-01) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-08~~ | 124 | Medium | Album page, first placeholder request (Q-124-03 A with Q-124-06 B): as soon as `Photos/buckets` answers, from the top of the album, reordered around the viewport once the layout exists (A); once buckets and ratios have both answered, visible buckets first (B) | Resolved (A, owner 2026-12-02, spec FR-124-05, FR-124-06) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-09~~ | 124 | Medium | Lifetime of stored placeholders on the album page: kept by photo id for the page's lifetime, completed windows remembered per album, forgotten on a mutation refresh (A); cleared when leaving the album (B) | Resolved (A, owner 2026-12-02, spec FR-124-05, NFR-124-04, S-124-21, S-124-22) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-10~~ | 124 | Medium | Background order after the visible windows: outward from the viewport, below first (A); display order from the top (B) | Resolved (A, owner 2026-12-02, spec FR-124-06, S-124-14) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-11~~ | 124 | Medium | Timeline buckets whose ratios have not answered have no photo ids: placeholder shows with the ratios (A); positional answer with `null` gaps fills the rectangles before the ratios (B) | Resolved (A, owner 2026-12-02, spec G2, FR-124-07) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-12~~ | 124 | Medium | Windows larger than 1,000 photos (a big bucket, coarse schemes such as highlighted or mime type, unbucketable sorts): `offset`/`limit` slices within the window (A); one request per bucket whatever its size (B); `photo_ids[]` chunks once the ratios answer (C) | Resolved (A, owner 2026-12-02, spec FR-124-01, FR-124-06, NFR-124-03, S-124-16, S-124-19, S-124-20, ADR-124-01) | 2026-12-02 | 2026-12-02 |
| ~~Q-124-13~~ | 124 | Medium | Client HTTP cache for `Photos/placeholders`: none, the store is the cache (A); cached like ratios, stale up to the client TTL after a mutation (B); registry of issued scope digests cleared by `clearCache()` (C) | Resolved (A, owner 2026-12-02, spec FR-124-04) | 2026-12-02 | 2026-12-02 |

## Question Details

### ~~Q-124-01~~ — Which call carries the photo tile placeholders

**Context.** The placeholder size variant (`SizeVariantType::PLACEHOLDER`, 16 px webp, gated by `low_quality_image_placeholder`) has no file: `PlaceholderEncoder` stores the base64 string, at most 252 characters, in `size_variants.short_path`, and `SizeVariant::getUrlAttribute()` returns it as `data:image/webp;base64,…`. No signing, watermark or S3 applies. v2 sends it inside `size_variants.placeholder` and in `ThumbResource::$placeholder` (album covers). No v3 photo tier sends it, and `AlbumDataResource` lists it as a non-goal for album tiles.

Opening an album on v8 (struct-of-arrays always on, `app-v8.ts`) fetches the photos in three tiers:
1. tier 1+2 for the whole album: `GET /api/v3/Albums/X/Photos/buckets` and `GET /api/v3/Albums/X/Photos` (ids and ratios, `JoinsRatioSizeVariants`)
2. then, for the tiles on screen plus overscan, in batches of 300: `GET /api/v3/Albums/X/Photos/urls` (Feature 102, `QueryPhotoUrls`, already reads `size_variants` by type)
3. tier 3 `Photos/details`, only on click, selection or hover.

`Thumb.vue` shows the "no image" icon while `pending` (URL request in flight), then the direct URL, or `/Asset` through `ThumbAssetService` when there is no direct URL. For viewers with secure links or signed URLs on local disks every direct URL is `null`: `TileUrlsStore` sets `disabled` and stops asking. Those viewers load every tile through `/Asset`, the slowest path, where a placeholder helps most. Search has no URL source (`tileUrlSource()`), so it never calls `Photos/urls`.

**Goal (owner, 2026-12-02).** When the user scrolls, the tile rectangles are already drawn with a blurred placeholder before `Photos/urls` or `Photos/details` is asked for those tiles. Only options that load the placeholders ahead of the tiles meet it (A, B).

**Option A (recommended, owner proposal): new endpoint `GET /api/v3/Albums/X/Photos/placeholders`, the whole album as id → placeholder, sent with tier 1+2 right after `Album::head`.**
- Pros: meets the goal. Tier 2 stays lean, and the layout never waits for it: tiles render with the icon if it is late, then switch to the placeholder. Independent of direct URLs and `TileUrlsStore`'s `disabled`, so viewers on `/Asset` get placeholders too. One cheap query (`size_variants` type 8 for the visible photos, through `ResolvesPhotoSource`), raw base64 without the `data:` prefix. Its own client cache id, and a request the client can skip when the setting is off.
- Cons: same bytes as B for a whole album (up to about 280 bytes per photo with its id, about 2.8 MB for 10,000 photos before compression), sent even for photos never scrolled to. The timeline (whole library) needs a scoped variant (`bucket_ids[]`, as `getRatios()` has). `low_quality_image_placeholder` is not in `Gallery::Init`, so without a new flag the client always asks and gets an empty answer.

**Option B: add `placeholders[]` to tier 2 (`Photos`, ratios).**
- Pros: meets the goal, with no extra request; placeholders arrive with the layout. Reaches timeline, flow and search (SoA search reads ratios too).
- Cons: the same bytes as A, but now the layout waits for them on every album open. One more left join in the ratios query (`JoinsRatioSizeVariants`). Goes against the lean tier 2 of Features 064/065 and the `AlbumDataResource` non-goal. Cannot be skipped or cached apart from the ratios.

**Option C: add `placeholders[]` to `Photos/urls`.**
- Pros: no new request; only rendered tiles pay; `QueryPhotoUrls` adds `PLACEHOLDER` to its `whereIn('type', …)`.
- Cons: does not meet the goal: the placeholder arrives with the URLs. Placeholders must also be returned when URLs are `null`, and `TileUrlsStore` must keep asking when direct URLs are disabled. Search gets nothing.

**Option D: per-batch endpoint `GET /api/v3/Albums/X/Photos/placeholders?photo_ids[]=…`, sent with `Photos/urls`.**
- Pros: only rendered tiles pay; independent of direct URLs.
- Cons: does not meet the goal (same timing as C), and twice the requests per batch.

Owner selected A on 2026-12-02. Normative outcome: spec G1, FR-124-01, FR-124-05, ADR-124-01.

### ~~Q-124-02~~ — Response shape of `Photos/placeholders`

**Context.** Every v3 listing tier answers in parallel arrays (`ids[]` plus one array per field, Features 064/065). The client keeps placeholders by photo id. A placeholder is raw base64 (at most 252 characters); the client adds `data:image/webp;base64,`. Photos without a placeholder are left out (FR-124-03).

**Option A (recommended, owner phrasing): `{ "placeholders": { "<photo_id>": "<base64>", … } }`.**
- Pros: the client reads it as is (`Record<string, string>`); a missing id means no placeholder, no `null` entries.
- Cons: the only v3 tier that is not parallel arrays. An empty PHP array serializes as `[]`, not `{}`: the resource must force an object.

**Option B: `{ "ids": [...], "placeholders": [...] }`.**
- Pros: same convention as every other v3 tier.
- Cons: the client rebuilds the map; same bytes.

Owner selected B on 2026-12-02. Normative outcome: spec FR-124-01, DO-124-01.

### ~~Q-124-03~~ — When the v8 album store asks

**Context.** `albumStore.load()` waits on `Album::head`, which tells the album type, its password state and the config, then sends `Photos/buckets` and `Photos` (ratios) together with the sub-album tiers. The album id is already known from the route before `head` answers.

**Option A (recommended): right after `Album::head` answers, together with buckets and ratios, not awaited.**
- Pros: only sent for an album the viewer may open; arrives around the time of the layout.
- Cons: one round trip after `head`.

**Option B: in parallel with `Album::head`.**
- Pros: earliest possible answer.
- Cons: wasted on password albums, missing access and unknown ids. On large albums it competes for bandwidth with `head` and the ratios, which the layout does wait on.

**Option C: after the ratios answer.**
- Pros: never competes with the layout.
- Cons: one more round trip; on small albums `Photos/urls` may answer first, so the first screen gets no placeholders.

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-05, FR-124-06.

### ~~Q-124-04~~ — Setting `low_quality_image_placeholder` off

**Context.** The setting is on by default (migration `2024_08_15_163203`). It is not in `Gallery::Init`. With it off, the tier answers empty without a photo query (FR-124-02), and the answer is cached like the other tiers.

**Option A (recommended): the client always asks; the server answers empty when off.**
- Pros: no new `Gallery::Init` field; one source of truth on the server.
- Cons: one useless, cheap request per album open on instances that turned the setting off.

**Option B: a new `Gallery::Init` flag; the client skips the request when off.**
- Pros: no request at all when off.
- Cons: one more `InitConfig` field and generated type, read in one place.

Owner selected B on 2026-12-02. Normative outcome: spec FR-124-02, FR-124-08.

### ~~Q-124-05~~ — Which pages use the tier

**Context.** The album page (`album` and `flow-album` routes, both `Album.vue`) is the owner's target. The timeline page is served by the same routes with album id `timeline` (`TimelineAlbum`, a smart album), so the endpoint answers it unless excluded; whole-scope it means the whole library. The timeline loads its ratios per bucket (`getRatios("timeline", { bucketIds })`). Search uses `/api/v3/Search/Photos`, a separate family with no URL source.

**Option A (recommended): the album page only. The client does not ask on the timeline page, and the server answers 422 for `timeline`.**
- Pros: smallest feature; meets the owner goal; no whole-library answer.
- Cons: the timeline keeps icons until a follow-up.

**Option B: album page and timeline; the timeline asks per bucket with `bucket_ids[]`, next to its ratios.**
- Pros: same benefit on the timeline; reuses `applyBucketWindow()`.
- Cons: bucket scope, cache tags per bucket (FR-066-09) and timeline store changes in this feature.

**Option C: album, timeline and search (`/Search/Photos/placeholders`).**
- Pros: placeholders everywhere tiles appear.
- Cons: largest scope; search results change per query, so its cache is less useful.

Owner selected B on 2026-12-02. Normative outcome: spec G4, N5, FR-124-01, FR-124-07.

### ~~Q-124-06~~ — Very large albums

**Context.** ADR-102-01 measured the ratios tier at 229 KB gzip on a 7,000-photo album. Base64 of webp compresses poorly: the placeholder tier is estimated at about 1 MB gzip for the same album, not measured yet (NFR-124-03). Albums can be bucketable (date or title buckets, `Photos/buckets`) or not.

**Option A (recommended): the whole album in one answer; measure on 7,000 photos and revisit if it goes well past the estimate.**
- Pros: simplest; one request, cached on server and client; loads in the background without blocking the layout.
- Cons: a large album pays the whole cost upfront, including photos never reached.

**Option B: `bucket_ids[]` windows: the buckets around the viewport first, then the rest in the background.**
- Pros: the placeholders the user looks at come first, and each request stays bounded.
- Cons: more client logic; non-bucketable albums fall back to the whole album anyway.

**Option C: a `limit` cap (the first N photos in sort order).**
- Pros: bounded payload.
- Cons: tiles past N never get placeholders.

Owner selected B on 2026-12-02. Normative outcome: spec FR-124-01, FR-124-06, NFR-124-03.

### ~~Q-124-07~~ — Timeline: which buckets get placeholders

**Context.** The timeline lists the whole library. It loads `Photos/buckets` once, then the ratios of the buckets near the viewport as the user scrolls (`TimelineState.requestBucketWindow()`, `getRatios("timeline", { bucketIds })`); unloaded buckets are drawn as empty rectangles from `counts[]`. With Q-124-06 B ("visible buckets first, the rest in the background"), "the rest" on the timeline is the whole library: about 14 MB gzip for 100,000 photos by the Q-124-06 estimate.

**Option A (recommended): placeholders follow the timeline's windows. Each `requestBucketWindow()` also asks `Photos/placeholders` for the same buckets, in parallel with the ratios; no background walk of the library.**
- Pros: bounded by what the user scrolls through; one extra request per window; the placeholder arrives with the ratios, before `Photos/urls`.
- Cons: a fast scroll or a date-scrubber jump shows empty rectangles until the window's ratios and placeholders answer, as today.

**Option B: as on the album page: the visible buckets first, then every other bucket of the library in the background.**
- Pros: placeholders everywhere once the walk ends.
- Cons: downloads the whole library's placeholders on every timeline visit (cached afterwards), most of them never shown.

**Option C: each window plus N neighbouring buckets on both sides.**
- Pros: smoother fast scrolling than A.
- Cons: N to tune; still empty rectangles after a far jump.

Owner selected B on 2026-12-02. Normative outcome: spec FR-124-07, S-124-18, ADR-124-01.

### ~~Q-124-08~~ — Album page: when the first placeholder request goes

**Context.** Q-124-03 A sends the placeholders right after `Album::head`, with buckets and ratios. Q-124-06 B needs the bucket ids and counts (from `Photos/buckets`) to build windows, and "visible" needs the layout, which `loadPhotosV3()` builds once both buckets and ratios have answered. The scroll position is restored after `albumStore.load()` (`setScroll()`), and a deep-linked photo's bucket is only known from the ratios. Whether an album is bucketable is also only known from `Photos/buckets`.

**Option A (recommended): as soon as `Photos/buckets` answers. Not bucketable: one whole-album request. Bucketable: windows from the top of the album; once the layout exists, the queue is reordered around the viewport.**
- Pros: closest to Q-124-03 A: does not wait on the ratios, the largest of the tier 1+2 answers. The top of the album is where most opens land.
- Cons: on a restored scroll position or a deep-linked photo, the first window may cover the wrong buckets.

**Option B: once buckets and ratios have both answered (the layout exists): visible buckets first, exactly.**
- Pros: the first window is always the visible one; simpler (one start point).
- Cons: waits on the ratios, which on large albums is the slowest tier 1+2 answer.

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-05, FR-124-06.

### ~~Q-124-09~~ — Lifetime of stored placeholders on the album page

**Context.** FR-124-05 drops answers for an album the user has left and stores placeholders "for the current album", while NFR-124-04 keeps the timeline's placeholders for the page's lifetime. A placeholder belongs to a photo, not to an album: the same photo has the same placeholder in every album and on the timeline (`TileUrlsStore` keeps its URLs by photo id for the page's lifetime for the same reason). The spec says nothing about coming back to an album already walked, or about `Album.vue`'s `refresh()` after an upload, move or delete, which adds photos the walk never asked for.

**Option A (recommended): keep placeholders by photo id for the page's lifetime, cleared on a viewer change. The store remembers the completed windows of each album (and of the timeline), so coming back skips them. `refresh()` forgets the album's completed windows, so the walk asks again. A late answer for an album the user has left is stored (it is valid), but that album's walk stops.**
- Pros: no re-download when going back and forth between albums, sub-albums and the timeline; one rule for both pages; new photos get placeholders after a mutation.
- Cons: memory grows with every album visited (bounded by the library, as on the timeline, NFR-124-04).

**Option B: clear the album's placeholders when leaving it; every visit walks again.**
- Pros: memory bounded by one album.
- Cons: re-downloads on every visit (from the cache, if Q-124-13 keeps one); different rule from the timeline.

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-05, NFR-124-04, S-124-21, S-124-22.

Amended by the owner on 2026-12-02: placeholders are not cleared on a viewer change. Only the completed-window records are forgotten then, so a new viewer's walk still asks for the photos its listing adds (FR-124-05).

### ~~Q-124-10~~ — Background order after the visible windows

**Context.** FR-124-06 sends the visible windows first, then "the rest of the album in display order". After a restored scroll position (`setScroll()`), a deep link or a date-scrubber jump to the middle of an album, display order means going back to the top first, while the user is most likely to scroll on from where they are.

**Option A (recommended): outward from the viewport: the next window below, then the next above, alternating, below first.**
- Pros: the windows the user scrolls into next are fetched next, in both directions.
- Cons: slightly more queue logic than a plain list.

**Option B: display order from the top (as written).**
- Pros: simplest queue.
- Cons: from the middle of a large album, scrolling down reaches windows the walk has not fetched yet.

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-06, S-124-14.

### ~~Q-124-11~~ — Timeline: placeholders before the ratios

**Context.** The timeline draws empty rectangles for buckets whose ratios window has not answered (`TimelineState.requestBucketWindow()`); those rectangles have no photo id yet, so a placeholder keyed by id cannot be matched to them until the ratios answer. The owner goal is a blurred placeholder before `Photos/urls`/`Photos/details` (G2), which still holds: the ratios answer comes before `Photos/urls`. On the album page this does not arise (the whole album's ratios come at once).

**Option A (recommended): a timeline placeholder shows as soon as its bucket's ratios answer; with the background walk (Q-124-07 B) it is usually already in memory by then.**
- Pros: one matching rule (by id); no change to the response shape.
- Cons: a fast scroll or scrubber jump on the timeline shows empty rectangles until the ratios window answers, as today.

**Option B: positional: the answer lists every photo of the requested buckets in display order, `null` where a photo has no placeholder, and the client fills the empty rectangles by bucket position before the ratios.**
- Pros: placeholders before the ratios on the timeline too.
- Cons: changes FR-124-03 (photos without placeholder no longer left out) and the matching rule; the rectangles before the ratios have no real aspect ratio, so the placeholder is drawn into a box of the wrong shape.

Owner selected A on 2026-12-02. Normative outcome: spec G2, FR-124-07.

### ~~Q-124-12~~ — Windows larger than 1,000 photos

**Context.** FR-124-06 groups whole buckets up to 1,000 photos; a bucket larger than that is a window on its own, and an album that is not bucketable is one whole-album request. Large single windows are common: day or month buckets of an event, `is_highlighted` sorting (two buckets), `mime_type` sorting (a few buckets), and sorts with no bucket scheme (`BucketScheme::forPhotos()` default `NONE`). A 7,000-photo album sorted by highlight sends about 6,900 photos in one request, which is what Q-124-06 B meant to avoid.

**Option A (recommended): `offset` and `limit` query parameters (with or without `bucket_ids[]`), so the client cuts any window, a single bucket or an unbucketable album, into slices of 1,000 photos in display order; `counts[]` gives the sizes.**
- Pros: every request bounded, whatever the sort; the same window logic covers unbucketable albums.
- Cons: two more parameters; `OFFSET` scans grow within a bucket (bounded by the bucket's size).

**Option B: one request per bucket whatever its size (as written).**
- Pros: no new parameters.
- Cons: unbounded requests on coarse schemes and unbucketable sorts.

**Option C: for an oversized bucket, wait for the ratios and ask by `photo_ids[]` chunks of 300.**
- Pros: reuses the `photo_ids[]` pattern of the other tiers.
- Cons: waits on the ratios (against Q-124-08 A); more requests (300 per chunk instead of 1,000).

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-01, FR-124-06, NFR-124-03, S-124-16, S-124-19, S-124-20, ADR-124-01.

### ~~Q-124-13~~ — Client HTTP cache for `Photos/placeholders`

**Context.** FR-124-04 gives the tier a client cache id and says `AlbumService.clearCache(album_id)` clears it. That only holds for the unscoped id: `clearCache()` removes fixed ids, and the scope-digest variants (one per bucket window) cannot be enumerated, the limitation `clearCache()` already documents for `photo_v3_details_*`. After an upload, cached windows would miss the new photos until the client TTL (axios-cache-interceptor default, 5 minutes). The server's managed cache is evicted by `ManagedCachePhotoListingInvalidator` either way.

**Option A (recommended): no client HTTP cache for this tier; the placeholder store is the client cache (with Q-124-09 A it keeps placeholders for the page's lifetime), and the server's managed cache absorbs repeated requests.**
- Pros: nothing to clear; no stale windows after a mutation.
- Cons: without Q-124-09 A, every revisit hits the server (served from the managed cache when enabled).

**Option B: cache like the ratios scope digests and accept staleness up to the client TTL after a mutation.**
- Pros: follows the existing pattern.
- Cons: new photos show no placeholder for up to 5 minutes after an upload.

**Option C: keep a registry of the digests issued per album and remove them in `clearCache()`.**
- Pros: client cache and correct eviction.
- Cons: new bookkeeping in `AlbumService`, for a cache the store already makes redundant.

Owner selected A on 2026-12-02. Normative outcome: spec FR-124-04.
