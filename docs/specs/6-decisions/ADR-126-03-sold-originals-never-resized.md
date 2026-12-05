# ADR-126-03: Sold Originals and Photos in the Shop Are Never Resized

- **Status:** Accepted
- **Date:** 2026-12-04 (amended 2026-12-05, Q-126-15)
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md), Feature 112 (sold size variants kept on delete)
- **Related open questions:** Q-126-13, Q-126-15

## Context

The shop sells size variants. An order item links to the size variant it sold by `size_variant_id`, and the buyer's download reads that size variant's `short_path` (`OrderItem::getContentUrlAttribute()`). For an ORIGINAL product, that is the photo's `ORIGINAL` row.

The resize updates the `ORIGINAL` row in place (same id, ADR-126-01) and deletes the old file. Without a guard, a buyer who downloads after the resize receives the smaller file, and the full-size file is gone.

Feature 112 already protects sold files elsewhere: deleting size variants keeps every one an order item references (`SizeVariant\Delete::orderItemOf()`), and `Rotate` detaches a sold original and keeps its file. The resize changes the row instead of deleting it, so neither guard applies.

An order item gets its `size_variant_id` only when the order completes (`OrderCompletedListener::fullfillOrder()`), without the photo's file lock. A sale linked between the eligibility check and the resize commit, or a paid ORIGINAL item not linked yet, escapes a guard on order items alone (third review of PR #5067, Q-126-15).

The shop offers photos through `purchasables` rows: one on an album (`photo_id` NULL) covers the photos the album contains (`photo_album`), one on a photo covers that photo. `PurchasableService::createPurchasableForAlbum()` writes a row for each sub-album when the offer applies to them, so the shop never looks at parent albums.

## Decision

1. An original that an order item references is never resized. `Eligibility` skips it with the reason `sold`.
2. A photo offered in the shop is never resized (Q-126-15 A): a `purchasables` row exists for the photo itself, or for an album that contains it, active or not, whatever products it prices. `Eligibility` skips it with the reason `purchasable`. The upload pipe uses the same check, after `SetParent` has linked the photo to its album, so an upload into a shop album keeps its full size.
3. `OversizedOriginalsQuery` leaves both out, with the Feature 112 subquery (`orderItemOf()`) and the shop-offer subquery of `Eligibility::shopOfferOf()`, so the Maintenance count, the Maintenance batch and `lychee:resize-originals` never select them. Neither skip is recorded in `original_resize_skips`: the query already sees them, and a photo that leaves the shop becomes resizable again.
4. Rule 1 stays: an original sold from an album that has left the shop keeps its full size.

## Consequences

### Positive
- A file someone paid for never changes, the same rule as for deletes and rotations.
- An original cannot be bought while it is resized, because a photo that can be bought is never resized. No lock in the payment flow, no change to the shop code.
- The resize reads two tables of the shop (`order_items`, `purchasables`) and none of its pricing rules.

### Negative
- Photos in shop albums keep their full size, so a shop library saves no space, even when only small sizes are on sale.
- A photo resized before it was added to the shop is sold as its resized file.
- A photo added to the shop while its resize runs is not covered: the offer, a purchase and its payment would all have to happen within one resize.

## Alternatives Considered

- **Skip only photos whose offer prices an ORIGINAL (Q-126-13 B):** resizes more photos, but ties the resize to the price list, and a photographer who adds an ORIGINAL price later sells a resized file.
- **Count a paid ORIGINAL item not linked yet, and check again in the commit (Q-126-15 B):** a sale paid between the check and the commit still sees the resized file.
- **Take the photo's file lock when an order links the ORIGINAL (Q-126-15 C):** closes the race, but a busy lock throws while the payment completes.
- **Resize them anyway and warn (Q-126-13 C):** buyers could lose what they paid for.

## Security / Privacy Impact

- None.

## Operational Impact

- Two `NOT EXISTS` subqueries in the selection query (`order_items.size_variant_id`; `purchasables` on the photo or on one of its albums through `photo_album`), and two existence queries per eligibility check.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md` (FR-126-02, FR-126-08, S-126-26, S-126-28)
- Related ADRs: ADR-126-01, ADR-126-02
- Related issues / PRs: #5067 (review)
