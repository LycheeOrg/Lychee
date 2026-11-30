# Feature 043 – Webshop Print & Pixel Sizes

| Field | Value |
|-------|-------|
| Status | Implemented ([PR #4388](https://github.com/LycheeOrg/Lychee/pull/4388)) |
| Last updated | 2026-11-30 |
| Owners | LycheeOrg |
| Linked plan | `docs/specs/4-architecture/features/043-webshop-print-pixel-sizes/plan.md` |
| Linked tasks | `docs/specs/4-architecture/features/043-webshop-print-pixel-sizes/tasks.md` |
| Roadmap entry | #043 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

This feature extends the Lychee webshop beyond digital size variants (MEDIUM, MEDIUM2X, ORIGINAL, FULL) to support **physical print orders** (at photographer-configured print sizes in cm or inches, with optional paper-type) and **custom pixel-size digital exports**. The admin defines a global catalogue of available print sizes and pixel sizes (dimensions only, no price). When creating or editing a purchasable, the photographer selects which print/pixel sizes to offer and sets a price for each. When a basket contains at least one print item, the checkout step collects a shipping address. A new admin configuration page manages the global print/pixel size catalogue. A new `PurchasableLicenseType::PRINT` enum value is introduced; print and pixel-size order items carry this license type automatically.

**Affected modules:** Database (new `print_sizes`, `pixel_sizes`, `purchasable_print_sizes`, `purchasable_pixel_sizes` tables; migrations for `orders` and `order_items`), Enum (`PurchasableLicenseType`), Models (`Order`, `OrderItem`, `Purchasable`, new `PrintSize`/`PixelSize`/`PurchasablePrintSize`/`PurchasablePixelSize`), Application services (`BasketService`, `CheckoutService`, `PurchasableService`), REST API (new management routes, extended basket/checkout/purchasable endpoints), UI (basket item type selector, shipping address form, admin print/pixel size catalogue page, extended purchasable prices form).

## Goals

- Allow customers to purchase photos as physical prints at photographer-defined print sizes (width × height, unit cm or inch, optional paper type).
- Allow customers to purchase photos at photographer-defined pixel sizes (width × height in pixels).
- Retain the existing size-variant purchase flow with zero regression.
- Introduce `is_print` boolean on `OrderItem` to distinguish physical from digital items.
- Collect a shipping address at checkout when the order contains at least one print item; store it on the `Order`.
- Provide a dedicated admin page to manage the global catalogue of available print and pixel sizes (no prices — only dimensions/labels).
- Per-purchasable: photographer selects which sizes to offer and sets prices for each in the existing purchasable management UI.
- Introduce `PurchasableLicenseType::PRINT = 'print'` so print and pixel-size order items carry a distinct license type, without exposing the personal/commercial/extended dimension for these item types.

## Non-Goals

- Automatic fulfilment of print orders (manual offline step; system records shipping address only).
- Integration with third-party print-on-demand services.
- Per-print-size price overrides at album or photo level beyond the per-purchasable assignment already described.
- Bulk discount or coupon codes.
- Currency conversion or multi-currency support.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-043-01 | Admin can create print sizes in the global catalogue | Admin POSTs `{ label, width, height, unit: "cm"\|"inch", paper_type: string\|null, is_active }` to `POST /api/v2/Shop/Management/PrintSize`. Record persisted in `print_sizes` table. | Width and height are positive integers; unit is `cm` or `inch`; label ≤ 100 chars; paper_type ≤ 100 chars if provided. No price stored here. | 422 with field-level errors when validation fails. | None. | Q-043-01 B, Q-043-04 B, additional requirement |
| FR-043-02 | Admin can create pixel sizes in the global catalogue | Admin POSTs `{ label, width, height, is_active }` to `POST /api/v2/Shop/Management/PixelSize`. Record persisted in `pixel_sizes` table. | Width and height are positive integers; label ≤ 100 chars. No price stored here. | 422 with field-level errors when validation fails. | None. | Q-043-01 B, Q-043-04 B |
| FR-043-03 | Admin can update and delete print/pixel sizes | Admin PUTs `{ print_size_id, label, width, height, unit, paper_type, is_active }` to `PUT /api/v2/Shop/Management/PrintSize` (pixel: `{ pixel_size_id, label, width, height, is_active }` to `PUT /api/v2/Shop/Management/PixelSize`) and DELETEs the same path with `{ print_size_id }` / `{ pixel_size_id }`: the ID travels in the body, not the URL. Deleting a catalogue entry cascades to its `purchasable_print_sizes` / `purchasable_pixel_sizes` rows; order items keep their snapshot columns and their `print_size_id` / `pixel_size_id` become `null`. The delete dialog (`SizeDeleteDialog.vue`) says existing orders are not affected and does not report whether the size is assigned. | Record must exist (`exists:print_sizes,id` / `exists:pixel_sizes,id` on update); admin session required. | 404 if not found; 403 if unauthorised. | None. | User requirement, Q-043-10 |
| FR-043-04 | Admin can enable or disable individual print/pixel sizes | `is_active` boolean controls customer-facing visibility: inactive sizes are left out of `GET /api/v2/Shop/Catalogue/Purchasable/{purchasable_id}/Sizes`. The basket endpoints do not re-check `is_active`, so an inactive size still assigned to a purchasable can be added by a client that knows its ID. | `is_active` required on update. | 422 if missing. | None. | User requirement |
| FR-043-05 | Photographer assigns print sizes to a purchasable with per-size prices | The photographer sends `{ print_sizes: [{ print_size_id, price }] }` (price in cents) with `POST /api/v2/Shop/Management/Purchasable/Photo`, `POST /api/v2/Shop/Management/Purchasable/Album` or `PUT /api/v2/Shop/Management/Purchasable/Price`. Each entry is persisted in `purchasable_print_sizes.price_cents`. | Each `print_size_id` must reference an existing print size (`exists:print_sizes,id`); `price` integer from 0 to 1,000,000; one row per (purchasable, print size). | 422 on validation error. | None. | Q-043-01 B, Q-043-04 B, Q-043-14 |
| FR-043-06 | Photographer assigns pixel sizes to a purchasable with per-size, per-license prices | The photographer sends `{ pixel_sizes: [{ pixel_size_id, license_type, price }] }` on the same three endpoints as FR-043-05. Each entry is persisted in `purchasable_pixel_sizes` with its `license_type`: a pixel size is priced per license, like a size variant. | Each `pixel_size_id` must reference an existing pixel size; `license_type` must be a `PurchasableLicenseType` value; `price` integer from 0 to 1,000,000; one row per (purchasable, pixel size, license). | 422 on validation error. | None. | Q-043-01 B, Q-043-04 B, Q-043-11 |
| FR-043-07 | Customer can add a print-size order item to the basket | `POST /api/v2/Shop/Basket/Print` accepts `{ photo_id, album_id, print_size_id, email?, notes? }`. `OrderService::addPrintPhotoToOrder()` creates an `OrderItem` with `is_print = true`, `print_size_id` set, `pixel_size_id = null`, `size_variant_type = ORIGINAL` (placeholder: fulfilment keys on `is_print`) and `license_type = print`. The price comes from the `purchasable_print_sizes` row of the photo's effective purchasable (`getEffectivePurchasableForPhoto($photo, $album_id)`: the photo's own purchasable, else the album's). Snapshot columns (`print_width`, `print_height`, `print_unit`, `print_paper_type`) are copied from the catalogue entry. | `print_size_id` must exist and be assigned to that purchasable; the photo must be purchasable. | 404 when the photo or the print size does not exist; 403 (`InvalidPurchaseOptionException`) when the size is not assigned; 403 (`PhotoNotPurchasableException`) when the photo is not purchasable. | None. | Q-043-01 B, Q-043-02, Q-043-06 |
| FR-043-08 | Customer can add a pixel-size order item to the basket | `POST /api/v2/Shop/Basket/Pixel` accepts `{ photo_id, album_id, pixel_size_id, license_type, email?, notes? }`. `OrderService::addPixelPhotoToOrder()` creates an `OrderItem` with `is_print = false`, `pixel_size_id` set, `print_size_id = null`, `size_variant_type = ORIGINAL` (placeholder) and the license the customer chose. The price comes from the `purchasable_pixel_sizes` row matching (pixel size, license) on the photo's effective purchasable. Snapshot columns (`pixel_width`, `pixel_height`) are populated. | `pixel_size_id` must exist; a `purchasable_pixel_sizes` row must exist for that pixel size and license. | 404 when the photo or the pixel size does not exist; 403 when the size and license pair is not offered or the photo is not purchasable. | None. | Q-043-01 B, Q-043-02, Q-043-11 |
| FR-043-09 | Existing size-variant basket flow is unchanged | `POST /api/v2/Shop/Basket/Photo` and `POST /api/v2/Shop/Basket/Album` keep their contract: a size variant and a license only. Album basket adds never create print or pixel items; print and pixel sizes on an album purchasable apply when a single photo of that album is added through `/Basket/Print` or `/Basket/Pixel`. `is_print = false`, new FK columns `null`. | Regression tests for existing digital purchases pass. | No regression on existing API contract. | None. | Backward compat, Q-043-06 |
| FR-043-10 | `PurchasableLicenseType::PRINT` enum value is introduced | A new case `PRINT = 'print'` is added to `App\Enum\PurchasableLicenseType`. Print items carry this value and are not offered personal/commercial/extended. Pixel-size items carry the personal, commercial or extended license the customer chose (FR-043-08), so `is_print = true` and `license_type = print` coincide. `order_items.license_type` is a `string(50)` column: the new value needs no schema change. | Enum serialises and deserialises `'print'` without error. | Existing digital items unaffected. | None. | Q-043-02, Q-043-09, Q-043-11 |
| FR-043-11 | `is_print` boolean on `OrderItem` distinguishes physical from digital | `is_print = true` means the item requires physical fulfilment. Digital size-variant and pixel-size items have `is_print = false`. | Migration adds `is_print BOOLEAN NOT NULL DEFAULT FALSE`. | Any item without explicit print intent defaults to `false`. | None. | User requirement |
| FR-043-12 | Order snapshot captures print/pixel size dimensions at basket-add time | `OrderItem` stores `print_width`, `print_height`, `print_unit`, `print_paper_type`, `pixel_width`, `pixel_height` at basket-add time. Changes to the catalogue after purchase do not affect historical records. | Values match catalogue entry at add time. Nullable for non-print/non-pixel items. | No action if item is a standard size variant. | None. | Data integrity |
| FR-043-13 | Pixel-size fulfilment follows the existing `download_link` mechanism | A pixel-size `OrderItem` has `is_print = false` and `pixel_size_id` set. `OrderCompletedListener::fullfillOrder()` skips print and pixel items (`is_print` or `pixel_size_id !== null`), so the order stays COMPLETED until the photographer sets a `download_link` (same admin action as FULL size). | Existing fulfilment infrastructure applies unchanged. | Order not closed while a print or pixel item has no `download_link`. | None. | Q-043-03 A |
| FR-043-14 | Checkout collects shipping address when basket contains print items | If the order has any item where `is_print = true` (`OrderManagement` store getter `hasPrintItems`), the checkout `InfoSection` step renders shipping address fields and the client (`useStepOne`) requires street name, city, post code and country before continuing. `POST /api/v2/Shop/Checkout/Create-session` accepts the fields as optional (`shipping_country` two letters) and stores those provided. | Client side: required fields non-empty. Server side: no field is required at Create-session; payment is refused by FR-043-19. | `POST /api/v2/Shop/Checkout/Process` answers `is_success = false` ("Order cannot be checked out.") when prints are present and the address is incomplete. | None. | User requirement, Q-043-17 |
| FR-043-15 | Shipping address is stored on the `Order` | `orders` table gains columns: `shipping_street_name`, `shipping_street_number`, `shipping_additional_info`, `shipping_city`, `shipping_post_code`, `shipping_country` (all `string\|null`). | Populated by `CheckoutService` before payment initiation. | All null for digital-only orders. | None. | User requirement |
| FR-043-16 | Order management screen shows shipping address for print orders | `GET /api/v2/Shop/Order/{id}` response includes `shipping_address` sub-object when any item is `is_print = true`. | Shipping fields in `OrderResource` when non-null. | Block hidden in UI for digital-only orders. | None. | User requirement |
| FR-043-17 | Customer-facing catalogue returns active print/pixel sizes with per-purchasable prices | `GET /api/v2/Shop/Catalogue/Purchasable/{purchasable_id}/Sizes`, where `purchasable_id` is the integer `purchasables.id`, returns `{ print_sizes: [...], pixel_sizes: [...] }`: the active entries assigned to that purchasable with their price (pixel entries one per license). There is no album-scope check beyond the `support:pro` group (`GetCatalogueSizesRequest::authorize()` returns `true`); the client takes the ID from the album catalogue (`GET /Shop`). | Only active sizes assigned to the purchasable returned. | Empty arrays when none assigned or active. | None. | Q-043-01 B, Q-043-07 |
| FR-043-18 | Admin management page lists, creates, updates, deletes print/pixel sizes | Admin Vue page `PrintPixelSizesAdmin.vue` (v7 and v8, `views/admin/shop/`) at route `/admin/shop/sizes` (`shop-sizes`), with `PrintSizeFormDialog.vue`, `PixelSizeFormDialog.vue` and `SizeDeleteDialog.vue`. Supports full CRUD for the global catalogue via management endpoints. No prices shown here. | Admin-only route. | Error toast on API failure. | None. | User requirement, Q-043-12 |
| FR-043-19 | `canProcessPayment()` on Order requires shipping address when prints present | `Order::canProcessPayment()` first applies the existing identity checks: with an email the order passes; without one, an order holding FULL items or a guest order (`user_id = null`) is refused. The shipping check then applies on its own, whatever the email: any `is_print = true` item with an empty street name, city, post code or country returns `false`. Print items do not require an email. | Unit test covers both paths. | Payment initiation blocked (`CheckoutService::processPayment()`). | None. | Data integrity, Q-043-08 |
| FR-043-20 | New routes are behind `support:pro` middleware | All new API routes (`/api/v2/Shop/Management/PrintSize`, `/PixelSize`, `/api/v2/Shop/Basket/Print`, `/Basket/Pixel`, `/api/v2/Shop/Catalogue/Purchasable/{purchasable_id}/Sizes`) sit inside the existing `support:pro` middleware group. | No new public endpoints. | 403 for non-pro installations. | None. | Q-043-05 A |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-043-01 | No regression on existing digital purchase flow | Backward compat | All existing Webshop feature tests continue to pass. | Existing Webshop test suite | Quality bar |
| NFR-043-02 | Migrations are reversible | Maintainability | `php artisan migrate:rollback` succeeds without data loss in test environment. | Laravel migration tooling | Coding standard |
| NFR-043-03 | Code follows Lychee PHP conventions | Maintainability | License headers, snake_case, strict comparison, PSR-4, no `empty()`. php-cs-fixer clean. PHPStan level 6 passes. | php-cs-fixer, phpstan | Coding convention |
| NFR-043-04 | API validation returns field-level 422 errors | User experience | Each invalid field name listed in `errors` response body. | FormRequest classes | API standard |
| NFR-043-05 | Shipping address fields are validated server-side | Security & data integrity | Required fields enforced by FormRequest; no raw HTML injection. | FormRequest | Security standard |
| NFR-043-06 | Existing `OrderItem` MoneyCast and relations preserved | Data integrity | No changes to existing `price_cents` cast or size-variant relations. | MoneyCast, BelongsTo | Backward compat |

## UI / Interaction Mock-ups

The new strings live in `lang/<locale>/webshop.php` (none in `dialogs.php`, Q-043-16). Every screen below exists in both v7 and v8.

### 1. Basket Item Type Selector (customer-facing)

Reuses the add-to-basket modal `BuyMeDialog.vue` (`components/forms/gallery-dialogs/`; sizes loaded by `composables/album/buyMeActions.ts`); a radio/button group selects the item type before revealing the relevant size picker. Print items get the `print` license automatically; pixel-size items keep the license picker (Q-043-11).

```
┌──────────────────────────────────────────────────────────┐
│  Add to Basket: "Sunset over the Alps"                   │
├──────────────────────────────────────────────────────────┤
│                                                          │
│  Type:  [ Digital file ]  [ Print ]  [ Pixel size ]      │
│                 ↑ button group / radio, reuses modal     │
│                                                          │
│  [If "Digital file" selected]                            │
│  Size:    [MEDIUM ▼]                                     │
│  License: [Personal ▼]                                   │
│                                                          │
│  [If "Print" selected]                                   │
│  Print size: [20×30 cm – Glossy – €25.00 ▼]              │
│  (license_type = print, set by server automatically)     │
│                                                          │
│  [If "Pixel size" selected]                              │
│  Pixel size: [3000×2000 px – €12.00 ▼]                   │
│  License:    [Personal ▼]                                │
│                                                          │
│              [ Add to basket ]                           │
└──────────────────────────────────────────────────────────┘
```

### 2. Checkout – Shipping Address Step (shown only when basket contains print items)

```
┌──────────────────────────────────────────────────────────┐
│  Your info                                               │
├──────────────────────────────────────────────────────────┤
│  Email: _______________________ *                        │
│                                                          │
│  ── Shipping address (required for print orders) ──      │
│  Street name:        _______________________ *           │
│  Street number:      ________                            │
│  Additional info:    _______________________             │
│  City:               _______________________ *           │
│  Post code:          ______________ *                    │
│  Country:            [Select country ▼]        *         │
│                                                          │
│  ☐ I agree to the Terms and Privacy Policy               │
│                              [ Next → ]                  │
└──────────────────────────────────────────────────────────┘
```

### 3. Admin Print/Pixel Sizes Page (`/admin/shop/sizes`)

No prices are stored here. Prices are set per-purchasable in the purchasable management UI.

```
┌──────────────────────────────────────────────────────────┐
│  Shop › Print & Pixel Sizes                              │
├──────────────────────────────────────────────────────────┤
│  [ + Add Print Size ]        [ + Add Pixel Size ]        │
│                                                          │
│  PRINT SIZES                                             │
│  ┌───────────────────────────────────────────────────┐  │
│  │ Label          │ W × H   │ Unit │ Paper type │ Act │  │
│  │ Small print    │ 10 × 15 │ cm   │ Glossy     │  ✓  │  │
│  │ Standard print │ 20 × 30 │ cm   │ Matte      │  ✓  │  │
│  │ US Letter      │  8 × 10 │ inch │ (none)     │  ✗  │  │
│  └───────────────────────────────────────────────────┘  │
│  [Edit] [Delete] per row                                 │
│                                                          │
│  PIXEL SIZES                                             │
│  ┌───────────────────────────────────────────────────┐  │
│  │ Label          │ W × H             │ Active        │  │
│  │ Web (1080p)    │ 1920 × 1080 px    │  ✓            │  │
│  │ Print-ready    │ 3000 × 2000 px    │  ✓            │  │
│  └───────────────────────────────────────────────────┘  │
│  [Edit] [Delete] per row                                 │
└──────────────────────────────────────────────────────────┘
```

### 4. Purchasable Management – Print/Pixel Size Pricing

Extends the purchasable form `AlbumPurchasable.vue` (`components/forms/album/`): beside `PricesInput.vue`, `PrintSizePricesInput.vue` and `PixelSizePricesInput.vue` (`components/forms/shop-management/`) select and price the print and pixel sizes for that purchasable; pixel sizes are priced per license.

```
┌──────────────────────────────────────────────────────────┐
│  Edit Purchasable: "Sunset over the Alps"                │
├──────────────────────────────────────────────────────────┤
│  … existing digital size prices …                        │
│                                                          │
│  PRINT SIZES (select from global catalogue)              │
│  ┌──────────────────────────────────────────────┐       │
│  │ [Small print – 10×15 cm Glossy ▼] Price: €__ │       │
│  │ [Standard print – 20×30 cm Matte ▼] Price: €_│       │
│  │ [ + Add print size ]                         │       │
│  └──────────────────────────────────────────────┘       │
│                                                          │
│  PIXEL SIZES (select from global catalogue)              │
│  ┌──────────────────────────────────────────────┐       │
│  │ [Web 1080p – 1920×1080 px ▼] Price: €___     │       │
│  │ [ + Add pixel size ]                         │       │
│  └──────────────────────────────────────────────┘       │
└──────────────────────────────────────────────────────────┘
```

### 5. Order Management – Shipping Address Panel

```
┌──────────────────────────────────────────────────────────┐
│  Order #1042  [COMPLETED]  2026-05-20                    │
├──────────────────────────────────────────────────────────┤
│  Items:                                                  │
│  • "Sunset Alps" – 20×30 cm Matte print – €25.00 [PRINT]│
│  • "City Night" – MEDIUM digital – Personal – €5.00     │
│                                                          │
│  Shipping address:                                       │
│    Hauptstraße 42, Apt 3B                                │
│    Berlin, 10115, Germany                                │
└──────────────────────────────────────────────────────────┘
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-043-01 | Admin creates a print size with valid cm dimensions and paper type → persisted, returned in management list |
| S-043-02 | Admin creates a print size with unit "inch" and no paper type → persisted with `paper_type = null` |
| S-043-03 | Admin creates a pixel size with valid px dimensions → persisted |
| S-043-04 | Admin updates a print size label and paper type → changes reflected in catalogue |
| S-043-05 | Admin deletes a print size → removed; its purchasable assignments are deleted (cascade); existing order items keep their snapshot and their `print_size_id` becomes `null` |
| S-043-06 | Admin disables a print size → not returned in customer catalogue |
| S-043-07 | Photographer assigns a print size to a purchasable with price → `purchasable_print_sizes` row created |
| S-043-08 | Photographer assigns a pixel size to a purchasable with price → `purchasable_pixel_sizes` row created |
| S-043-09 | Customer views catalogue for a purchasable → only active, assigned print/pixel sizes returned with prices |
| S-043-10 | Customer adds a print item through `/Basket/Print` → `is_print = true`, `license_type = 'print'`, dimensions snapshotted |
| S-043-11 | Customer adds a pixel-size item through `/Basket/Pixel` with a license → `is_print = false`, the chosen `license_type`, pixel dims snapshotted |
| S-043-12 | Customer adds a digital size-variant item → existing flow, `is_print = false`, new columns null |
| S-043-13 | Customer proceeds to checkout with only digital items → shipping address fields NOT shown |
| S-043-14 | Customer proceeds to checkout with at least one print item → shipping address fields shown and required |
| S-043-15 | Customer reaches payment without the required shipping fields when the basket has prints → the client blocks the step; `/Checkout/Process` refuses the payment |
| S-043-16 | Customer submits checkout with all required shipping fields → order created with shipping address stored |
| S-043-17 | Admin views order containing a print item → shipping address displayed |
| S-043-18 | Admin views order containing only digital items → shipping address block hidden |
| S-043-19 | Customer tries to add a print size not assigned to that purchasable → 403 error |
| S-043-20 | Admin disables a print size still assigned to a purchasable → it disappears from the catalogue; the basket endpoint does not re-check `is_active` (FR-043-04) |
| S-043-21 | Customer tries to add a non-existent pixel size → 404 error |
| S-043-22 | Existing digital-purchase test suite passes without modification |
| S-043-23 | `Order::canProcessPayment()` returns `false` when prints present and shipping address incomplete |
| S-043-24 | `Order::canProcessPayment()` returns `true` when prints present and shipping address complete |
| S-043-25 | Admin page loads print and pixel size catalogue with no prices |
| S-043-26 | Admin adds a print size via the UI form → appears in list |
| S-043-27 | Admin toggles active/inactive status → API updated, customer catalogue reflects change |
| S-043-28 | `PurchasableLicenseType::PRINT` serialises and deserialises correctly |

## Test Strategy

- **Unit:** `Order::canProcessPayment()` with print items and complete/incomplete shipping address (S-043-23, S-043-24). `OrderItem` snapshot attributes. `PrintSizeService` / `PixelSizeService` create/update/delete. `PurchasableLicenseType::PRINT` enum serialisation (S-043-28).
- **Feature (REST):** `PrintSizeManagementControllerTest` (S-043-01..06), `PixelSizeManagementControllerTest` (S-043-03, S-043-06), `PurchasablePrintPixelPricingTest` (S-043-07..09), `BasketControllerPrintTest` (S-043-10..12, S-043-19..21), `CheckoutShippingAddressTest` (S-043-13..16, S-043-23..24), `OrderResourceShippingTest` (S-043-17..18).
- **Regression:** Run existing `tests/Webshop/` suite unchanged (S-043-22).
- **UI (manual/Playwright):** Admin size catalogue CRUD (S-043-25..27); basket item type selector (S-043-10..12); checkout address form visibility toggle (S-043-13..14); purchasable print/pixel price assignment (S-043-07..08).

## Interface & Contract Catalogue

### Domain Objects

| ID | Description | Modules |
|----|-------------|---------|
| DO-043-01 | `PrintSize`: id, label, width, height, unit (`cm`\|`inch`), paper_type (`string\|null`), is_active | DB, Model, API |
| DO-043-02 | `PixelSize`: id, label, width, height (px), is_active | DB, Model, API |
| DO-043-03 | `PurchasablePrintSize`: id, purchasable_id, print_size_id, price_cents | DB, Model, API |
| DO-043-04 | `PurchasablePixelSize`: id, purchasable_id, pixel_size_id, license_type, price_cents | DB, Model, API |
| DO-043-05 | `OrderItem` extensions: `is_print`, `print_size_id`, `pixel_size_id`, `print_width`, `print_height`, `print_unit`, `print_paper_type`, `pixel_width`, `pixel_height` | DB, Model |
| DO-043-06 | `Order` shipping address fields: `shipping_street_name`, `shipping_street_number`, `shipping_additional_info`, `shipping_city`, `shipping_post_code`, `shipping_country` | DB, Model |
| DO-043-07 | `PurchasableLicenseType::PRINT = 'print'` — new enum case | Enum, DB, API |

`Purchasable::$with` eager-loads `prices`, `printSizes` and `pixelSizes` on every query (Q-043-13).

### API Routes / Services

| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-043-01 | GET /api/v2/Shop/Catalogue/Purchasable/{purchasable_id}/Sizes | Returns active print and pixel sizes assigned to the given purchasable, with per-purchasable prices | `Shop\CatalogueSizesController::sizes`, British spelling kept beside the existing `Shop\CatalogController` (Q-043-15); `purchasable_id` = `purchasables.id`; no album-scope check |
| API-043-02 | GET /api/v2/Shop/Management/PrintSize | Lists all print sizes (admin, no prices) | Requires admin auth |
| API-043-03 | POST /api/v2/Shop/Management/PrintSize | Creates a print size (no price) | Requires admin auth |
| API-043-04 | PUT /api/v2/Shop/Management/PrintSize | Updates a print size | Requires admin auth; `print_size_id` in the body |
| API-043-05 | DELETE /api/v2/Shop/Management/PrintSize | Deletes a print size | Requires admin auth; `print_size_id` in the body; cascades to `purchasable_print_sizes` |
| API-043-06 | GET /api/v2/Shop/Management/PixelSize | Lists all pixel sizes (admin, no prices) | Requires admin auth |
| API-043-07 | POST /api/v2/Shop/Management/PixelSize | Creates a pixel size | Requires admin auth |
| API-043-08 | PUT /api/v2/Shop/Management/PixelSize | Updates a pixel size | Requires admin auth; `pixel_size_id` in the body |
| API-043-09 | DELETE /api/v2/Shop/Management/PixelSize | Deletes a pixel size | Requires admin auth; `pixel_size_id` in the body; cascades to `purchasable_pixel_sizes` |
| API-043-10 | POST /api/v2/Shop/Basket/Print, POST /api/v2/Shop/Basket/Pixel | Add a print item or a pixel-size item; `/Basket/Photo` and `/Basket/Album` unchanged | Print: `license_type = print` set by the server; pixel: `license_type` chosen by the customer |
| API-043-11 | POST /api/v2/Shop/Checkout/Create-session (extended) | Accepts shipping address fields | Optional and stored when provided; payment refused at `/Checkout/Process` when prints are present and the address is incomplete (FR-043-14, FR-043-19) |
| API-043-12 | POST /api/v2/Shop/Management/Purchasable/Photo, POST /api/v2/Shop/Management/Purchasable/Album (extended) | Accept `print_sizes` and `pixel_sizes` arrays with per-size prices | Persist to `purchasable_print_sizes` / `purchasable_pixel_sizes` |
| API-043-13 | PUT /api/v2/Shop/Management/Purchasable/Price (extended) | Updates print/pixel size prices for a purchasable; `purchasable_id` in the body | Replaces existing per-purchasable print/pixel size entries (Q-043-14) |

### Telemetry Events

None. No new telemetry events introduced by this feature.

---

*Last updated: 2026-11-30 (aligned with the code shipped in PR #4388; Q-043-06 … Q-043-17 resolved as implemented)*
