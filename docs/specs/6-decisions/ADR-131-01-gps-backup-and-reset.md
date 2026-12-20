# ADR-131-01: Keep the file's GPS position in `initial_*` columns, edit through a three-state flag

- **Status:** Accepted
- **Date:** 2026-12-13
- **Related features/specs:** Feature 131 (docs/specs/4-architecture/features/131-photo-gps-edit/spec.md)
- **Related open questions:** Q-131-01, Q-131-05, Q-131-11, Q-131-12

## Context

Feature 131 lets users edit a photo's latitude, longitude and altitude. Until now these columns were written once from the file by `HydrateMetadata` (only while null) and never changed. The taken date, which is editable, keeps the file value in `initial_taken_at`; unticking the "modify" checkbox sends `taken_at: null` and `PhotoController::update()` restores `initial_taken_at`.

Two constraints shape the GPS design:
- Users must be able to undo an edit and get the file's values back, and to remove a position entirely (privacy), which is not the same as resetting it.
- The edit forms hide the GPS row when `gps_coordinate_display` is off (Q-131-05 A), when `display_exif_data` is off (Q-131-12 B, 2026-12-20: the v2 resource then sends no coordinates), and in v8 until the open photo's details are merged (Q-131-11 A, 2026-12-20: the placeholder tile carries none). They then do not know the current values and must not change them.

Affected modules: `photos` schema, `HydrateMetadata` pipe, `EditPhotoRequest`/`PhotoController::update()`, v2/v3 photo resources, v7/v8 edit forms.

## Decision

1. Add `initial_latitude` decimal(10,8), `initial_longitude` decimal(11,8), `initial_altitude` decimal(10,4) to `photos`, nullable, backfilled from the current columns in the migration (one `UPDATE` over the rows with a position, as `2025_01_24_200235_add_initial_taken_at.php`).
2. `HydrateMetadata` (and `lychee:video_data`) write the current and `initial_*` values together, and only while `latitude`, `altitude` and their `initial_*` copies are all null (`GpsModification::fillFromFile()`), so a duplicate upload with metadata resync never refills an edited or removed position, nor an altitude read from a file without coordinates.
3. `PATCH /api/v2/Photo` takes an optional `is_gps_modified`:
   - absent → GPS columns, `initial_*` and `location` untouched;
   - `false` → reset the three columns to `initial_*`;
   - `true` → use the sent `latitude`/`longitude`/`altitude`; null latitude and longitude remove the position.
4. "Modified" is derived, never stored: any of the three columns differs from its `initial_*` value.

## Consequences

### Positive
- Same mental model and UI as the taken date, in v7 and v8.
- The file's position is never lost; removal and reset are distinct.
- Clients that do not know about GPS (older forms, other API callers, forms with the row hidden) cannot change it by accident.

### Negative
- Three more columns on `photos` and a whole-table backfill update at migration time (slow on very large MySQL installs).
- `is_gps_modified` has three states where `taken_at` has two; the asymmetry is documented in the spec appendix.

## Alternatives Considered

- **B: no backup, edit columns directly.** No migration, but an edit cannot be undone and a duplicate resync refills a removed position.
- **Two-state flag as `taken_at` (absent = reset).** Simpler, but a form with the GPS row hidden would reset edited positions on every save.

## Security / Privacy Impact

- Removing a position clears the current columns only; the file's position stays in `initial_*` and in the original file (no file rewrite, Q-131-09 A). `initial_*` values are never sent to clients.
- No new trust boundary; editing is gated by the existing `PhotoPolicy::CAN_EDIT`.

## Operational Impact

- Migration cost: one `UPDATE` over the `photos` rows with a position.
- No new jobs; `GeodecodeLocationJob` is re-queued on position changes when `location_decoding` is on, through its existing rate limiter.

## Links

- Related spec sections: `docs/specs/4-architecture/features/131-photo-gps-edit/spec.md#functional-requirements` (FR-131-01 … 03, FR-131-09)
- Related ADRs: –
- Related issues / PRs: LycheeOrg/Lychee#5116
