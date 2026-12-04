# ADR-126-03: Sold Originals Are Never Resized

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md), Feature 112 (sold size variants kept on delete)
- **Related open questions:** Q-126-13

## Context

The shop sells size variants. An order item links to the size variant it sold by `size_variant_id`, and the buyer's download reads that size variant's `short_path` (`OrderItem::getContentUrlAttribute()`). For an ORIGINAL product, that is the photo's `ORIGINAL` row.

The resize updates the `ORIGINAL` row in place (same id, ADR-126-01) and deletes the old file. Without a guard, a buyer who downloads after the resize receives the smaller file, and the full-size file is gone.

Feature 112 already protects sold files elsewhere: deleting size variants keeps every one an order item references (`SizeVariant\Delete::orderItemOf()`), and `Rotate` detaches a sold original and keeps its file. The resize changes the row instead of deleting it, so neither guard applies.

## Decision

1. An original that an order item references is never resized. `Eligibility` skips it with the reason `sold`.
2. `OversizedOriginalsQuery` leaves these photos out with the Feature 112 subquery (`orderItemOf()`), so the Maintenance count, the Maintenance batch and `lychee:resize-originals` never select them. The skip is not recorded in `original_resize_skips`: the query already sees it.
3. A photo offered for sale with an ORIGINAL option but not sold yet is resized like any other.

## Consequences

### Positive
- A file someone paid for never changes, the same rule as for deletes and rotations.
- No shop rules in the resize beyond one subquery on `order_items`.

### Negative
- After a resize, a new ORIGINAL sale of that photo delivers the resized file.
- Sold originals keep their full size, so a shop library saves less space.

## Alternatives Considered

- **Also skip photos offered for sale with an ORIGINAL option (Q-126-13 B):** what the shop sells as the original would stay the original, but the query must read purchasables on the photo and on its albums.
- **Resize them anyway and warn (Q-126-13 C):** buyers could lose what they paid for.

## Security / Privacy Impact

- None.

## Operational Impact

- One `NOT EXISTS` on `order_items.size_variant_id` in the selection query, and one existence query per eligibility check.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md` (FR-126-02, FR-126-08, S-126-26)
- Related ADRs: ADR-126-01, ADR-126-02
- Related issues / PRs: #5067 (review)
