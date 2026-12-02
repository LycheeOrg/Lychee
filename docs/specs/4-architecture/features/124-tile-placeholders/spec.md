# Feature 124 – Tile Placeholders

| Field | Value |
|-------|-------|
| Status | Ready for implementation |
| Last updated | 2026-12-02 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #124 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
v8 photo tiles show a "no image" icon until `GET /api/v3/Albums/{album_id}/Photos/urls` answers for them, then while their image downloads; viewers with secure links or signed URLs wait on `/Asset` for every tile. The placeholder size variant (16 px webp, base64 in `size_variants.short_path`, behind `low_quality_image_placeholder`) is sent by v2 but by no v3 tier. This feature adds a v3 tier that returns an album's placeholders ahead of its tiles, by bucket window (ADR-124-01), so tiles are drawn with a blurred placeholder before their URLs or details are asked for, on the album page and the timeline. It undoes regression (1) that Feature 065 accepted in NG11 (no blur-up placeholder on SoA tiles). Layers: one action, request, resource and route in REST v3, one `Gallery::Init` flag; the v8 album and timeline stores and the `Thumb` component.

## Goals
- G1: When an album opens in v8 (`album` and `flow-album` routes, both `Album.vue`), its placeholders are fetched by bucket window, the visible buckets first, without delaying the layout (ADR-124-01).
- G2: A tile scrolled into view is drawn with its blurred placeholder before `Photos/urls` or `Photos/details` answers for it, and keeps it until its own image has loaded. On the timeline, a tile has a photo id only once its bucket's ratios have answered, so its placeholder shows from then on (Q-124-11 A).
- G3: Viewers on `/Asset` (secure links, signed URLs) get placeholders as well.
- G4: The timeline page gets placeholders too, by bucket window (Q-124-05 B).

