# Feature 129 – Album Photo Culling

| Field | Value |
|-------|-------|
| Status | Ready for implementation |
| Last updated | 2026-12-06 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #129 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
A photo can be linked into several albums (`photo_album` pivot, Feature 064/092), yet its highlight is a single `photos.is_highlighted` flag shared by every album. Highlight drives album-specific behaviour (cover choice, sort order, `photo_album.bucket_key`), so highlighting a photo for one album changes every other album it is in. This feature moves highlighting to the photo-in-album (`photo_album`, ADR-129-01) and adds two culling values on the same row: a cull status (picked, rejected) and a colour label (red, yellow, green, blue), with album-view filters, search tokens, keyboard shortcuts and a setting to hide rejected photos. Highlight and pick stay separate concepts: highlight is presentation (Highlighted smart album, cover, sorted first), pick is a culling decision (Q-129-05).

Who may highlight and who may cull become album permissions, `grants_highlight` and `grants_cull`, below edit in the order admin > owner > edit > highlight / cull. They replace the instance setting `photos_star_visibility` (ADR-129-02).

**Edition.** Culling is a **Pro edition** feature (owner directive 2026-12-06): cull status, colour labels, their filters, search tokens, badges, dock buttons, context-menu entries, keys, the `grants_cull` permission and the hide-rejected setting. Storing highlight per album and `grants_highlight` apply to every edition.

Affected layers: migrations (`photo_album`, `photos`, `access_permissions`, `albums`, `configs`), `PhotoBucketComputer`/`BucketScheme`, `SortingDecorator`, album cover and count jobs (`Thumb`, `RecomputeAlbumStatsJob`), every `photo_album` writer (`SetParent`, `MoveOrDuplicate`, `Merge`, `Trash`, `Delete`), `SetHighlighted` and new actions, `AlbumPolicy`/`PhotoPolicy`/`AlbumQueryPolicy`, sharing and protection-policy requests and resources, search token strategies (Feature 027), REST v2 write endpoints, v3 listing resources, `PhotoResource`, MCP `set_photo_highlighted`, v8 frontend, v7 highlight toggle.

## Goals
- G1: highlight is stored per photo-in-album; highlighting a photo in one album never changes another album.
- G2: each photo-in-album can carry a cull status (picked, rejected, none) and a colour label (red, yellow, green, blue, none), independent of highlight.
- G3: the album view filters photos by colour label and cull status; search finds them by `label:` and `cull:` tokens.
- G4: album cover choice and highlight sorting read the album's own highlight; rejected photos are never chosen as cover automatically.
- G5: highlight and cull rights are album permissions; `photos_star_visibility` is gone.
- G6: rejected photos can be hidden from visitors or from everyone, by an instance default and a per-album override.
- G7: culling is available only on Pro instances; other editions keep the stored values, without effect.

