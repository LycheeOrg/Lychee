# Open Questions – Feature 131

Open questions for [Feature 131](spec.md) (Photo GPS Edit: change a photo's GPS coordinates from the photo edit form, as the taken date can be changed today). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-131-01~~ | 131 | High | Keep the coordinates read from the file and allow a revert, as for the taken date: `initial_latitude`/`initial_longitude`/`initial_altitude` columns, backfilled, and a "modify" checkbox (A); no backup, the form edits and clears the columns directly (B) | Resolved (A, owner 2026-12-13, spec FR-131-01 … 03, ADR-131-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-02~~ | 131 | Medium | Editable fields: latitude, longitude and an optional altitude (A); latitude and longitude only (B); A plus `img_direction` (C) | Resolved (A, owner 2026-12-13, spec FR-131-03, N2) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-03~~ | 131 | Medium | Input: small Leaflet map to click or drag a marker, plus decimal latitude/longitude fields (A); decimal fields only (B); A plus a place-name search through the Nominatim provider (C) | Resolved (A, owner 2026-12-13: map click fills the fields, typed fields place the marker; spec FR-131-10 … 12) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-04~~ | 131 | Medium | The decoded `location` text after a change: queue `GeodecodeLocationJob` when `location_decoding` is on, clear it when the coordinates are removed (A); A plus a free-text location field (B); leave it untouched (C) | Resolved (A, owner 2026-12-13, spec FR-131-04, FR-131-05) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-05~~ | 131 | Medium | With `gps_coordinate_display` off (the resource sends no coordinates): hide the GPS editor (A); show it with the raw values sent only to users who may edit the photo (B) | Resolved (A, owner 2026-12-13, spec FR-131-09, ADR-131-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-06~~ | 131 | Medium | Frontends: v8 only, the new request fields optional so the v7 form leaves GPS untouched (A); v7 and v8 alike (B) | Resolved (B, owner 2026-12-13: follow the taken date, editable in v7 and v8; spec FR-131-10) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-07~~ | 131 | Medium | Scope: one photo at a time in the edit form, bulk "set location" for a selection as a later feature (A); bulk set in this feature (B) | Resolved (A, owner 2026-12-13, spec N1) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-08~~ | 131 | Medium | `has_location` needs latitude, longitude and altitude today, so a photo given only latitude/longitude shows no location in the details drawer: require latitude and longitude only (A); keep the rule (B) | Resolved (A, owner 2026-12-13, spec FR-131-08) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-09~~ | 131 | Low | Write edited coordinates into the file through `EmbedMetadataJob` (Feature 059): no, as for the taken date (A); yes, GPS tags added to `MetadataWritePayload` (B) | Resolved (A, owner 2026-12-13, spec N5) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-10~~ | 131 | Medium | How `GeodecodeLocationJob` refreshes cached views once it wrote a place name (FR-131-05): a narrow `PhotoLocationDecoded` event for the photo-listing and search caches only (A); `PhotoSaved` as drafted, which also queues album stats and size recomputes for every decoded upload (B); drop FR-131-05, the name shows after the next eviction as for uploads today (C) | Resolved (A, owner 2026-12-13, spec FR-131-05, DO-131-05) | 2026-12-13 | 2026-12-13 |
| ~~Q-131-11~~ | 131 | High | The v8 form loads the placeholder tile (`is_gps_modified: false`, no coordinates) and is not reloaded when the details are merged into it, so a title-only save resets an edited position (PR #5116 review): reload the form once the open photo's details are merged and send no GPS fields before that (A); reload only (B); disable Save until the details are merged (C) | Resolved (A, owner 2026-12-20, spec FR-131-10, S-131-16, ADR-131-01) | 2026-12-20 | 2026-12-20 |
| ~~Q-131-12~~ | 131 | High | With `display_exif_data` off the v2 photo resource sends no coordinates and `is_gps_modified: false`, yet the GPS row is shown, so a v7 save (and a v8 save after the first one) resets the position (PR #5116 review): drop the EXIF gate from the v2 coordinates so v2 matches v3 (A); also require `display_exif_data` for the GPS row (B); keep the gates and make the forms omit GPS while the resource holds no coordinates (C) | Resolved (B, owner 2026-12-20, spec FR-131-09, N7, S-131-13, ADR-131-01) | 2026-12-20 | 2026-12-20 |
| ~~Q-131-13~~ | 131 | Medium | ID-scoped Timeline details (`/Albums/timeline/Photos/details?photo_ids[]`, what v8 requests) carry only the coarse Timeline tag, which `PhotoLocationDecoded` does not evict, so they keep the blank place name until expiry (PR #5116 review): evict the coarse Timeline tag on `PhotoLocationDecoded` (A); tag ID-scoped details with their photos' bucket tags, which also fixes ordinary edits (B); accept, follow-up under Feature 066 (C) | Resolved (A, owner 2026-12-20, spec FR-131-05, S-131-09) | 2026-12-20 | 2026-12-20 |
| ~~Q-131-14~~ | 131 | Medium | Caches a GPS change does not reach (PR #5116 second review): after an edit, Timeline details requested by photo id (so a removed position is served up to `managed_cache_ttl`, 3600 s by default); after an edit or a decode, smart, tag and person album listings. Evict exactly those on GPS changes and decodes (A); flush every photo listing (global tag) on GPS changes and decodes (B); leave it to a Feature 066 fix for all edits (C) | Resolved (A, owner 2026-12-20, spec FR-131-05, FR-131-06, DO-131-06, S-131-09, S-131-17) | 2026-12-20 | 2026-12-20 |
| ~~Q-131-15~~ | 131 | Medium | The v8 form reloads every field when the open photo's details are merged (Q-131-11 A), discarding what was typed before they arrived (PR #5116 second review): on a same-photo merge refresh only the fields the user has not changed (A); refresh only the fields the placeholder tile lacks: GPS, license, taken-date flag (B); keep the full reload (C) | Resolved (A, owner 2026-12-20, spec FR-131-10, S-131-16) | 2026-12-20 | 2026-12-20 |

## Question Details

### ~~Q-131-01~~ — Keep the original coordinates and allow a revert

**Context.** The taken date is edited through `PATCH /Photo` (`EditPhotoRequest`, `PhotoController::update`). `HydrateMetadata` writes both `taken_at` and `initial_taken_at` from the file; the form's checkbox sends `taken_at: null` when unchecked, and the controller restores `initial_taken_at`. `is_taken_at_modified` is derived by comparing the two. GPS has no such backup: `latitude`, `longitude`, `altitude` and `img_direction` (decimal 10,8 / 11,8 / 10,4 / 10,4) are written once from EXIF, and `HydrateMetadata` only fills them while they are null.

**Option A (recommended): `initial_*` columns and a "modify" checkbox, as for the taken date.**
- Idea: migration adds `initial_latitude`, `initial_longitude`, `initial_altitude`, backfilled from the current values (as `2025_01_24_200235_add_initial_taken_at.php` did); `HydrateMetadata` sets them; `is_gps_modified` is derived by comparison; unchecking reverts; "remove location" is a modified state with null values.
- Pros: same mental model and UI as the taken date; the file's values are never lost; a duplicate upload with metadata resync can tell edited coordinates apart and leave them alone.
- Cons: three columns on `photos` and a whole-table backfill update (slow on large MySQL installs).

**Option B: no backup, the form writes the columns directly.**
- Pros: no migration; smaller change.
- Cons: a mistaken edit cannot be undone without re-reading the file; a duplicate upload with resync refills coordinates a user removed.

### ~~Q-131-02~~ — Editable fields

**Context.** `photos` holds `latitude`, `longitude`, `altitude` and `img_direction`. The details drawer shows latitude, longitude and altitude; the single-photo map does not use the direction.

**Option A (recommended): latitude, longitude, optional altitude.**
- Pros: covers everything the UI shows; altitude stays optional.
- Cons: one more field than most users need.

**Option B: latitude and longitude only.**
- Pros: simplest form.
- Cons: an edited position keeps a stale altitude from the old position unless the form clears it.

**Option C: A plus `img_direction`.**
- Pros: complete.
- Cons: the direction is shown nowhere, so it is hard to check.

### ~~Q-131-03~~ — Input method

**Context.** v8 already draws a single-photo Leaflet map (`MapInclude.vue`, `services/sidebar-map.ts`) with the configured tile provider (`AlbumService.getMapProvider()`).

**Option A (recommended): map picker plus decimal fields.**
- Idea: a small map in the edit form; clicking sets the marker, the marker is draggable; latitude/longitude fields stay in sync and can be typed or pasted.
- Pros: reuses the existing map code and provider; precise entry still possible.
- Cons: more frontend work than plain fields.

**Option B: decimal fields only.**
- Pros: smallest change.
- Cons: users must look the coordinates up elsewhere.

**Option C: A plus a place-name search.**
- Idea: a new endpoint does a forward lookup through the `Geodecoder` provider (Nominatim).
- Pros: fastest way to place a photo.
- Cons: new endpoint and outbound requests from the edit form, subject to Nominatim's rate limit; better as a follow-up.

**Resolution.** Option A. Owner: clicking a spot on the map populates the decimal fields, and typing in the decimal fields places a spot on the map (FR-131-11, FR-131-12).

### ~~Q-131-04~~ — Decoded location text after a change

**Context.** On upload, `GeodecodeLocation` queues `GeodecodeLocationJob` when `location_decoding` is on; the job fills `photos.location` from the coordinates. Nothing re-runs it after an edit, so the text would describe the old place.

**Option A (recommended): re-decode on change, clear on removal.**
- Pros: location text always matches the coordinates; reuses the job and its rate limiting.
- Cons: the text appears a moment after the save, not with it.

**Option B: A plus a free-text location field.**
- Pros: users can name a place the decoder gets wrong.
- Cons: the next coordinate change overwrites the text; one more field.

**Option C: leave the text untouched.**
- Pros: no work.
- Cons: stale, wrong place names.

### ~~Q-131-05~~ — Editing while coordinates are hidden

**Context.** `PreComputedPhotoData` and `PreformattedPhotoData` send no coordinates when `gps_coordinate_display` is off (for everyone) or `gps_coordinate_display_public` is off (for guests). Guests cannot edit, so only the first setting matters. Its description says it hides latitude and longitude "from all users".

**Option A (recommended): hide the GPS editor when `gps_coordinate_display` is off.**
- Pros: no new path that sends coordinates; respects the setting's wording.
- Cons: an instance that hides coordinates cannot edit them.

**Option B: show the editor, with raw values sent only to users who pass `PhotoPolicy::CAN_EDIT`.**
- Pros: editing works on every instance.
- Cons: a new editor-only field on the photo resource; the setting no longer hides coordinates from "all users".

### ~~Q-131-06~~ — Frontends

**Context.** `EditPhotoRequest` is shared by the v7 and v8 forms; Feature 082 made `is_360` optional (`sometimes`) so v7, which never sends it, leaves it untouched.

**Option A: v8 only.** The new fields are `sometimes`; absent means unchanged.
- Pros: same pattern as `is_360`; recent features (128, 130) are v8 only.
- Cons: v7 users cannot edit GPS.

**Option B (chosen): v7 and v8.**
- Pros: parity.
- Cons: a second map picker in PrimeVue.

**Resolution.** Option B. Owner: follow the pattern of the taken date, which is editable in both the v7 drawer and the v8 modal. The map logic lives in one shared service with thin v7/v8 components (NFR-131-03).

### ~~Q-131-07~~ — Single photo or selection

**Option A (recommended): single photo in the edit form; bulk "set location" as a later feature.**
- Pros: small first increment that mirrors the taken date (which has no bulk edit either).
- Cons: tagging a trip shot on a camera without GPS stays one photo at a time for now.

**Option B: bulk set in this feature.**
- Pros: covers the most common batch case at once.
- Cons: new request and context-menu entry; doubles the scope.

### ~~Q-131-08~~ — `has_location` rule

**Context.** `PreComputedPhotoData::has_location()` requires latitude, longitude and altitude to be non-null, and the v8 details drawer shows the location section (map and coordinates) only when it is true. The Map page and `QueryPhotoDetails` only need latitude and longitude.

**Option A (recommended): require latitude and longitude only.**
- Pros: a photo placed by hand without altitude shows its location; matches the Map page.
- Cons: changes what the drawer shows for existing photos with no altitude (they gain a location section).

**Option B: keep the rule.**
- Pros: no change for existing photos.
- Cons: with Q-131-02 A, an altitude would be needed for the drawer to show an edited location.

### ~~Q-131-09~~ — Write edited coordinates into the file

**Context.** `EmbedMetadataJob` (Feature 059, `embed_metadata_in_files_enabled`) writes title, description, tags and rating into the original and RAW files with exiftool after `PATCH /Photo`. It does not write the taken date.

**Option A (recommended): no, as for the taken date.**
- Pros: the file keeps what the camera recorded; matches the `initial_*` backup of Q-131-01 A.
- Cons: a downloaded original has the old coordinates.

**Option B: add GPS tags to `MetadataWritePayload`.**
- Pros: downloads carry the edited position.
- Cons: rewrites originals; the "file values" backup no longer matches the file.

### ~~Q-131-10~~ — Refreshing cached views after a place name is decoded

**Context.** FR-131-05 drafted `GeodecodeLocationJob` dispatching `PhotoSaved` once it wrote a place name, so the cached v3 details show it. Implementing it (I3) showed the job also runs for every geotagged upload while `location_decoding` is on, and `PhotoSaved` reaches more than caches: `RecomputeAlbumStatsOnPhotoChange` and `RecomputeAlbumSizeOnPhotoMutation` queue a `RecomputeAlbumStatsJob` and a `RecomputeAlbumSizeJob` per album of the photo (unique until processing, so merged on an async queue but each run on the `sync` queue), `RecomputeAlbumUserThumbsOnPhotoChange` refreshes thumbs, and `ManagedCacheAlbumListingInvalidator` flushes the whole v3 album-listing tag. The caches that actually hold `location` are the album photo listings with their details (`ManagedCachePhotoListingInvalidator`, plus the Timeline buckets) and the search listings (`ManagedCacheSearchListingInvalidator`, search matches on `location`). Precedent for a narrow event: `PhotoTagsChanged` and `PhotoPersonsChanged` reach only the cache invalidators. The edit itself is unaffected: `PATCH /Photo` already dispatches `PhotoSaved` (FR-131-06) and returns `location: null`. A draft of option B is kept outside the repository.

**Option A (recommended): a narrow `PhotoLocationDecoded` event.**
- Idea: new `App\Events\PhotoLocationDecoded(array $photo_ids)`, dispatched by the job when it wrote a non-null name; `ManagedCachePhotoListingInvalidator` evicts the photo's album listing tags and its current Timeline bucket, `ManagedCacheSearchListingInvalidator` evicts the search tag.
- Pros: only the caches that hold the name; no recompute jobs on uploads; follows the `PhotoTagsChanged` pattern.
- Cons: a new event and two listener registrations.

**Option B: `PhotoSaved`, as drafted.**
- Pros: no new event; every cache follows.
- Cons: per decoded upload, album stats and size recomputes, thumb refresh and a full album-listing flush that the name does not need.

**Option C: drop FR-131-05.**
- Pros: no change to the job.
- Cons: cached v3 details and search keep showing no place name after an edit until the next eviction (as for uploads today).

**Resolution.** Option A (owner 2026-12-13): `PhotoLocationDecoded`, listened to by `ManagedCachePhotoListingInvalidator::handlePhotoLocationDecoded()` and `ManagedCacheSearchListingInvalidator::handle()` only (FR-131-05).


### ~~Q-131-11~~ — v8 form keeps the placeholder GPS values

**Context.** Raised by the PR #5116 review (CodeRabbit, `adaptPhotoTile.ts`), confirmed 2026-12-20. The v8 `PhotoEdit.vue` stays mounted in `Album.vue`/`Search.vue` and calls `load()` when `photo.value` becomes another object. On the SoA path (album, Timeline, search) the open photo is first the `adaptPhotoTile()` placeholder: `precomputed.is_gps_modified: false`, null coordinates. `mergePhotoDetail()` later fills that same object, so the watch never fires again and the form keeps "unticked, no position". A save then sends `is_gps_modified: false`, and `SetPosition` restores the file position: an edited or removed position is lost by a title-only save. The same placeholder problem already exists for `license` (`"none"`) and `is_taken_at_modified` (`false`), before this feature.

**Option A (recommended): reload once the details are merged, no GPS before.**
- Idea: the form loads the open photo again when its details are merged (one signal for "details of the open photo resolved"), and `buildGpsPayload` treats the row as hidden (sends no `is_gps_modified`) until then.
- Spec impact: FR-131-10 gains "the v8 form reads the position from the photo's details, and leaves the position untouched while they are not loaded"; new scenario.
- Pros: no save can reset a position; license and taken date get the reload too in the normal case.
- Cons: needs a details-resolved signal across the album, Timeline and search stores; one more state in the form.

**Option B: reload once the details are merged.**
- Idea: as A without the guard.
- Pros: smallest change; fixes license and taken date in the normal case too.
- Cons: a save made before the details arrive (slow network, fast user) still resets the position.

**Option C: disable Save until the details are merged.**
- Idea: one rule for every field: no save from a placeholder photo.
- Pros: protects GPS, license and taken date alike.
- Cons: the form cannot be saved at all when the details request fails; still needs the reload so the form shows the real values.

**Resolution.** Option A (owner 2026-12-20). The signal is the existing `PhotoState.isDetailPending` (FR-103-07: no original and no thumb until the details are merged; a full v2 photo is never pending): the v8 GPS row shows only when it is false, and the form loads the photo again when it turns false (FR-131-10, S-131-16).

### ~~Q-131-12~~ — GPS row while EXIF display is off

**Context.** Raised by the PR #5116 review (CodeRabbit, `InitConfig.php`), confirmed 2026-12-20. `InitConfig::$is_gps_coordinate_display_enabled` (FR-131-09) follows `gps_coordinate_display` (+ `_public` for guests) only. `PreComputedPhotoData` (v2 `PhotoResource`, also the `PATCH /Photo` response) sets the coordinates and `is_gps_modified` only when `display_exif_data` is on too; that gate predates this feature. The v3 details (`QueryPhotoDetails`) and `PreformattedPhotoData` do not apply it. With `display_exif_data` off and `gps_coordinate_display` on: the v7 form shows the row unticked and empty, and every save resets the position; v8 shows the right values until its first save, then reloads from the `PATCH` response and does the same.

**Option A (recommended): drop the EXIF gate from the v2 coordinates.**
- Idea: `PreComputedPhotoData` sets the coordinates, `has_location` and `is_gps_modified` under the GPS settings alone, as v3 and `PreformattedPhotoData` already do.
- Spec impact: FR-131-07/FR-131-08 state the gate; behaviour change for v7 details drawers on instances with EXIF display off and GPS display on (the location section appears, as in v8).
- Pros: one rule across v2 and v3; the forms always know the position they edit; matches the setting's name.
- Cons: v7 viewers on those instances start seeing coordinates they did not see before.

**Option B: require `display_exif_data` for the GPS row too.**
- Idea: `is_gps_coordinate_display_enabled` also needs `display_exif_data`.
- Pros: nothing changes for viewers.
- Cons: v8 shows the coordinates (v3) but cannot edit them; two different gates stay.

**Option C: keep the gates, the forms omit GPS when the resource has no coordinates.**
- Idea: a resource flag tells whether the coordinates were sent; when not, the forms send no `is_gps_modified`.
- Pros: no viewer-visible change.
- Cons: a new resource field only for this; the row shows but cannot be used.

**Resolution.** Option B (owner 2026-12-20): `is_gps_coordinate_display_enabled` also requires `display_exif_data`, for v7 and v8 alike; what viewers see is unchanged (FR-131-09, N7, S-131-13).

### ~~Q-131-13~~ — ID-scoped Timeline details after a decode

**Context.** Raised by the PR #5116 review (CodeRabbit, `ManagedCachePhotoListingInvalidator.php`), confirmed 2026-12-20. v8 requests Timeline details by photo ID (`TimelineState::loadPhotoDetailsV3()` → `photo_ids[]`). `PhotoChildrenController::details()` tags such a response with the coarse Timeline tag only (no single bucket). `PhotoLocationDecoded` evicts the fine bucket tag and the buckets tier, not the coarse tag, so the cached details keep the blank place name until the TTL. `ManagedCachePhotoListingInvalidatorTest::testPhotoSavedEvictsOnlyTheTouchedTimelineBucketPlusBucketsTierTag` asserts that `PhotoSaved` spares the coarse tag on purpose (NFR-066-04), so ordinary edits (title, description …) have the same gap in ID-scoped Timeline details, before this feature.

**Option A (recommended): evict the coarse Timeline tag on `PhotoLocationDecoded`.**
- Idea: `handlePhotoLocationDecoded()` adds `photoListingTag('timeline')`, as `handlePhotoDeleted()` does.
- Spec impact: FR-131-05 names the coarse tag; S-131-09 extended.
- Pros: one line; decodes are rate-limited (1/s on public Nominatim), so the flush rate is bounded.
- Cons: each decoded upload flushes every cached Timeline window, not just the photo's; the edit gap stays (follow-up).

**Option B: tag ID-scoped details with their photos' bucket tags.**
- Idea: `details()` resolves the Timeline bucket of each requested photo and adds those fine tags, so the existing fine-tag eviction reaches them on `PhotoSaved` and `PhotoLocationDecoded`.
- Pros: fixes the decode and the pre-existing edit gap without flushing the whole Timeline.
- Cons: one more query per details request; changes Feature 066 caching, better as its own change.

**Option C: accept, follow-up under Feature 066.**
- Pros: no change here.
- Cons: the place name shows in v8 Timeline details only after the cache expires.

**Resolution.** Option A (owner 2026-12-20): `handlePhotoLocationDecoded()` also evicts the coarse Timeline tag (FR-131-05, S-131-09). The same gap for ordinary edits stays a Feature 066 follow-up.

### ~~Q-131-14~~ — Caches a GPS change does not reach

**Context.** Raised by the second PR #5116 review (CodeRabbit, `PhotoController.php` and `ManagedCachePhotoListingInvalidator.php`), confirmed 2026-12-20. `PhotoSaved`, dispatched by every edit that changes the position, reaches through `ManagedCachePhotoListingInvalidator::handlePhotoSaved()` the regular albums of the photo (`photo_album`) and its Timeline bucket (fine tag, buckets tier). `PhotoLocationDecoded` reaches the same plus the coarse Timeline tag (Q-131-13 A). Not reached:
- Timeline details requested by photo id (what v8 sends) after an edit: they carry the coarse tag only, so a **removed** position keeps being served from them until `managed_cache_ttl` (3600 s by default), to the viewers who could see it before.
- Smart albums (highlighted, recent, starred, unsorted, rating albums …), tag albums and person albums, after an edit or a decode: no invalidation reaches their photo listings, so their details keep the old coordinates or the blank place name until expiry.

Ordinary edits (title, description …) have both gaps already (Feature 066, managed cache); this feature adds coordinates and the place name to what goes stale, and removal is a privacy-motivated edit.

**Option A (recommended): evict exactly those caches on GPS changes and decodes.**
- Idea: when `update()` changed latitude, longitude or altitude, and on `PhotoLocationDecoded`, `ManagedCachePhotoListingInvalidator` also evicts the coarse Timeline tag, the photo-listing tags of every smart album, of the tag albums whose tags overlap the photo's (as `handlePhotoTagsChanged()`), and of the person albums of the photo's faces. A narrow signal (for example a `PhotoPositionChanged` event, or a flag on `PhotoSaved`) carries "the position changed".
- Spec impact: FR-131-05/FR-131-06 list the caches; new scenarios.
- Pros: closes both gaps for GPS without flushing unrelated albums; ordinary edits unchanged.
- Cons: more code in the invalidator (tag and person album lookup); a GPS edit evicts every smart album listing.

**Option B: flush every photo listing on GPS changes and decodes.**
- Idea: evict `photoListingGlobalTag()`, which every listing entry carries.
- Pros: one line each, nothing can be missed.
- Cons: each GPS edit and each decoded upload (at most about one per second on public Nominatim) empties every cached photo listing for everyone.

**Option C: leave it to a Feature 066 fix for all edits.**
- Idea: per-photo dependency tags on cached listings, or membership resolution on `PhotoSaved`, as its own change.
- Pros: one mechanism for every edit, not GPS only.
- Cons: removed positions and new place names stay stale up to the TTL until then.

**Resolution.** Option A (owner 2026-12-20). The signal is a new narrow event `App\Events\PhotoPositionChanged(array $photo_ids)`, dispatched by `PhotoController::update()` when latitude, longitude or altitude changed, following the `PhotoLocationDecoded` precedent (Q-131-10). `ManagedCachePhotoListingInvalidator` handles it and `PhotoLocationDecoded` with the same eviction: every smart album (`SmartAlbumType::cases()`, Timeline's coarse tag included), the tag albums whose tags overlap the photo's, and the person albums of the persons of its faces (FR-131-05, FR-131-06, S-131-09, S-131-17). Ordinary edits keep the Feature 066 gap.

### ~~Q-131-15~~ — Draft kept when the v8 details arrive

**Context.** Raised by the second PR #5116 review (CodeRabbit, `PhotoEdit.vue`), confirmed 2026-12-20. Q-131-11 A makes the v8 form load the open photo again when its details are merged (`PhotoState.isDetailPending` turns false). The editor can be opened before that (`e` and the header button only need `photoStore.isLoaded`), and the reload then replaces whatever was typed. The placeholder tile lacks the position (row hidden until the merge), the license (`"none"`) and the taken-date flag (`false`); title, description, tags and dates come from the tile and are real.

**Option A (recommended): refresh only the untouched fields on a same-photo merge.**
- Idea: the form keeps the values it last loaded; when the details of the same photo arrive, each field still equal to its loaded value takes the new one, an edited field is kept. Another photo still loads everything.
- Spec impact: FR-131-10 and S-131-16 reworded.
- Pros: no draft lost; the placeholders are still replaced.
- Cons: a snapshot and a per-field comparison in the form.

**Option B: refresh only the fields the tile lacks.**
- Idea: on a same-photo merge, load the GPS row, the license and the taken-date flag, never title, description, tags or dates.
- Pros: a fixed, short list.
- Cons: a license or taken date changed before the merge is still overwritten; the list must follow `adaptPhotoTile()`.

**Option C: keep the full reload.**
- Pros: no change.
- Cons: a draft typed before the details arrive is lost (needs a slow details request and a quick user).

**Resolution.** Option A (owner 2026-12-20): the form keeps a serialized snapshot of the values it last loaded; when the same photo object's details are merged, a field still equal to its snapshot takes the new value, an edited one is kept; another photo, or a save, loads every field (FR-131-10, S-131-16).