## Non-Goals
- N1: v7 and the v2 API (v2 photo resources already carry `size_variants.placeholder`).
- N2: Album tiles (sub-album covers): `AlbumDataResource` keeps placeholders out (Features 064/065).
- N3: The photo view (`PhotoPanel`) while its `medium` or `original` loads.
- N4: Generating placeholders: the upload pipeline, `lychee:encode_placeholders` and the size-variant maintenance already do it.
- N5: Search (`/api/v3/Search/Photos`), the Flow carousel, the map and the frame (Q-124-05 B).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-------------|--------------|--------------------|--------|
| FR-124-01 | `GET /api/v3/Albums/{album_id}/Photos/placeholders` returns the placeholder of each photo of the album visible to the viewer, optionally scoped by `bucket_ids[]` (the bucket ids of `Photos/buckets`) and sliced by `offset`/`limit` (Q-124-12 A). Without `bucket_ids[]`: the whole album. `offset`/`limit` count the visible photos of the scope in display order, photos without a placeholder included (as `counts[]` does), so a slice lines up with the bucket counts; photos without a placeholder are then left out of the answer. Response: parallel `ids[]` and `placeholders[]` arrays, like the other v3 tiers (Q-124-02 B), listing only photos that have a placeholder, in the album's display order. | 200 with the placeholders (raw base64, no `data:` prefix) of the visible photos that have one, in the requested buckets. | Same album resolution and authorization as `GET /Albums/{album_id}/Photos` (`ResolvesPhotoSource`): regular, tag, person and smart albums, `timeline`; unlocked password albums. `bucket_ids[]`: as the ratios tier (array, at most 300, strings), bucket filter through `applyBucketWindow()`: an unknown bucket id matches no photo (200, empty); on an unbucketable album only `unknown` matches. `offset`: integer ≥ 0, default 0. `limit`: integer 1 … 1,000; without it the whole scope (from `offset`). | As the ratios tier: 403 when `features.v8` is off; 401 for a guest and 403 for a logged-in user without access (`BaseApiRequest::failedAuthorization()`); 404 for an unknown album; 422 on invalid `bucket_ids[]`, `offset` or `limit`. | None. | ADR-124-01, Q-124-01, Q-124-05, Q-124-06 |
| FR-124-02 | With `low_quality_image_placeholder` off, the tier answers with no placeholders and runs no photo query. Authorization (FR-124-01) still applies first; the setting is read before the managed cache, so turning it off takes effect at once. | 200, empty. | – | – | None. | ADR-124-01, `Thumb::createFromPhoto()` gating |
| FR-124-03 | Photos without a placeholder row, or whose row is not encoded yet (`short_path` still a storage path, `PlaceholderEncoder::UNENCODED_PATH_PATTERN`, the rows `lychee:encode_placeholders` picks), are left out of the answer; they still count in an `offset`/`limit` slice. | Answer lists only photos with an encoded placeholder. | – | – | None. | ADR-124-01 |
| FR-124-04 | The answer is cached like the ratios tier: managed cache (when `managed_cache_albums_enabled`), keyed by album, bucket scope digest, viewer and unlocked albums, tagged with the album's photo listing tag plus one fine tag per requested bucket (FR-066-09); no client HTTP cache: requests bypass axios-cache-interceptor, the placeholder store (FR-124-05) is the client cache (Q-124-13 A). Scope digest includes `offset`/`limit`. | Second request for the same window is served from the managed cache. | – | – | None. | Features 064/065/066 caching |
| FR-124-05 | The v8 album store starts asking for the placeholders after `Album::head`, alongside the tier 1+2 requests, and never waits on them to render the layout (Q-124-03 A). The first request goes as soon as `Photos/buckets` answers, without waiting on the ratios (Q-124-08 A). The store keeps placeholders by photo id for the page's lifetime and never clears them: a placeholder is the same for every viewer, and a tile only looks up photos its own listing returns. It remembers the completed windows of each album and of the timeline: coming back skips them; a viewer change (login, logout) forgets them, so the new viewer's walk asks again for the photos its listing may add. `Album.vue`'s `refresh()` (after an upload, move or delete) forgets the album's completed windows so the walk asks again. A late answer for an album the user has left is stored, but that album's walk stops (Q-124-09 A). | Placeholders stored by photo id. | Skipped entirely when the `Gallery::Init` flag is off (FR-124-08). | Request failure: tiles of that window keep today's behaviour (icon until the image loads), error logged to the console; other windows go on. | None. | ADR-124-01, Q-124-03, owner goal 2026-12-02 |
| FR-124-06 | Album page windows (Q-124-06 B, Q-124-12 A). Not bucketable (`bucketable: false`, so `Photos/buckets` gives no counts): slices of 1,000 photos over the whole album (`offset`/`limit`), queued once the ratios answer and give the photo count; the one case that waits on the ratios. Bucketable: a queue of windows, starting from the top of the album and reordered around the viewport once the layout exists (Q-124-08 A), each a run of consecutive buckets up to 1,000 photos by `counts[]` and at most 300 bucket ids (a bucket of more than 1,000 photos is cut into slices of 1,000 with `bucket_ids[]` of that bucket plus `offset`/`limit`); the windows overlapping the display range the virtual grid renders first (viewport plus the virtualizer's overscan, the same tiles `Photos/urls` asks for, not-yet-loaded timeline tiles included; the store keeps the last range per source, so a walk starting after the first render still begins there); then the rest of the album in the background, outward from the viewport: the next window below, then the next above, alternating, below first (Q-124-10 A); one request in flight, never cancelled when the queue is reordered; a bucket brought into view (scroll, date scrubber, deep link) moves its window to the front. | Every bucket of the album eventually has its placeholders; the visible ones first. | – | A failed window is not retried until the album is opened again. | None. | Q-124-06 |
| FR-124-07 | Timeline page (Q-124-05 B, Q-124-07 B): the same window queue as FR-124-06 over the timeline's buckets (album id `timeline`), started when the timeline's `Photos/buckets` answers, from the bucket of the requested date (or the top), reordered around the viewport once the layout exists; then every other bucket of the library in the background. Same slicing and order as FR-124-06. A timeline tile shows its placeholder once its bucket's ratios have answered (Q-124-11 A). | Every bucket of the library eventually has its placeholders; the visible ones first. | – | As FR-124-06. | None. | Q-124-05, Q-124-07 |
| FR-124-08 | `Gallery::Init` sends `is_low_quality_image_placeholder_enabled` (the `low_quality_image_placeholder` setting); the v8 stores send no placeholder request when it is false (Q-124-04 B). | No `Photos/placeholders` request when off. | – | – | None. | Q-124-04 |
| FR-124-09 | A photo tile (grid and list) with a known placeholder shows it blurred while its URL is pending and while its image downloads, then shows the image once it has loaded. Same look as the v7 tile (`v7/.../PhotoThumb.vue`): placeholder `<img>` covering the tile, `blur-md`, fading out on the image's `load`. Without a placeholder the tile behaves as today. | See UI-124-01 … 03. | – | Image error: today's `/Asset` fallback, placeholder kept meanwhile; if the fallback fails too, today's error state replaces the placeholder. | None. | Owner goal 2026-12-02 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-124-01 | The tier runs a fixed number of queries whatever the album size: one placeholder query on top of the album resolution. | Large albums. | Query-count assertion in the feature test. | `ResolvesPhotoSource` | ADR-124-01 |
| NFR-124-02 | The ratios tier and the first paint of the grid do not wait on the placeholder tier. | G1. | Vitest: layout renders with the placeholder request still pending. | `AlbumState.ts` | ADR-124-01 |
| NFR-124-03 | Every request the client sends covers at most 1,000 photos (FR-124-06), and the server refuses a `limit` above 1,000. The whole-album total is measured on a 7,000-photo album (raw and gzip) and recorded in the plan. | ADR-124-01 negative consequence. | Measurement recorded in plan.md; window size asserted in Vitest. | `Photos/buckets` `counts[]` | ADR-124-01, Q-124-06 |
| NFR-124-04 | Placeholders are kept in memory as raw base64 strings keyed by photo id (the `data:` prefix is added at render time); the timeline's background walk keeps the library's placeholders for the page's lifetime; album pages add to the same store for the page's lifetime (Q-124-09 A). | Q-124-07 B, memory on large libraries. | Heap measured on the timeline of a large library, recorded in plan.md. | – | Q-124-07 |

## UI / Interaction Mock-ups

```
Album opened, ratios answered, placeholders answered, Photos/urls in flight
+--------------------------------------------------------------+
| ┌──────────┐ ┌────────────────┐ ┌──────────┐ ┌──────────┐    |
| │░░▒▒▓▓▒▒░░│ │░░░▒▒▒▓▓▓▒▒▒░░░░│ │▒▒▓▓▓▓▒▒░░│ │  [icon]  │    |
| │▒▒▓▓▓▓▒▒░░│ │░░▒▒▒▓▓▓▓▒▒▒░░░░│ │░░▒▒▓▓▒▒░░│ │          │    |
| └──────────┘ └────────────────┘ └──────────┘ └──────────┘    |
|   blurred      blurred            blurred      no placeholder |
|   placeholder  placeholder        placeholder  for this photo |
+--------------------------------------------------------------+

Image of the first tile loaded (URL answered, download finished)
| ┌──────────┐ ┌────────────────┐                               |
| │  photo   │ │░░░▒▒▒▓▓▓▒▒▒░░░░│  ...                          |
| └──────────┘ └────────────────┘                               |
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-124-01 | Regular album, setting on: every visible photo with a placeholder is in the answer, as raw base64. |
| S-124-02 | Setting off: empty answer, no photo query. |
| S-124-03 | Photo without a placeholder row, or with one not encoded yet: left out (still counted in a slice); its tile shows the icon until its image loads. |
| S-124-04 | Guest on a private album: 401; logged-in user without access: 403; unknown album: 404; `features.v8` off: 403 (as the ratios tier). |
| S-124-05 | Password album before unlock: 401 for a guest, 403 for a logged-in user without a grant; 200 after unlock. |
| S-124-06 | Tag, person and smart albums: answer covers the photos the ratios tier lists for that viewer. |
| S-124-07 | Regular album: only its own photos (never its sub-albums'). Smart, tag, person albums and `timeline`: photos of albums the viewer cannot access are not in the answer. |
| S-124-08 | Client: a tile whose URL is pending shows its blurred placeholder. |
| S-124-09 | Client: the image has loaded: the placeholder is gone. |
| S-124-10 | Client: the user opens another album before the answer: the late answer is dropped. |
| S-124-11 | Client: viewer with secure links (all `Photos/urls` entries `null`): tiles show placeholders while `/Asset` loads. |
| S-124-12 | Client: placeholder request fails: tiles behave as before the feature. |
| S-124-13 | `bucket_ids[]` scope: only the photos of the requested buckets are in the answer; an unknown bucket id: 200 empty; more than 300 ids or a non-string id: 422. |
| S-124-14 | Client, bucketable album: the windows covering the viewport are asked first, then the others outward from the viewport (below, above, alternating), one request at a time. |
| S-124-15 | Client: a bucket brought into view while its window is still queued moves to the front. |
| S-124-16 | Client, album not bucketable: once the ratios answer, slices of 1,000 photos with `offset`/`limit`, the viewport's slice first. |
| S-124-17 | `Gallery::Init` flag off: no placeholder request on the album page or the timeline. |
| S-124-18 | Timeline: the windows covering the viewport are asked first, then every other bucket of the library in the background, outward from the viewport, one request at a time; a tile shows its placeholder once its bucket's ratios have answered. |
| S-124-19 | `offset`/`limit`: the answer covers that slice of the scope's visible photos in display order, photos without a placeholder counted then left out; `limit` above 1,000, below 1, or a negative `offset`: 422. |
| S-124-20 | Client: a bucket of more than 1,000 photos is asked in slices of 1,000. |
| S-124-21 | Client: coming back to an album already walked sends no request for its completed windows. |
| S-124-22 | Client: after an upload, `refresh()` makes the walk ask the album's windows again; the new photo gets its placeholder. |

## Test Strategy
- **REST API (v3):** `tests/Feature_v3/Photo/PhotoPlaceholdersV3Test.php` (`BaseApiWithDataTest`): S-124-01 … 07, S-124-13, S-124-19, `timeline`, query count (NFR-124-01), cache invalidation on upload/delete. `Gallery::Init` flag (FR-124-08) in the existing Init test.
- **Frontend (v8):** Vitest for the window queue (S-124-14 … 16, S-124-20, NFR-124-03), the placeholder store (S-124-21), the album store (S-124-10, S-124-12, S-124-17, S-124-22, NFR-124-02), the timeline store (S-124-18) and `Thumb.vue` (S-124-08, S-124-09, S-124-11).
- **Docs/Contracts:** new Data resource with `#[TypeScript()]`, regenerated `lychee.d.ts`.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-124-01 | `PhotoPlaceholderResource`: `ids: string[]`, `placeholders: string[]` (raw base64), same length, only photos with a placeholder. | REST v3, v8 |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-124-01 | REST GET `/api/v3/Albums/{album_id}/Photos/placeholders?bucket_ids[]=…&offset=…&limit=…` | Placeholders of the album's visible photos, whole album or by bucket, optionally sliced. | `PhotoChildrenController::placeholders`, new `GetPhotoPlaceholdersRequest` and `QueryPhotoPlaceholders` action. |
| API-124-02 | REST GET `/api/v2/Gallery::Init` | New field `is_low_quality_image_placeholder_enabled`. | `InitConfig` |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-124-01 | Pending with placeholder | URL pending or image downloading, placeholder known: blurred placeholder fills the tile. |
| UI-124-02 | Pending without placeholder | No placeholder known: "no image" icon, as today. |
| UI-124-03 | Loaded | Image `load` event: the image replaces the placeholder. |

## Telemetry & Observability
None: no telemetry events are added.

## Documentation Deliverables
- ADR-124-01 (accepted).
- Roadmap entry; knowledge-map entry for the new tier once implemented.

## Spec DSL

```
domain_objects:
  - id: DO-124-01
    name: PhotoPlaceholderResource
    fields:
      - name: ids
        type: string[]
      - name: placeholders
        type: string[]
        constraints: "raw base64, at most 252 characters, same length as ids"
routes:
  - id: API-124-01
    method: GET
    path: /api/v3/Albums/{album_id}/Photos/placeholders
    query:
      - name: bucket_ids[]
        constraints: "optional, array, max 300, strings"
      - name: offset
        constraints: "optional, integer >= 0, default 0"
      - name: limit
        constraints: "optional, integer 1..1000"
  - id: API-124-02
    method: GET
    path: /api/v2/Gallery::Init
    adds: is_low_quality_image_placeholder_enabled
ui_states:
  - id: UI-124-01
    description: Blurred placeholder while the tile image is pending
  - id: UI-124-02
    description: No placeholder, icon as today
  - id: UI-124-03
    description: Image loaded, placeholder removed
```

## Appendix
- Placeholder storage: `PlaceholderEncoder` (16 px webp, base64, at most 252 characters in `size_variants.short_path`); `SizeVariant::getUrlAttribute()` prefixes `data:image/webp;base64,`.
- Calls made when a v8 album opens, as of 2026-12-02 (struct-of-arrays always on, `app-v8.ts`): `Album::head`, then `Photos/buckets` with `Photos` (ratios) and the sub-album tiers, then `Photos/urls` per 300 rendered tiles; `Photos/details` only on click, selection or hover.
