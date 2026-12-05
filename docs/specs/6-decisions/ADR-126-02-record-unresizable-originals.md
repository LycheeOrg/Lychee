# ADR-126-02: Record the Originals the Resize Cannot Process

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md)
- **Related open questions:** Q-126-12

## Context

The v8 Maintenance task and `lychee:resize-originals` resize existing originals in batches: each run selects the first `limit` oversized originals by photo id from the database (`OversizedOriginalsQuery`, FR-126-08, FR-126-09). The query sees only database columns: MIME type, `is_360`, and the size of the `ORIGINAL` row.

The job still leaves some of these originals at full size, for reasons only the file shows:
- symbolic links, which Lychee never rewrites (Q-126-03 A);
- animated PNG and WebP files, read from the file header (Q-126-05 A);
- failures: originals above `gd_max_megapixels` on GD, unreadable files, storage errors.

Before this decision the job recorded these outcomes only in the job history and the `jobs` log, and the query reads neither. Every batch therefore selected the same originals again. When they filled the whole `limit`, the batch never reached the originals after them. The Maintenance count also kept including them, so the card never went away.

Affected modules: persistence (a new table), the resize job, the selection query shared by the Maintenance controller and the command.

## Decision

1. **A table of the originals the job could not resize.** `original_resize_skips` has one row per photo: `photo_id` (primary key, foreign key to `photos`, deleted with the photo), `reason` (`symlink`, `animated` or `failed`), and `created_at`.
2. **The job writes a row** when the file decides the skip (symbolic link, animated) and when the resize fails. Other skips (within the limits, setting turned off since the dispatch, not eligible from the database) and resized originals add no row. The write is best effort, like the job history: a failed write is logged and stops neither the job nor the S3 hand-over.
3. **The selection leaves recorded photos out.** `OversizedOriginalsQuery` adds `NOT EXISTS` on the table, so the Maintenance count, the Maintenance batch and the command skip them.
4. **No retry option (owner).** A row stays until the photo is deleted.

## Consequences

### Positive
- Batches always move forward through the library.
- The Maintenance count shows only originals that can still be resized, so the card hides when none are left.
- The reason of each record is in the database, not only in the logs.

### Negative
- A migration and one more table.
- A failure that would pass later (S3 unreachable during the job, `gd_max_megapixels` raised afterwards, Imagick installed afterwards) keeps the photo out of the batches. The only way back is deleting its row by hand.
- Uploads record their failures too, so a photo whose resize failed at upload is never offered again by Maintenance.

## Alternatives Considered

- **Same table with a `--retry-failed` command option** that deletes the `failed` rows first: proposed as part of Q-126-12 A. The owner kept only the table.
- **A cursor by photo id in the cache (Q-126-12 B):** no migration, but the count still includes originals that will never be resized, every full pass dispatches them again, and clearing the cache loses the cursor.
- **Check the files before dispatching (Q-126-12 C):** no migration, but unreadable files still stall batches, the count stays wrong, and S3 originals need a network read per photo inside the HTTP request.

## Security / Privacy Impact

- None: the table holds photo ids and a reason, and it is read only by the admin Maintenance routes and the command.

## Operational Impact

- One small row per photo whose original could not be resized. Rows go with their photo through the foreign key.
- The selection query gains a `NOT EXISTS` on the table's primary key.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md` (FR-126-02, FR-126-08, FR-126-09, DO-126-02, S-126-25)
- Related ADRs: ADR-126-01
- Related issues / PRs: #5067 (review)
