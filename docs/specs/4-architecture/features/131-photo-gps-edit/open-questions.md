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