## Non-Goals
- N1: more than four colours (purple, custom colours, colour names). The stored value is an enum so a fifth colour stays a small change.
- N2: reading or writing XMP labels or flags (`xmp:Label`, Lightroom flags) on import or export.
- N3: new MCP tools for cull status or colour labels; only `set_photo_highlighted` changes (it gains the album). MCP read tools (`Present`) do not expose cull status or colour labels.
- N4: per-user culling state; state is shared per photo-in-album (Q-129-01).
- N5: a dedicated "delete all rejected" action; the editor filters on Rejected, selects all, then moves or deletes.
- N6: culling UI in v7 (Q-129-10), and the two new grants in the v7 sharing dialogs; v7 only keeps a working highlight toggle (FR-129-19).
- N7: hiding rejected photos outside their album (smart albums, search, timeline, the global map); hiding is per album (Q-129-12).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-129-01 | Highlight is stored on `photo_album.is_highlighted` (boolean, default false). | Toggling highlight in album X updates only the `(photo, X)` row, then `photos.is_highlighted` (FR-129-09). | `album_id` required: a regular album (not smart, tag or person) that contains every given photo. | 422 when the album is not regular or a photo is not in it; 403 per FR-129-07. | None. | Owner directive 2026-12-06; Q-129-01 A; ADR-129-01. |
| FR-129-02 | Cull status on `photo_album.cull_status`: `picked`, `rejected` or `NULL` (enum `App\Enum\CullStatus`). | Setting a status updates only that photo-in-album row; `NULL` clears it. | As FR-129-01; value in the enum or null. | As FR-129-01; 402 when the instance is not Pro (FR-129-15). | None. | Owner directive 2026-12-06; Q-129-01 A. |
| FR-129-03 | Colour label on `photo_album.colour_label`: `red`, `yellow`, `green`, `blue` or `NULL` (enum `App\Enum\ColourLabel`). | Setting a label replaces the previous one (one label per photo-in-album); `NULL` clears it. | As FR-129-02. | As FR-129-02. | None. | Owner directive 2026-12-06; Q-129-01 A. |
| FR-129-04 | Existing highlights migrate to the pivot. | Every `photo_album` row of a photo with `photos.is_highlighted = true` gets `is_highlighted = true`; then `photos.is_highlighted` is recomputed as derived (FR-129-09), which clears it on unsorted photos. | — | Rollback drops the new columns; `photos.is_highlighted` keeps its derived values. | None. | Q-129-02 A. |
| FR-129-05 | The album's own highlight and cull status drive its order and cover. | Sorting by `is_highlighted` reads `photo_album.is_highlighted` in a regular album's own listing and in its cover queries, and `photos.is_highlighted` everywhere else (smart, tag and person albums, search, timeline). The caller states which case applies: `PhotoQueryPolicy` left-joins `photo_album` into every photo query, so the presence of the join says nothing. The automatic cover (`Thumb`, `RecomputeAlbumStatsJob`) reads the row through which the photo belongs to the album (for covers taken from descendants: the descendant's row) and, on a Pro instance, skips rows that are `rejected`. An explicit cover chosen by the owner is kept even when rejected. Setting or clearing `rejected` reruns the stats job of that album (which propagates to ancestors). | — | — | None. | G4; Q-129-06 C; Q-129-14 B. |
| FR-129-06 | `photo_album.bucket_key` for the `is_highlighted` sort column uses the row's own highlight. | Toggling highlight recomputes the key of that row only, not every row of the photo. | — | — | None. | G1, FR-092-03. |
| FR-129-07 | Highlight and cull are album permissions. | `access_permissions` gains `grants_highlight` and `grants_cull` (boolean, default false), on user, group and public (guest) permissions alike. User and group grants are set through the sharing endpoints, public grants through the protection policy, with the same rules on who may give which grant. May highlight in album X: everyone `AlbumPolicy::CAN_EDIT` allows (admin, owner with `may_edit`, `grants_edit`; an owner without `may_edit` needs a grant like anyone else, Q-129-18 A), or the user's, a group's or the public permission on X has `grants_highlight`. May cull (cull status and colour label) in X: everyone `CAN_EDIT` allows, or such a permission has `grants_cull`, and the instance is Pro. Highlight and cull rights are independent. Grants from several groups merge like the other grants (ADR-0004). Stored grant values do not depend on Edit: the dialogs only display Edit as implying both. `AlbumRightsResource` (v2 and v3) gains `can_highlight` and `can_cull`. The v8 sharing dialog, bulk sharing, the create-and-share dialog and the protection-policy dialog show both grants; `grants_cull` only on Pro. | Grant values are booleans; `grants_cull = true` on a non-Pro instance → 422 (`BooleanRequireSupportRule(false, …, Status::PRO_EDITION)`, as `grants_upload` uses it). | 403 when the right is missing. | None. | Q-129-03 D; Q-129-11 A; Q-129-18 A; ADR-129-02. |
| FR-129-08 | Read visibility. | Cull status and colour label are sent only to users who may highlight or cull in the album (FR-129-07): admin, owner, `grants_edit`, `grants_cull`, `grants_highlight`. `is_highlighted` is sent as today. The ⚑ flag (thumbnail, dock, header) shows, in a regular album, to users with `can_highlight` on it; outside a regular album, read-only to users with `can_edit` on the current view. | — | Field omitted (`Optional`) for everyone else. | None. | Q-129-04 A, extended by the owner; Q-129-11 A. |
| FR-129-09 | Views without an album. | `photos.is_highlighted` becomes derived: true when at least one `photo_album` row of the photo is highlighted. Only the code that writes `photo_album` updates it (FR-129-10, NFR-129-02); nothing sets it directly. Unsorted photos, smart, tag and person albums, search, timeline, map, Insights, MCP and the Highlighted smart album keep reading it and only display it: no highlight action outside a regular album, unsorted photos cannot be highlighted, and the Highlighted smart album is no longer an upload target (`InitParentAlbum` loses its highlight branch). Cull status and colour labels are never shown outside a regular album; search tokens (FR-129-17) only filter. | — | Highlight request without a regular album → 422 (FR-129-01). | None. | Q-129-02 A; ADR-129-01. |
| FR-129-10 | Linking keeps the values. | A move (`MoveOrDuplicate` with a source album) and `Merge` write the source row's `is_highlighted`, `cull_status` and `colour_label` on the destination row. When the destination already had a row for the photo, the source row wins; when a merged photo is in several origin albums, the origin listed first in the request wins. Copy (`Photo::copy`) gains an optional `from_id`, the album the user copies from, as move already has: each photo takes the values of its row in that album when it has one, and starts clean otherwise (no `from_id`, a smart, tag or person album, or no row). v7, v8 and MCP `copy_photos` send it when the copy starts from an album view (Q-129-17 A). Moving to the root (no destination album) drops them with the row. Every writer recomputes `photos.is_highlighted` of the photos it touched. | — | — | None. | Q-129-07 B; Q-129-17 A. |
| FR-129-11 | Album view filters by colour label and cull status. | In the browser, next to the rating filter (`PhotoThumbPanelControl.vue`, `PhotosState`): five colour toggles (red, yellow, green, blue, no label), any number active, OR'ed; one cull choice (Picked, Rejected, Unflagged). Colour group AND cull group AND the rating/highlighted filter. Data from the ratio resource (API-129-04). | Shown only on Pro (FR-129-15), to users who may see the values (FR-129-08), when at least one photo of the album carries a label or status. | — | None. | Owner directive 2026-12-06; Q-129-08 B. |
| FR-129-12 | Photo view and selection actions set highlight, cull status and colour label. | Dock buttons and context-menu entries on one photo or a selection. Keys (Lightroom): `p` picked, `x` rejected, `u` clears the cull status, `6` red, `7` yellow, `8` green, `9` blue. In the photo view they act on the open photo. In the album grid, `p`, `x` and `6`–`9` act on the selected photos; `u` is not a culling key there (it opens the upload dialog), so clearing a selection's cull status goes through the context menu. A colour key clears the label when every target photo already has that colour, otherwise it sets that colour on all of them. `s` stays highlight. Digit keys are matched on the physical key (`Digit6` … `Digit9`, `Numpad6` … `Numpad9`), so AZERTY layouts work without Shift; letters are matched on the character. Listed in the v8 keybindings help (photo and album sections). | Highlight controls need `can_highlight`, culling controls `can_cull` (FR-129-07). Keys do nothing without the right, outside a regular album, or in the grid with no photo selected. | Toast on error, state unchanged. | None. | G2, Q-129-09. The face overlay moved from `p` to `shift f` in #5075. |
| FR-129-13 | Thumbnails show the colour label and cull status to users who may see them (FR-129-08). | Coloured dot top-left; ✓ badge for picked; rejected photos dimmed with a ✕ badge. | — | — | None. | G2; Q-129-06. |
| FR-129-14 | MCP `set_photo_highlighted` takes a required `album_id`. | Highlights in that album only. | As FR-129-01. | Tool error. | None. | N3. |
| FR-129-15 | Culling is Pro gated. | On a Pro instance (`verify()->is_pro()`), FR-129-02, 03, 08 (culling values), 11, 12 (culling keys and actions), 13, 17 and 18 apply, rejects are skipped by the automatic cover (FR-129-05), and `grants_cull` can be granted. | `Photo::cull` and `Photo::colourLabel` carry `support:pro`; resources send `cull_statuses`/`colour_labels`/`can_cull` only when `is_pro()`; v8 shows culling controls, badges, keybindings-help rows, keys, the `grants_cull` checkbox and the hide-rejected setting only when `lycheeStore.is_pro_enabled`. The instance config of FR-129-18 has level 2 (Pro). | Non-Pro: the endpoints answer 402 (`SupporterOnlyOperationException`), the fields are absent, `can_cull` is false, no culling UI, culling keys do nothing, `label:`/`cull:` are unknown modifiers, rejected photos are never hidden and may become automatic covers. Highlight (FR-129-01, 05, 06, 07 for `grants_highlight`, 09, 14) is unaffected. | None. | Owner directive 2026-12-06; Q-129-14 B. |
| FR-129-16 | Stored culling values survive a change of edition, without effect. | Losing Pro keeps every `cull_status`, `colour_label`, `grants_cull` and hide-rejected value in the database, hidden, read-only and without effect (FR-129-15). Regaining Pro restores them unchanged. Move and copy (FR-129-10) carry them on every edition. Stored album counts and covers follow the edition at their next recompute (no recompute is triggered by the edition change). | — | — | None. | G7; Q-129-14 B. |
| FR-129-17 | Search tokens `label:` and `cull:`. | `label:red` (`yellow`, `green`, `blue`) and `cull:picked` (`rejected`) match photos that have a `photo_album` row with that value in an album where the viewer may see culling values (FR-129-08). They combine with the other tokens (Feature 027). `color:`/`colour:` keep meaning palette similarity. Hidden rejects are not hidden from search (N7). | Value outside the enum → 400. | Non-Pro: not registered, so they fall back to plain text like any unknown modifier (S-027-18). | None. | Q-129-08 B. |
| FR-129-18 | Hide-rejected setting. | Enum `App\Enum\RejectedPhotosVisibility`: `shown`, `hidden_from_visitors`, `hidden_from_everyone`. Instance config `rejected_photos_visibility` (default `shown`, level 2) is the default; album column `albums.rejected_photos_visibility` (nullable, `NULL` = use the instance config) overrides it, edited in the v8 album edit drawer with a "Default" entry (Feature 105) by users `CAN_EDIT` allows. `AlbumConfig` exposes the effective value (the Show rejected toggle needs it) and `EditableBaseAlbumResource` the album's own value. Hidden means: absent from the album's own listing tiers (`/Albums/{id}/Photos`, `buckets`, `details`, `urls`, `placeholders`, `statistics`), its previous/next navigation and its stored photo count (`num_photos`). Not hidden: the photo in its other albums, smart albums, search, timeline and the global map (N7). One shared query scope, "photos of album X as this viewer sees them", applies the hiding wherever Lychee serves the photos of one album: the listing tiers, album download (`ZipController`, `ZipChunkCount`), the album map header (`ResolvesMapPhotoSource` with an album), the Frame/slideshow with an album (`FrameController::random`), the album embed (`EmbedController::getAlbum`) and RSS items that link into the album (`RSS\Generate`, which then links the photo through another album it is visible in, or leaves it out) (Q-129-15 A). A direct link to a hidden reject inside its album (`/gallery/{album}/{photo}`) does not open it, like any photo id that is not in the album; the photo stays reachable through its other albums and search (Q-129-16 A). `hidden_from_visitors`: hidden server-side from users who cannot see culling values (FR-129-08); those who can see the rejects dimmed. `hidden_from_everyone`: hidden server-side from the same visitors; for users who can see culling values the rows are sent but the browser hides them unless the "Show rejected" toggle in the filter bar is on (off on every album load) or the Rejected cull filter is chosen. `num_photos` counts what visitors see in both hidden modes. A change of a cull status in an album that hides rejects, of the album value, or of the instance value (albums with `NULL`) reruns the stats job of the affected albums. | Album value in the enum or null. | — | None. | Q-129-06 (owner addition); Q-129-12 A; Q-129-13 (setting); Q-129-14 B; Q-129-15 A; Q-129-16 A; ADR-129-03. |
| FR-129-19 | v7 keeps a working highlight toggle. | v7 Dock, thumbnail and list highlight toggles send the album id and are offered only inside a regular album, to users with `can_highlight` (album rights). No culling UI and no new grant columns in v7 (N6). | — | As FR-129-01. | None. | Q-129-10 A. |
| FR-129-20 | `photos_star_visibility` is removed. | One migration converts its value into grants on existing permissions: `anonymous` → `grants_highlight = true` on every permission, public included; `authenticated` → on every user and group permission, not on public ones, so logged-in users lose highlighting in albums they reach only through public access until the owner ticks the guest grant there (Q-129-19 A); `editor` → none. Then the config row, `App\Enum\PhotoHighlightVisibilityType`, `InitConfig::$photos_star_visibility`, its `ConfigIntegrity` entry, the global `AlbumPolicy::canHighlight` and `RootAlbumRightsResource::$can_highlight` go. Every reader of `root_album.can_highlight` (v7 and v8) reads the album's `can_highlight` instead. | — | Rollback restores the config at `editor` and drops the grant columns. | None. | Q-129-11 A; Q-129-19 A; ADR-129-02. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-129-01 | Album photo listings gain no join: the three values and the hiding condition use the `photo_album` row already joined. | v3 listing speed (Feature 103). | Query inspection test on `QueryPhotoRatios`. | — | Q-129-01 A. |
| NFR-129-02 | Every write path that adds, removes or replaces a `photo_album` row keeps the three values (FR-129-10) and `photos.is_highlighted` (FR-129-09) consistent. | Data integrity. | One feature test per write path: highlight toggle, upload into a regular album (`SetParent`), move, copy, move to root, merge, photo trash, album delete. | `SetParent`, `MoveOrDuplicate`, `Merge`, `Trash`, `Delete`. | ADR-129-01. |
| NFR-129-03 | Migrations run in chunks on large libraries and are reversible. | ~70k-photo libraries (Feature 108). | Up and down on the SQLite test DB; manual run on a large MySQL copy. | `OptimizeTables`. | — |
| NFR-129-04 | Cache invalidation: a highlight, cull or colour change evicts that album's photo-listing tag; a highlight change also evicts what reads `photos.is_highlighted` (Highlighted smart album, search). A grant change evicts the album's rights (`AccessPermissionChanged`). A hide-rejected change evicts the album's photo listing. | Cache precision (Feature 064). | Listener tests. | `ManagedCachePhotoListingInvalidator`, `ManagedCacheSearchListingInvalidator`. | — |
| NFR-129-05 | Rights are resolved once per album per request, never per photo. | Listing speed. | Query count test on a 100-photo album. | `AlbumPolicy`. | — |
| NFR-129-06 | The SQL condition "viewer may see culling values in this album" (search tokens, FR-129-17) matches `AlbumPolicy` (FR-129-08). | Correctness. | Parity test, as `EditableConditionParityTest` does for edit. | `AlbumQueryPolicy`. | — |

## UI / Interaction Mock-ups

### Album view – filter bar (v8, `PhotoThumbPanelControl.vue`)

```
+------------------------------------------------------------------------------------------+
| [tag] | [⚑ 12] | ☆ ☆ ☆ ☆ ☆ | ● ● ● ● ○ | [✓ Picked] [✕ Rejected] [– Unflagged] | [👁] | ▦ ▤ ▥ ▣ ☰ |
|        highlight   rating      R Y G B none   cull status                 show     layouts |
|                                                                           rejected        |
+------------------------------------------------------------------------------------------+
  ● = colour toggle, filled ring when active; several colours active → OR
  colour group AND cull group AND rating/highlight filter
  Colour and cull groups: Pro only (FR-129-15), users who may see culling values (FR-129-08),
  and only when at least one photo of the album carries a label / status.
  [👁] Show rejected: only when the album's effective setting is hidden_from_everyone (FR-129-18).
```

### Thumbnail states

```
 +-----------+   +-----------+   +-----------+
 |●          |   |●        ✓ |   |░░░░░░░░░✕ |
 |           |   |           |   |░ dimmed ░ |
 |        ⚑  |   |           |   |░░░░░░░░░░ |
 +-----------+   +-----------+   +-----------+
  red, highlighted  green, picked   rejected (dimmed)
```

### Photo view – dock (v8)

```
+------------------------------------------------------------------+
|  ⚑  |  ✓  ✕  |  ● ● ● ●  |  ⟲  ⟳  |  ✎  |  🗑                    |
| hl   pick rej   R Y G B     rotate   edit  delete                 |
+------------------------------------------------------------------+
  Active state: filled icon (✓ picked) / ring around the active colour.
  Clicking the active value again clears it.
  ⚑ needs can_highlight; pick/reject and colours need can_cull (Pro only).
  Opened outside a regular album (smart/tag/person album, search, timeline):
  ⚑ shows the derived highlight read-only; no culling controls.
```

### Sharing dialog – grants row (v8)

```
+------------------------------------------------------------------------------------------+
| User / group     | Full photo | Download | Upload | Edit | Delete | Highlight | Cull | ✕ |
|------------------+------------+----------+--------+------+--------+-----------+------+---|
| alice            |    [x]     |   [x]    |  [ ]   | [ ]  |  [ ]   |    [x]    | [x]  | 🗑 |
| client-group     |    [x]     |   [ ]    |  [ ]   | [ ]  |  [ ]   |    [ ]    | [x]  | 🗑 |
+------------------------------------------------------------------------------------------+
  "Cull" column only on Pro instances (FR-129-15).
  Edit implies Highlight and Cull (FR-129-07): when Edit is ticked both show ticked and disabled.
```

### Protection policy – guest grants (v8)

```
+--------------------------------------------------+
| Public                                [on ]      |
| Guests may:                                      |
|   [x] see full photos   [ ] download             |
|   [ ] upload            [ ] highlight            |
|   [x] cull (Pro)                                 |
+--------------------------------------------------+
  "cull" only on Pro instances. Owner only, as the rest of the protection policy.
```

### Album edit drawer – hide rejected (v8, Pro)

```
+-----------------------------------------------------------+
| Rejected photos   [ Default (shown)              ▾ ]       |
|                   | Default (shown)                |       |
|                   | Shown                          |       |
|                   | Hidden from visitors           |       |
|                   | Hidden from everyone           |       |
+-----------------------------------------------------------+
  "Default" shows the instance value in brackets (Feature 105). Pro only.
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-129-01 | Photo in albums X and Y; highlight in X → highlighted in X, not in Y; `photos.is_highlighted` true. |
| S-129-02 | Set cull status `picked` in X → `picked` in X only; set `NULL` → cleared. |
| S-129-03 | Set colour `red` then `blue` in X → `blue` only. |
| S-129-04 | `album_id` of a smart/tag/person album → 422. |
| S-129-05 | Photo not in the given album → 422. |
| S-129-06 | Rights in album X: `grants_highlight` only → highlight OK, cull 403; `grants_cull` only → cull OK, highlight 403; `grants_edit` → both; owner and admin → both; public permission with `grants_highlight` → a guest may highlight; no grant → 403 for both. |
| S-129-07 | Album sorted by `is_highlighted` → its highlighted photos first; another album containing the same photos unaffected. |
| S-129-08 | Cover of album X picks a photo highlighted in X, ignores one highlighted only in Y. |
| S-129-09 | Migration: photo highlighted before, in X and Y → highlighted in both rows; highlighted unsorted photo → not highlighted. |
| S-129-10 | Filter red + green → photos labelled red or green; with "Picked" → red-or-green AND picked; with "no label" → also unlabelled photos. |
| S-129-11 | Viewer with only view access → no `colour_labels`/`cull_statuses` in the ratio response, no filter controls, no badges. Viewer with `grants_highlight` → sees them. |
| S-129-12 | Move from X to Z → Z's row carries the three values; merge X into Z → Z's rows carry X's values; merge X and W (photo in both) into Z → values of the origin listed first; copy into Z with `from_id = X` → Z's rows carry X's values, without `from_id` (copy from search) → clean; move to root → values gone, `photos.is_highlighted` recomputed. |
| S-129-13 | Photo highlighted only in X → listed in the Highlighted smart album; un-highlight in X → removed from it, `photos.is_highlighted` false. |
| S-129-14 | Photo view in album X: `p` → picked, `x` → rejected, `u` → cleared; `8` → green, `8` again → cleared; no `can_cull` → nothing happens. |
| S-129-15 | Album grid in X, three photos selected (one already green): `8` → all three green; `8` again → all cleared; `x` → all rejected; `u` → upload dialog, statuses unchanged; nothing selected → `p` does nothing. |
| S-129-16 | Non-Pro instance: `Photo::cull`/`Photo::colourLabel` → 402; no `cull_statuses`/`colour_labels`, `can_cull` false; no culling controls; `p`, `x`, `u`, `6`–`9` do nothing; `label:red` searched as plain text; `Photo::highlight` and `s` still work. |
| S-129-17 | Pro instance with labelled photos loses Pro → values hidden, still in the database; Pro restored → values shown unchanged. |
| S-129-18 | Unsorted photo: highlight has no album to target (422); Highlighted smart album offers no upload. |
| S-129-19 | Search `label:red` by an editor of X → photos red in X; by a visitor of X → none; `label:purple` → 400. |
| S-129-20 | Automatic cover of X skips a photo rejected in X; rejecting the current automatic cover picks a new one; an explicit cover stays even when rejected. |
| S-129-21 | Album X `hidden_from_visitors`, photo P rejected in X and present in Y: a visitor of X does not get P in X's tiers, previous/next skips it, X's `num_photos` excludes it; the visitor still sees P in Y, in Recent and in search; an editor of X gets P (dimmed). Album value `NULL` → follows the instance config. |
| S-129-22 | Sharing on a non-Pro instance: no Cull column; `grants_cull = true` in the request → 422; `false` accepted. |
| S-129-23 | Migration of `photos_star_visibility`: `anonymous` → every permission, public included, gets `grants_highlight`; `authenticated` → user and group permissions only; `editor` → none; config row removed. |
| S-129-24 | Album X `hidden_from_everyone`: visitor as S-129-21; editor gets P in the ratio response but the grid hides it until "Show rejected" is on or the Rejected filter is chosen; the toggle is off again after leaving and reopening X. |
| S-129-25 | Non-Pro instance with stored rejects in an album set to `hidden_from_visitors`: visitors see the rejects; the next cover recompute may choose one; the album drawer shows no Rejected photos setting. |
| S-129-26 | Album X `hidden_from_visitors`, P rejected in X: a visitor's download of X, X's map header, a slideshow of X and the embed of X leave P out; an RSS item for P links through another album where P is visible, or P is left out of the feed; an editor of X gets P everywhere. |
| S-129-27 | Visitor opens `/gallery/X/P` for a hidden reject P → not opened in X (same as an id not in X); `/gallery/Y/P` opens it when P is visible in Y. |

## Test Strategy
- **Models / Actions:** unit tests for `CullStatus`, `ColourLabel`, `RejectedPhotosVisibility` and `PhotoBucketComputer` with the row's highlight; feature tests for the highlight, cull and colour actions, the derived `photos.is_highlighted` on every write path (NFR-129-02), `MoveOrDuplicate` and `Merge` (S-129-12), the cover and count jobs (S-129-08, S-129-20, S-129-21).
- **Policies:** `AlbumPolicy` highlight and cull rights over the grant order (S-129-06), on Pro and non-Pro; SQL parity for the culling-visibility condition (NFR-129-06).
- **REST API (v2/v3):** `Photo::highlight` with `album_id` (S-129-01, 04, 05, 06), `Photo::cull`, `Photo::colourLabel`, sharing and protection policy with the new grants (S-129-22), ratio resource fields and gating (S-129-11), hiding in every listing tier and other album view (S-129-21, S-129-24, S-129-26), search tokens (S-129-19).
- **Migrations:** no migration tests (project rule); run up/down on the SQLite test DB, including the `photos_star_visibility` conversion (S-129-23) checked by hand.
- **Frontend (v8):** `PhotosState` filter getters and the show-rejected rule (S-129-10, S-129-24), `PhotoThumbPanelControl`, dock, `adaptPhotoTile`, keys in the photo view and on a grid selection (S-129-14, S-129-15), sharing and protection-policy grants, album edit drawer entry.
- **Frontend (v7):** highlight toggle sends the album id and reads album rights (FR-129-19, FR-129-20).
- **MCP:** `SetPhotoHighlightedTool` with `album_id`.
- **Edition:** every culling endpoint, resource, hiding and search test runs on a Pro and a non-Pro instance (S-129-16, S-129-17, S-129-25); highlight tests run without Pro.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-129-01 | `photo_album.is_highlighted` bool default false, `cull_status` string(8) nullable, `colour_label` string(8) nullable. | migration, `App\Constants\PhotoAlbum` |
| DO-129-02 | `App\Enum\CullStatus`: `picked`, `rejected`. | enum, TS types |
| DO-129-03 | `App\Enum\ColourLabel`: `red`, `yellow`, `green`, `blue`. | enum, TS types |
| DO-129-04 | `access_permissions.grants_highlight`, `grants_cull` bool default false. | migration, `AccessPermission`, `APC`, `EffectiveAccessPermission`, sharing and protection-policy requests/resources |
| DO-129-05 | `photos.is_highlighted` derived (FR-129-09), indexes unchanged. | `photos` |
| DO-129-06 | `App\Enum\RejectedPhotosVisibility`: `shown`, `hidden_from_visitors`, `hidden_from_everyone`; config `rejected_photos_visibility` (default `shown`, level 2); `albums.rejected_photos_visibility` nullable; `AlbumConfig.rejected_photos_visibility` (effective), `EditableBaseAlbumResource.rejected_photos_visibility` (album value). | configs migration, `Album`, `AlbumConfig`, `EditableBaseAlbumResource` |
| DO-129-07 | `AlbumRightsResource.can_highlight`, `can_cull` (v2 and v3); `RootAlbumRightsResource.can_highlight` removed. | resources, TS types |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-129-01 | REST POST /api/v2/Photo::highlight | `photo_ids[]`, `album_id` (new, required), `is_highlighted`. | `SetPhotosHighlightedRequest` |
| API-129-02 | REST POST /api/v2/Photo::cull | `photo_ids[]`, `album_id`, `cull_status` (`picked`, `rejected`, null). | new request + action; `support:pro` |
| API-129-03 | REST POST /api/v2/Photo::colourLabel | `photo_ids[]`, `album_id`, `colour_label` (`red`, `yellow`, `green`, `blue`, null). | new request + action; `support:pro` |
| API-129-04 | REST GET /api/v3/Albums/{id}/Photos (and `buckets`, `details`, `urls`, `placeholders`, `statistics`) | `PhotoRatioResource` gains `cull_statuses[]`, `colour_labels[]` (`Optional`, FR-129-08 and FR-129-15); `is_highlighteds[]` reads the album's row; hidden rejects excluded (FR-129-18). | `QueryPhotoRatios` and siblings |
| API-129-05 | MCP `set_photo_highlighted` | gains required `album_id`. | FR-129-14 |
| API-129-06 | REST POST/PATCH /api/v2/Sharing, PUT /api/v2/Sharing (propagate) | accept `grants_highlight`, `grants_cull`. | `AddSharingRequest`, `EditSharingRequest`, `Share`, `Propagate` |
| API-129-07 | REST POST /api/v2/Album::updateProtectionPolicy | accepts `grants_highlight`, `grants_cull` for the public permission. | `SetAlbumProtectionPolicyRequest` |
| API-129-08 | REST GET /api/v3/Search/Photos | `label:` and `cull:` modifiers. | new token strategies (Feature 027) |
| API-129-09 | REST PATCH /api/v2/Album | accepts `rejected_photos_visibility` (enum or null); read back through `AlbumConfig` (effective) and `EditableBaseAlbumResource` (album value). | album update request |
| API-129-11 | REST POST /api/v2/Photo::copy, MCP `copy_photos` | accept an optional `from_id` (FR-129-10). | `CopyPhotosRequest`, `CopyPhotosTool` |
| API-129-10 | `PhotoResource` (returned by `PATCH /api/v2/Photo`, `Photo::rotate`, MCP `get_photo` and others) | With a regular album id: `is_highlighted` from that album's row, plus `cull_status`, `colour_label` (`Optional`, FR-129-08, FR-129-15). Without: the derived `photos.is_highlighted`, no culling fields. | `PhotoResource` |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-129-01 | Colour filter active | One or more colour toggles on → only matching photos shown. |
| UI-129-02 | Cull filter active | Picked / Rejected / Unflagged selected → only matching photos shown. |
| UI-129-03 | Rejected thumbnail | Dimmed, ✕ badge. |
| UI-129-04 | Labelled thumbnail | Coloured dot top-left. |
| UI-129-05 | Read-only highlight | Photo opened outside a regular album → ⚑ shown, not clickable. |
| UI-129-06 | Edit implies grants | Edit ticked in the sharing dialog → Highlight and Cull ticked and disabled. |
| UI-129-07 | Show rejected | Album `hidden_from_everyone`, curator → eye toggle in the filter bar, off on load; on → rejects shown dimmed. |

## Telemetry & Observability
No new telemetry events. `PhotoHighlightToggled` gains the album id; cull and colour changes dispatch an event carrying `album_id` and photo ids for cache invalidation (NFR-129-04).

## Documentation Deliverables
- Knowledge map: `photo_album` columns, derived `photos.is_highlighted`, the two grants (next to the Feature 072 move-grant entry), cover and count readers, hide-rejected setting, search tokens.
- ADR-129-01: highlight and culling state belong to the photo-in-album; `photos.is_highlighted` is derived (Q-129-01, Q-129-02).
- ADR-129-02: highlight and cull as album permissions; `photos_star_visibility` removed and converted (Q-129-03, Q-129-11, Q-129-18, Q-129-19).
- ADR-129-03: hiding rejected photos through one album-photos scope (Q-129-12 … 16).
- Roadmap row 129.

## Fixtures & Sample Data
None expected; tests use the shared Feature_v2 fixtures (Feature 120).

## Spec DSL

```
domain_objects:
  - id: DO-129-01
    table: photo_album
    fields:
      - { name: is_highlighted, type: boolean, default: false }
      - { name: cull_status, type: string(8), nullable: true, enum: CullStatus }
      - { name: colour_label, type: string(8), nullable: true, enum: ColourLabel }
  - id: DO-129-02
    name: CullStatus
    values: [picked, rejected]
  - id: DO-129-03
    name: ColourLabel
    values: [red, yellow, green, blue]
  - id: DO-129-04
    table: access_permissions
    fields:
      - { name: grants_highlight, type: boolean, default: false }
      - { name: grants_cull, type: boolean, default: false, edition: pro }
  - id: DO-129-05
    table: photos
    fields:
      - { name: is_highlighted, type: boolean, derived: "any photo_album.is_highlighted" }
  - id: DO-129-06
    name: RejectedPhotosVisibility
    values: [shown, hidden_from_visitors, hidden_from_everyone]
    config: { key: rejected_photos_visibility, default: shown, level: 2 }
    table: albums
    fields:
      - { name: rejected_photos_visibility, type: string, nullable: true, enum: RejectedPhotosVisibility }
  - id: DO-129-07
    resource: AlbumRightsResource
    fields: [can_highlight, can_cull]
    removed: [RootAlbumRightsResource.can_highlight]
routes:
  - { id: API-129-01, method: POST, path: /api/v2/Photo::highlight }
  - { id: API-129-02, method: POST, path: /api/v2/Photo::cull, middleware: support:pro }
  - { id: API-129-03, method: POST, path: /api/v2/Photo::colourLabel, middleware: support:pro }
  - { id: API-129-04, method: GET, path: /api/v3/Albums/{id}/Photos }
  - { id: API-129-05, transport: mcp, tool: set_photo_highlighted }
  - { id: API-129-06, method: [POST, PATCH, PUT], path: /api/v2/Sharing }
  - { id: API-129-07, method: POST, path: /api/v2/Album::updateProtectionPolicy }
  - { id: API-129-08, method: GET, path: /api/v3/Search/Photos }
  - { id: API-129-09, method: PATCH, path: /api/v2/Album }
  - { id: API-129-10, resource: PhotoResource }
  - { id: API-129-11, method: POST, path: /api/v2/Photo::copy, field: from_id }
ui_states:
  - { id: UI-129-01, description: Colour filter active }
  - { id: UI-129-02, description: Cull filter active }
  - { id: UI-129-03, description: Rejected thumbnail }
  - { id: UI-129-04, description: Labelled thumbnail }
  - { id: UI-129-05, description: Read-only highlight outside a regular album }
  - { id: UI-129-06, description: Edit implies highlight and cull in the sharing dialog }
  - { id: UI-129-07, description: Show rejected toggle }
```
