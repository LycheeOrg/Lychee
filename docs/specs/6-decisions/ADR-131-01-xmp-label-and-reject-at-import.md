# ADR-131-01: XMP label and reject written at import, purple colour label

- **Status:** Accepted
- **Date:** 2026-12-13
- **Related features/specs:** Feature 131 (docs/specs/4-architecture/features/131-xmp-lightroom-edits/spec.md), Feature 129 (docs/specs/4-architecture/features/129-album-photo-culling/spec.md)
- **Related open questions:** Q-131-02, Q-131-03, Q-131-04

## Context

Feature 129 stores a colour label (`red`, `yellow`, `green`, `blue`) and a cull status (picked, rejected) per photo-in-album on `photo_album`. Setting them is a Pro feature: the `Photo::cull` and `Photo::colourLabel` endpoints need the Pro edition, the instance switch `culling_enabled` (off by default) and the cull right (FR-129-15, FR-129-21). Reading them depends on `culling_enabled` and `culling_visibility`; stored values survive a loss of edition or the switch (FR-129-16). Feature 129 left purple, custom colours and XMP import out of scope (its N1, N2).

Feature 131 reads `xmp:Rating` and `xmp:Label` with php-exif 2.0 and maps them at import, on every edition, each behind its own setting. Lightroom's default label set has five colours (Red, Yellow, Green, Blue, Purple), and Lightroom writes the label's name in the language of its interface. Lightroom's rating `-1` means rejected. The values are only at hand while the file is read: at import, or by the Feature 131 backfill.

## Decision

1. **Import is not a user write.** The import pipe (and the Feature 131 backfill) writes the mapped colour label and, for `xmp:Rating = -1`, the cull status `rejected`, on the upload album's `photo_album` row, whatever the edition and `culling_enabled`. The only gates are the Feature 131 settings `xmp_import_colour_label` and `xmp_import_rating`, a regular album as target, and a row that has no label (or is unflagged) yet. Edition, `culling_enabled`, `culling_visibility` and `rejected_photos_visibility` keep governing who sees the values and what is hidden, exactly as for values set by hand.
2. **Purple joins `ColourLabel`.** `App\Enum\ColourLabel::PURPLE = 'purple'` is a full Feature 129 colour: colour buttons, context menu, filters, thumbnail shadow, photo frame, `label:purple` search token. No key, as in Lightroom.
3. **Names, not codes.** `ColourLabel::fromXmpLabel()` matches the trimmed label case-insensitively against the names of Lightroom's default set; anything else is ignored. _Amended 2026-12-13 (owner): the names are Lychee's own translations of each colour (`gallery.filter.colour_<colour>`) in every shipped locale, not a table in code, so a new language takes part without a code change (Feature 131 spec, Appendix A)._

## Consequences

### Positive
- Labels and rejects are captured while the file is at hand, and show as soon as an instance runs culling, without re-reading files.
- Lightroom's default label set and its reject flag survive the import.
- Feature 129's read rules stay the single place that decides what users see.

### Negative
- Instances without Pro or with culling off store values their users can neither see nor change.
- With culling on and `rejected_photos_visibility` hiding rejects, a photo rejected in Lightroom is hidden from visitors as soon as it is imported.
- Every Feature 129 colour surface gains a fifth colour; the filter row grows to six toggles.

## Alternatives Considered

- **Write only on Pro with `culling_enabled` on (Q-131-02 B):** consistent with manual writes, but with default settings the import settings would do nothing and labels read before culling is turned on are lost.
- **Write whenever `culling_enabled` is on (Q-131-02 C):** no invisible data, but still a write without Pro, through a Pro setting.
- **Ignore purple and localised names (Q-131-03 A):** no change to Feature 129, but Lightroom's default set and non-English catalogues lose labels.
- **Ignore `-1` (Q-131-04 A):** no culling coupling, but Lightroom rejects are lost.

## Security / Privacy Impact

No new data leaves the instance: the values come from the uploader's own file and are shown under Feature 129's existing visibility rules. A hidden reject reduces what visitors see; it never widens access.

## Operational Impact

A reject at import dispatches `RecomputeAlbumStatsJob` (the automatic cover skips rejects), as `SetCullStatus` does. Labels dispatch `PhotoCullingChanged`. No migration: `photo_album.colour_label` is varchar(8).

## Links

- Related spec sections: Feature 131 FR-131-03, FR-131-04, FR-131-12, FR-131-17, Appendix A; Feature 129 FR-129-03, FR-129-15, FR-129-16, FR-129-21.
- Related ADRs: ADR-129-01 (culling state on `photo_album`), ADR-129-02 (highlight and cull grants), ADR-129-03 (hidden rejects).
