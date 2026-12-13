# Feature 129 – Album Photo Culling

| Field | Value |
|-------|-------|
| Status | Implemented (manual MySQL and browser checks pending) |
| Last updated | 2026-12-09 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #129 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
A photo can be linked into several albums (`photo_album` pivot, Feature 064/092), yet its highlight is a single `photos.is_highlighted` flag shared by every album. Highlight drives album-specific behaviour (cover choice, sort order, `photo_album.bucket_key`), so highlighting a photo for one album changes every other album it is in. This feature moves highlighting to the photo-in-album (`photo_album`, ADR-129-01) and adds two culling values on the same row: a cull status (picked, rejected) and a colour label (red, yellow, green, blue), with album-view filters, search tokens, keyboard shortcuts and a setting to hide rejected photos. Highlight and pick stay separate concepts: highlight is presentation (Highlighted smart album, cover, sorted first), pick is a culling decision (Q-129-05).

Who may highlight and who may cull become album permissions, `grants_highlight` and `grants_cull`, below edit in the order admin > owner > edit > highlight / cull. They replace the instance setting `photos_star_visibility` (ADR-129-02).

**Edition.** Setting cull statuses and colour labels is a **Pro edition** feature (owner directives 2026-12-06 and 2026-12-07, Q-129-28): the `Photo::cull` and `Photo::colourLabel` endpoints, `can_cull`, the `grants_cull` permission, and the dock buttons, context-menu entries and keys that set them. Reading them does not depend on the edition: the values reach the users the `culling_visibility` setting names, with their badges, filters and search tokens, and the hide-rejected setting hides rejects, on every edition. Both culling settings are Pro to change (level 2, Q-129-34). Storing highlight per album and `grants_highlight` apply to every edition. On top of the edition, the instance switch `culling_enabled` (category Pro, off by default) turns cull statuses and colour labels off altogether, reading and hiding included, the stored values kept (FR-129-21, Q-129-41 … 43); highlight does not depend on it.

Affected layers: migrations (`photo_album`, `photos`, `access_permissions`, `configs`), `PhotoBucketComputer`/`BucketScheme`, `SortingDecorator`, album cover and count jobs (`Thumb`, `RecomputeAlbumStatsJob`), every `photo_album` writer (`SetParent`, `MoveOrDuplicate`, `Merge`, `Trash`, `Delete`), `SetHighlighted` and new actions, `AlbumPolicy`/`PhotoPolicy`/`AlbumQueryPolicy`, sharing and protection-policy requests and resources, search token strategies (Feature 027), REST v2 write endpoints, v3 listing resources, `PhotoResource`, MCP `set_photo_highlighted`, v8 frontend, v7 highlight toggle.

## Goals
- G1: highlight is stored per photo-in-album; highlighting a photo in one album never changes another album.
- G2: each photo-in-album can carry a cull status (picked, rejected, none) and a colour label (red, yellow, green, blue, none), independent of highlight.
- G3: the album view filters photos by colour label and cull status; search finds them by `label:` and `cull:` tokens.
- G4: album cover choice and highlight sorting read the album's own highlight; rejected photos are never chosen as cover automatically.
- G5: highlight and cull rights are album permissions; `photos_star_visibility` is gone.
- G6: rejected photos can be hidden from visitors or from everyone, by one instance setting.
- G7: only Pro instances set cull statuses and colour labels; every edition reads the stored values, hides rejects as the setting says and keeps them off the automatic cover.
- G8: one Pro setting turns culling and colour labels on or off; off, nothing culling-related is set, sent, shown or hidden, and the stored values are kept.

## Non-Goals
- N1: more than four colours (purple, custom colours, colour names). The stored value is an enum so a fifth colour stays a small change. _Amended by Feature 132: `purple` added (FR-132-17, ADR-132-01); custom colours stay out of scope._
- N2: reading or writing XMP labels or flags (`xmp:Label`, Lightroom flags) on import or export. _Amended by Feature 132: labels and rejects are read at import and by its backfill (FR-132-03, FR-132-04, ADR-132-01); writing to files stays out of scope._
- N3: new MCP tools for cull status or colour labels; only `set_photo_highlighted` changes (it gains the album). MCP read tools (`Present`) do not expose cull status or colour labels.
- N4: per-user culling state; state is shared per photo-in-album (Q-129-01).
- N5: a dedicated "delete all rejected" action; the editor filters on Rejected, selects all, then moves or deletes.
- N6: culling UI in v7 (Q-129-10), and the two new grants in the v7 sharing dialogs; v7 only keeps a working highlight toggle (FR-129-19).
- N7: hiding rejected photos outside their album (smart albums, search, timeline, the global map); hiding is per album (Q-129-12).
- N8: the new grants and the hide-rejected setting in the admin bulk album edit (`PatchBulkAlbumRequest`).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-129-01 | Highlight is stored on `photo_album.is_highlighted` (boolean, default false). | Toggling highlight in album X updates only the `(photo, X)` row, then `photos.is_highlighted` (FR-129-09). | `album_id` required: a regular album (not smart, tag or person) that contains every given photo. | 422 when the album is not regular or a photo is not in it; 403 per FR-129-07. | None. | Owner directive 2026-12-06; Q-129-01 A; ADR-129-01. |
| FR-129-02 | Cull status on `photo_album.cull_status`: an integer, `-1` rejected, `0` unflagged (default), `1` picked (int-backed enum `App\Enum\CullStatus`: `REJECTED`, `UNFLAGGED`, `PICKED`); never `NULL` (Q-129-23 A). | Setting a status updates only that photo-in-album row; `0` clears it. "Not rejected" is `cull_status <> -1`. | As FR-129-01; value one of `-1`, `0`, `1` (required). | As FR-129-01; 402 when the instance is not Pro (FR-129-15). | None. | Owner directive 2026-12-06; Q-129-01 A. |
| FR-129-03 | Colour label on `photo_album.colour_label`: `red`, `yellow`, `green`, `blue`, `purple` (added by Feature 132, FR-132-17, ADR-132-01) or `NULL` (enum `App\Enum\ColourLabel`). | Setting a label replaces the previous one (one label per photo-in-album); `NULL` clears it. | As FR-129-02. | As FR-129-02. | None. | Owner directive 2026-12-06; Q-129-01 A. |
| FR-129-04 | Existing highlights migrate to the pivot. | Every `photo_album` row of a photo with `photos.is_highlighted = true` gets `is_highlighted = true` (chunked); then `photos.is_highlighted` becomes derived (FR-129-09) by clearing it where no row is highlighted (`WHERE is_highlighted AND NOT EXISTS …`), which only touches highlighted unsorted photos. | — | Rollback drops the new columns; `photos.is_highlighted` keeps its derived values. | None. | Q-129-02 A. |
| FR-129-05 | The album's own highlight and cull status drive its order and cover. | Sorting by `is_highlighted` reads `photo_album.is_highlighted` in a regular album's own listings (v3 tiers and v2 `Album::photos`) and in its cover queries, and `photos.is_highlighted` everywhere else (smart, tag and person albums, search, timeline). The caller states which case applies: `PhotoQueryPolicy` left-joins `photo_album` into every photo query, so the presence of the join says nothing. The automatic cover (`Thumb`, `RecomputeAlbumStatsJob`) of album X reads each `photo_album` row of X and its descendants on its own (Q-129-27): a photo is a candidate through any of its rows that is not `rejected`, and ranks as highlighted through any highlighted row, so a photo rejected or unhighlighted in X but not in a descendant can still be X's cover through the descendant's row; it skips rows that are `rejected` on every edition (Q-129-26): without Pro no photo can be rejected, so only rejects stored before Pro lapsed are concerned. An explicit cover or header photo chosen by the owner is kept even when rejected. A highlight toggle in X refreshes X's covers and its ancestors' through the existing `PhotoHighlightToggled` listeners, now carrying the album; setting or clearing `rejected` reruns X's stats job (which propagates to ancestors). | — | — | None. | G4; Q-129-06 C; Q-129-14 B. |
| FR-129-06 | `photo_album.bucket_key` for the `is_highlighted` sort column uses the row's own highlight. | Toggling highlight recomputes the key of that row only, not every row of the photo. Rows written by move, copy, merge or upload compute their key from the highlight they carry (`MoveOrDuplicate`, `SetParent` and `Merge::moveLinks`, which today writes no key, all go through the row's value instead of `keyForPhoto()` on the photo). | — | — | None. | G1, FR-092-03. |
| FR-129-07 | Highlight and cull are album permissions. | `access_permissions` gains `grants_highlight` and `grants_cull` (boolean, default false), on user, group and public (guest) permissions alike. User and group grants are set through the sharing endpoints (add, edit, propagate), public grants through the protection policy; giving either needs the sharer to hold edit rights (`holdsEditGrants`, `may_edit`), as for `grants_edit`. May highlight in album X: the user may access X (`CAN_ACCESS`, so a locked album must be unlocked) and either `AlbumPolicy::CAN_EDIT` allows (admin, owner with `may_edit`, `grants_edit`; an owner without `may_edit` needs a grant like anyone else, Q-129-18 A) or the user's, a group's or the public permission on X has `grants_highlight`. May cull (cull status and colour label) in X: the same with `grants_cull`, the instance is Pro and `culling_enabled` is on (FR-129-21). Highlight and cull rights are independent. Grants from several groups merge like the other grants (ADR-0004). Stored grant values do not depend on Edit: the dialogs only display Edit as implying both. The album's own rights (`App\Http\Resources\Rights\AlbumRightsResource`, in `HeadAlbumResource` and `ThumbAlbumResource`) gain `can_highlight` and `can_cull`; the v3 per-child grants resource (`V3\AlbumRightsResource`) is unchanged. The v8 sharing dialog, bulk sharing, the create-and-share dialog and the protection-policy dialog show both grants; `grants_cull` only on Pro with `culling_enabled` on (FR-129-21). Admin bulk album edit (`PatchBulkAlbumRequest`) is unchanged (N8). | `grants_highlight` and `grants_cull` are required in every request (add, edit, protection policy): a missing one → 422 (Q-129-24). The v8 forms send the values shown; without Pro the Cull checkbox is hidden and `grants_cull` is sent false (Q-129-25). The v7 forms, which show neither grant, send both false, so a v7 save clears them. Admin bulk album edit keeps the stored public grants (N8). `grants_cull: true` on a non-Pro instance → 422 (`BooleanRequireSupportRule` with `Status::PRO_EDITION`), a stored true included: once Pro lapses, the next save of a share or of the visibility dialog clears it (Q-129-25). The same while `culling_enabled` is off (FR-129-21): `true` → 422 (`BooleanRequireConfigRule`), the v8 forms hide the Cull checkbox and send false. | 403 when the right is missing. | None. | Q-129-03 D; Q-129-11 A; Q-129-18 A; Q-129-24; Q-129-25 A; ADR-129-02. |
| FR-129-08 | Read visibility. | Cull status and colour label reach the users one instance setting names, config `culling_visibility` (enum `App\Enum\VisibilityLevel`, shared with `highlight_visibility`, category `Mod Pro`, requires `culling_enabled`, default `editor`, level 2, Q-129-32 B, Q-129-34 A, Q-129-43 A): `anonymous`, anyone who may access the album (unlocked when locked); `authenticated`, logged-in users who may access it; `editor`, users who may edit it (`AlbumPolicy::CAN_EDIT`: the owner with `may_edit`, `grants_edit` on their own, a group's or the public permission). Admins always receive them. While `culling_enabled` is off nobody does, admins included (FR-129-21). `grants_highlight` and `grants_cull` do not count: a culler who does not receive the values sets them without seeing them. `AlbumPolicy::CAN_SEE_CULLING` is the rule; each SQL caller matches on the level itself, `editor` being the existing `AlbumQueryPolicy::appendEditableCondition()` (SQL twin of `canEdit`: no condition for admins, `1 = 0` for guests) (NFR-129-06, Q-129-39). The setting applies on every edition. `is_highlighted` is sent as today. Who sees highlights is display only, decided by the instance setting `highlight_visibility` (same levels and enum, default `editor`, level 2, applied on every edition; Q-129-36 A, Q-129-37 A): the album right `can_see_highlight` (`AlbumPolicy::CAN_SEE_HIGHLIGHT`: `anonymous`, anyone who may access the album; `authenticated`, logged-in users; `editor`, `CAN_EDIT` on the album, `may_edit` for smart albums; admins always) shows the ⚑ thumbnail flag and the highlighted filter. The Dock, header and menu toggles show on `can_highlight`, so highlighters always see the state they set. `is_highlighted` still reaches anyone who sees the photo. | — | `PhotoResource.cull_status` and `colour_label` are `null` for everyone else: `null` means no value or no right alike, and the frontend reads the right from the album's rights, not from the field (owner directive 2026-12-06). | None. | Q-129-11 A; Q-129-18 A; Q-129-32 B (supersedes Q-129-04 A and Q-129-20 A); Q-129-34 A. |
| FR-129-09 | Views without an album. | `photos.is_highlighted` becomes derived: true when at least one `photo_album` row of the photo is highlighted. Only the code that writes `photo_album` updates it, through `PhotoHighlightSync`, which returns the photos whose value changed (FR-129-10, NFR-129-02, NFR-129-04); nothing sets it directly. Unsorted photos, smart, tag and person albums, search, timeline, map, Insights, MCP and the Highlighted smart album keep reading it and only display it: no highlight action outside a regular album, unsorted photos cannot be highlighted, and the Highlighted smart album is no longer an upload target (`InitParentAlbum` loses its highlight branch, the upload button is hidden there). Cull status and colour labels are never shown outside a regular album; search tokens (FR-129-17) only filter. | — | Highlight request without a regular album → 422 (FR-129-01); an upload whose target is the Highlighted smart album → 422. | None. | Q-129-02 A; ADR-129-01. |
| FR-129-10 | Linking keeps the values. | A move (`MoveOrDuplicate` with a source album) and `Merge` write the source row's `is_highlighted`, `cull_status` and `colour_label` on the destination row; source rows are read before any row is deleted. When the destination already had a row for the photo, that row keeps its values: carried values only fill rows the destination did not have (Q-129-35); when a merged photo is in several origin albums, the origin listed first in the request wins (the request order is kept: `findOrFail($ids)` returns database order). Copy (`Photo::copy`) gains an optional `from_id`, the album the user copies from, as move already has: each photo takes the values of its row in that album when it has one (Q-129-17 A). v7, v8 and MCP `copy_photos` send it when the copy starts from an album view. A destination row that already exists is kept with its values when there is nothing to carry (copy without `from_id` or without a source row, upload or import of a photo already in the album through `SetParent`): only new rows start clean; `SetParent` and copy insert missing rows instead of deleting and re-inserting. A copy whose `from_id` names an album the caller may not access → 403. Copy, move and merge carry all three values whoever runs them, whether or not the caller receives the source's culling values (Q-129-35, superseding Q-129-21 B for the values). Moving to the root (no destination album) drops them with the row. Every writer calls `PhotoHighlightSync` on the photos it touched. | `from_id` the caller may not access → 403. | — | None. | Q-129-07 B; Q-129-17 A; Q-129-21 B (403 part); Q-129-35. |
| FR-129-11 | Album view filters by colour label and cull status. | In the browser, next to the rating filter (`PhotoThumbPanelControl.vue`, `PhotosState`): five colour toggles (red, yellow, green, blue, no label), any number active, OR'ed; one cull choice (Picked, Rejected, Unflagged). Colour group AND cull group AND the rating/highlighted filter. Data from the ratio resource (API-129-04). | Shown on every edition (FR-129-15) to users who may see the values (FR-129-08), when at least one photo of the album carries a label or status. | — | None. | Owner directive 2026-12-06; Q-129-08 B; Q-129-28 A. |
| FR-129-12 | Photo view and selection actions set highlight, cull status and colour label. | Dock buttons (highlight, pick, reject), the colour buttons of the photo view's bottom zone (right of the star rating, alone and centred when the stars do not show, none on videos; Q-129-40, UI-129-10) and context-menu entries on one photo or a selection. Context menu: two submenus (owner 2026-12-09), Pick / Reject ▸ Pick, Reject, Clear pick/reject, and Colour label ▸ Red, Yellow, Green, Blue, each with a filled dot of its colour, then Clear colour label; shown only when they apply (`can_cull`, Pro). Keys (Lightroom): `p` sets picked, `x` sets rejected (pressing them again keeps the status), `u` clears the cull status, `6` red, `7` yellow, `8` green, `9` blue. In the photo view they act on the open photo. In the album grid, `p`, `x` and `6`–`9` act on the selected photos; `u` is not a culling key there (it opens the upload dialog), so clearing a selection's cull status goes through the context menu. A colour key clears the label when every target photo already has that colour, otherwise it sets that colour on all of them; a button click on the active value clears it. `s` stays highlight. Digit keys are matched on the physical key (`Digit6` … `Digit9`, `Numpad6` … `Numpad9`), so AZERTY layouts work without Shift; letters are matched on the character. Listed in the v8 keybindings help (photo and album sections). **Caps Lock advance** (Q-129-45 B, owner 2026-12-09): with Caps Lock on (`KeyboardEvent.getModifierState("CapsLock")`), `p`, `x`, `u`, the colour keys `6`–`9` and the rating keys `0`–`5` in the photo view open the next photo once the server accepts the change, as the right arrow does (a reject the grid hides leads to the next shown photo, FR-129-18); not on error, not at the last photo, not when another photo is open by then; Dock clicks and the grid never advance. The rating keys (`0` clears the rating, as `u` clears the cull status) advance on every edition and whatever `culling_enabled`. The keybindings help lists it in the photo section (⇪). **Cull badge** (Q-129-44 B, UI-129-12): while the open photo is picked or rejected, a ✓ on a green circle or ✕ on a red circle, at 50 % opacity, sits in the top-left corner of the photo area (top-right in RTL; owner 2026-12-09: a circle, not a hanging tab), for whoever receives the culling values (`cull_status` is `null` otherwise); none when unflagged and none in a slideshow. Users with `can_highlight` or `can_cull` but neither edit nor download reach these controls: photo selection (`canInteractPhoto`) also accepts `can_highlight` and `can_cull`, and the Dock is shown when either is true, with only the permitted buttons. | Highlight controls need `can_highlight`, culling controls `can_cull` (FR-129-07). Keys do nothing without the right, outside a regular album, or in the grid with no photo selected. | Toast on error, state unchanged. | None. | G2, Q-129-09. The face overlay moved from `p` to `shift f` in #5075. |
| FR-129-13 | Thumbnails show the colour label and cull status to users who may see them (FR-129-08), on every edition (FR-129-15). | A shadow in the label's colour surrounds the thumbnail on every side, no offset (`0 0 12px 4px`, colour at 70 %, instead of the black `shadow-md`; owner 2026-12-09, replacing the top-left dot), screen readers get the label name; ✓ badge for picked; rejected photos dimmed with a ✕ badge. | — | — | None. | G2; Q-129-06; Q-129-28 A. |
| FR-129-14 | MCP `set_photo_highlighted` takes a required `album_id`. | Highlights in that album only. | As FR-129-01. | Tool error. | None. | N3. |
| FR-129-15 | Setting culling values is Pro gated. | On a Pro instance, FR-129-02 and 03 (setting a cull status or colour label) and 12 (culling keys and actions) apply, `can_cull` may be true and `grants_cull` can be granted. Reading does not depend on the edition (Q-129-28 A): FR-129-05, 08, 11, 13, 17 and 18 apply on every edition, to whatever values are stored. Requests check `request()->verify()->is_pro()`; queued jobs and other code outside a request resolve `Verify` from the container (`request()->verify()` throws there). Writing needs both the edition and the instance switch `culling_enabled`; the switch alone also gates reading and hiding (FR-129-21). | `Photo::cull` and `Photo::colourLabel` carry `support:pro`; `AlbumPolicy::canCull` checks the edition, `canSeeCulling` does not; v8 shows the culling keys, Dock buttons, context-menu entries, keybindings-help rows and the `grants_cull` checkbox only when `lycheeStore.is_pro_enabled` and `lycheeStore.is_culling_enabled` (the Dock buttons and menu entries through `can_cull`), and badges, filters and the Show rejected toggle whatever the edition. The culling settings (`culling_enabled`, `culling_visibility`, `rejected_photos_visibility`) have level 2, sit in `ConfigIntegrity::PRO_FIELDS` and in category `Mod Pro` (Q-129-43): only a Pro instance changes them, their stored values apply on every edition (Q-129-34 A). | Non-Pro: the endpoints answer 402 (`SupporterOnlyOperationException`), `can_cull` is false, the culling keys do nothing and no control sets a value; the users `culling_visibility` names still receive and see the stored values, `label:`/`cull:` tokens still search (FR-129-17), and stored rejects stay hidden as the setting says and off the automatic cover. Highlight (FR-129-01, 05, 06, 07 for `grants_highlight`, 09, 14) is unaffected. | None. | Owner directive 2026-12-06; Q-129-26 A; Q-129-28 A; Q-129-34 A. |
| FR-129-16 | Stored culling values survive a change of edition. | Losing Pro keeps every `cull_status`, `colour_label`, `grants_cull` and hide-rejected value in the database. The values and both settings become read-only (FR-129-15) and keep every read effect: the users `culling_visibility` names see them, filter and search by them, rejects stay hidden as the setting says and off the automatic cover (FR-129-05, FR-129-18). Regaining Pro makes them writable again. Move and copy (FR-129-10) carry them on every edition. Neither the automatic cover nor `num_photos` depends on the edition (FR-129-05, FR-129-18). | — | — | None. | G7; Q-129-26 A; Q-129-28 A; Q-129-34 A. |
| FR-129-17 | Search tokens `label:` and `cull:`. | `label:red` (`yellow`, `green`, `blue`) and `cull:picked` (`rejected`) (the words map to `1` and `-1`; `cull:unflagged` is not a token) filter the `photo_album` row the search query already joins (`PhotoQueryPolicy::applySearchabilityFilter`: an album the viewer may search the photo in, within the origin's subtree in album-scoped search) on that value, in an album whose culling values the viewer receives (FR-129-08): no extra condition when they receive every album's, none matches when they receive none, the albums they may edit under `editor` (Q-129-31 A). While `culling_enabled` is off they match nothing (FR-129-21). Several culling tokens hold on the same row: `label:red cull:picked` finds photos red and picked in one album. They combine with the other tokens (Feature 027) and work in v2 `/Search`, v3 `/Search/Photos` and album-scoped search alike (one shared `SearchTokenParser`). `color:`/`colour:` keep meaning palette similarity. Hidden rejects are not hidden from search (N7). | Value outside the enum → 422 (`ValidationException`, as the other modifiers). | — | None. | Q-129-08 B; Q-129-28 A: the tokens work on every edition; Q-129-31 A. |
| FR-129-18 | Hide-rejected setting. | Enum `App\Enum\RejectedPhotosVisibility`: `shown`, `hidden_from_visitors`, `hidden_from_everyone`. One instance setting, config `rejected_photos_visibility` (category `Mod Pro`, requires `culling_enabled`, Q-129-43 A; `type_range` listing the three values, default `shown`, level 2, Q-129-34 A), applies to every album: albums carry no value of their own and the album edit drawer has no entry for it (Q-129-22 A). `AlbumConfig` exposes the setting for a regular album, `shown` for the other albums (the Show rejected toggle needs it). While `culling_enabled` is off nothing is hidden: `RejectedPhotosScope` and `AlbumConfig` read the setting as `shown` (FR-129-21). **Server side.** One shared query scope, "photos of album X as this viewer sees them", leaves hidden rejects out wherever Lychee serves the photos of one album, for guests ("visitors": not logged in, whatever their culling rights, Q-129-33) with `hidden_from_visitors`, and with `hidden_from_everyone` for everyone who does not receive the album's culling values (FR-129-08), since the browser can only hide a reject it can identify: the v3 listing tiers (`/Albums/{id}/Photos`, `buckets`, `details`, `urls`, `placeholders`, `statistics`, `photo_ids` scopes included), the v2 album listing (`Album::photos`, `PhotoRepository::getPhotosForAlbumPaginated`, used by v7 and by v8 while a tag or person filter is active), Flow (v2 and v3, `FlowItemResource`), the Frame/slideshow with an album (`FrameController::get` and `random`), album download (`ZipController`, `ZipChunkCount`), the album map (`ResolvesMapPhotoSource`, v2 `/Map?album_id` through `PositionData`), the album embed (`EmbedController::getAlbum`), adding an album to the shop basket (`BasketService`) and RSS items that link into the album (`RSS\Generate`, which then links the photo through another album it is visible in, or leaves it out) (Q-129-15 A). Views that include descendants (zip sub-folders, map `include_sub_albums`, `flow_include_photos_from_children`, Frame with sub-albums) judge each photo by its own album's row. A direct link to a hidden reject inside its album (`/gallery/{album}/{photo}`) does not open it, like any photo id that is not in the album; the photo stays reachable through its other albums and search (Q-129-16 A). Not hidden: the photo in its other albums, smart albums, search, timeline and the global map (N7). Accepted, not hidden: album date range (`min_taken_at`/`max_taken_at`), album size, `/Album::tags`, album people, RSS `<category>` entries, `Photo/{id}/albums`, search `album_ids`, and an explicit cover or header photo that is rejected. **Browser side.** `hidden_from_visitors`: logged-in users receive the rejects; those who receive the culling values see them dimmed. `hidden_from_everyone`: the users who receive the culling values receive the rejects but `PhotosState.filteredPhotos` leaves them out unless the "Show rejected" toggle in the filter bar is on (off on every album load) or the Rejected cull filter is chosen. The colour, cull, rating and show-rejected rules all live in `filteredPhotos`; previous/next neighbours are linked over the filtered list, so the photo view skips what the grid hides; the ⚑ count, bucket counts and empty buckets follow the filtered list. **Counts.** `num_photos` counts every photo of the album, rejects included, whatever the setting and the viewer (Q-129-22). **Recompute.** A change of a cull status to or from `rejected` reruns the album's stats job for its automatic cover (FR-129-05); a change of the instance value flushes the photo listings and reruns no stats job. | Config value one of the three (`type_range`). | — | None. | Q-129-06 (owner addition); Q-129-12 A; Q-129-13 (setting); Q-129-14 B; Q-129-15 A; Q-129-16 A; Q-129-22 A; Q-129-33; ADR-129-03. |
| FR-129-19 | v7 keeps a working highlight toggle. | v7 Dock, thumbnail and list highlight toggles send the album id and are offered only inside a regular album, to users with `can_highlight` (album rights). No culling UI and no new grant columns in v7 (N6). | — | As FR-129-01. | None. | Q-129-10 A. |
| FR-129-20 | `photos_star_visibility` is removed; who sees highlights returns as the display-only `highlight_visibility` (FR-129-08, Q-129-36 A, Q-129-37 A): migration `100002` renames the config row, keeping its value (Q-129-38 A). | One migration converts its value into grants on existing permissions: `anonymous` → `grants_highlight = true` on every permission, public included; `authenticated` → on every user and group permission, not on public ones, so logged-in users lose highlighting in albums they reach only through public access until the owner ticks the guest grant there (Q-129-19 A); `editor`, or no config row, → none. The setting is level 2 (Pro), so non-Pro instances hold `editor`. The same migration then renames the config row to `highlight_visibility` with its new description, keeping the value (Q-129-38 A); `App\Enum\PhotoHighlightVisibilityType`, `InitConfig::$photos_star_visibility`, its `ConfigIntegrity` entry, the global `AlbumPolicy::canHighlight`, `PhotoPolicy::canHighlight` (replaced by the album ability of FR-129-07, used by `AuthorizeCanHighlightPhotosTrait`) and `RootAlbumRightsResource::$can_highlight` go. Every reader of `root_album.can_highlight` (v7 and v8) reads the album's `can_highlight` instead. | — | Rollback recreates the config row with its full metadata (category Gallery, `type_range`, description, details, order, level 2) at `editor` and drops the grant columns. | None. | Q-129-11 A; Q-129-19 A; ADR-129-02. |
| FR-129-21 | One instance switch turns cull statuses and colour labels on or off (Q-129-41 A, Q-129-42 A, Q-129-43 A). | Config `culling_enabled` (`0\|1`, default `0`, category `Mod Pro`, level 2, `ConfigIntegrity::PRO_FIELDS`; its stored value applies on every edition, Q-129-34). On: FR-129-02 … 18 as written. Off, for everyone, admins included: `AlbumPolicy::canCull()` and `canSeeCulling()` are false, so `Photo::cull` and `Photo::colourLabel` answer 403 (402 first without Pro), `can_cull` is false, `PhotoResource.cull_status`/`colour_label` are `null` and the ratio resource sends no `cull_statuses`/`colour_labels`; `label:`/`cull:` tokens match nothing (`CullingValueStrategy`); `RejectedPhotosScope` and `AlbumConfig` read `rejected_photos_visibility` as `shown`; `grants_cull: true` → 422. `InitConfig.is_culling_enabled` carries the stored value; v8 shows the culling keys, keybindings-help rows and the `grants_cull` checkbox (otherwise sent false) only with `is_pro_enabled` and `is_culling_enabled`; badges, filters, Dock and colour buttons, menu entries and the Show rejected toggle follow the server's answers. Stored `cull_status`, `colour_label` and `grants_cull` values are kept; move, copy and merge keep carrying them (FR-129-10); the automatic cover keeps skipping stored rejects, so a change of the switch reruns no stats job (FR-129-05, Q-129-26). `culling_visibility` and `rejected_photos_visibility` sit in `Mod Pro` with `required_keys = culling_enabled` (greyed out in the v8 settings page while it is off); `highlight_visibility` stays in Gallery, and highlight does not depend on the switch. A change flushes the photo listings and the album listings (`SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS`, `ALBUM_LISTING_COARSE_FLUSH_CONFIGS`). | Value `0` or `1` (`type_range`); without Pro a change → 422 (level 2). | Off: write endpoints 403, `grants_cull: true` 422. | None. | Owner directive 2026-12-09; Q-129-41 A; Q-129-42 A; Q-129-43 A; ADR-129-03. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-129-01 | Album photo listings gain no join: the three values and the hiding condition use the `photo_album` row already joined. | v3 listing speed (Feature 103). | Query inspection test on `QueryPhotoRatios`. | — | Q-129-01 A. |
| NFR-129-02 | Every write path that adds, removes or replaces a `photo_album` row keeps the three values (FR-129-10) and `photos.is_highlighted` (FR-129-09) consistent. | Data integrity. | One feature test per write path: highlight toggle, upload into a regular album (`SetParent`), move, copy, move to root, merge, photo trash, album delete. | `SetParent`, `MoveOrDuplicate`, `Merge`, `Trash`, `Delete`. | ADR-129-01. |
| NFR-129-03 | Migrations run in chunks on large libraries and are reversible. | ~70k-photo libraries (Feature 108). | Up and down on the SQLite test DB; manual run on a large MySQL copy (T-129-36). | `OptimizeTables`. | — |
| NFR-129-04 | Cache invalidation. | A highlight, cull or colour change evicts that album's photo-listing tag. When `PhotoHighlightSync` reports changed derived values (toggle, move, merge, trash, album delete), it dispatches `PhotoHighlightToggled` for them, which evicts the Highlighted smart album and search. Cull and colour changes also evict search (`label:`/`cull:` results). A grant change (`AccessPermissionChanged`) also evicts the album's photo-listing tag (culling fields and hiding depend on it). An album hide-rejected change evicts the album's photo listing and `AlbumConfig`; an instance change evicts the global photo-listing tag (`PhotoListingCacheFlushRequested`) and album heads. A change of `culling_enabled` evicts the photo listings and every album listing (`AlbumListingCacheFlushRequested`), whose rights carry `can_cull` (FR-129-21). | Cache precision (Feature 064). | Listener tests. | `ManagedCachePhotoListingInvalidator`, `ManagedCacheSearchListingInvalidator`, `ManagedCacheAlbumListingInvalidator`. | — |
| NFR-129-05 | Rights are resolved once per album per request, never per photo. | Listing speed. | Query count test on a 100-photo album. | `AlbumPolicy`. | — |
| NFR-129-06 | The SQL side of "viewer receives this album's culling values" (search tokens FR-129-17, hiding FR-129-18) matches `AlbumPolicy::canSeeCulling` (FR-129-08) on the albums the viewer may access. With `culling_enabled` off the search tokens still match it (nothing), while hiding stops (FR-129-21), so the parity is checked with the switch on. | Correctness. | `CullingVisibilityParityTest` over the three levels runs the `cull:` search token and `RejectedPhotosScope` under `hidden_from_everyone` against the gate; `EditableConditionParityTest` pins `appendEditableCondition`. | `CullingValueStrategy`, `RejectedPhotosScope`, `AlbumQueryPolicy::appendEditableCondition`. | — |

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
  Colour and cull groups: every edition (FR-129-15), users who may see culling values (FR-129-08),
  and only when at least one photo of the album carries a label / status.
  [👁] Show rejected: only when the setting is hidden_from_everyone (FR-129-18).
```

### Thumbnail states

```
 ▒▒▒▒▒▒▒▒▒▒▒▒▒   ▒▒▒▒▒▒▒▒▒▒▒▒▒
 ▒+-----------+▒ ▒+-----------+▒  +-----------+
 ▒|⚑          |▒ ▒|✓          |▒  |✕░░░░░░░░░ |
 ▒|           |▒ ▒|           |▒  |░ dimmed ░ |
 ▒|           |▒ ▒|           |▒  |░░░░░░░░░░ |
 ▒+-----------+▒ ▒+-----------+▒  +-----------+
 ▒▒▒▒▒▒▒▒▒▒▒▒▒   ▒▒▒▒▒▒▒▒▒▒▒▒▒   (black shadow)
  red glow,       green glow,     rejected, no label
  highlighted     picked          (dimmed)
```

### Photo view – dock (v8)

```
+------------------------------------------------------------------+
|  ⚑  |  ✓  ✕  |  ⟲  ⟳  |  ✎  |  🗑                                |
| hl   pick rej   rotate   edit  delete                             |
+------------------------------------------------------------------+
  Active state: filled icon (✓ picked).
  Clicking the active value again clears it.
  ⚑ needs can_highlight; pick/reject need can_cull (Pro only).
  Shown to users with can_highlight or can_cull even without edit or download rights.
  Opened outside a regular album (smart/tag/person album, search, timeline):
  ⚑ shows the derived highlight read-only; no culling controls.
```

### Photo view – bottom zone and label border (v8)

```
+==================================================================+  <- soft inner shadow, inset 0 0 24px
|                                                                  |     6px, label colour at 50 %, ::after
|                                                                  |     of data-slot="content"
|                           photo                                  |
|                                                                  |
|                     ★ ★ ★ ☆ ☆   ● ● ● ●                          |
|                   stars (centred)  R Y G B                       |
+==================================================================+
  Colours: can_cull (Pro). Ring around the active colour; clicking it again clears it.
  No stars (ratings off, rating_photo_view_mode `never`, no rating): ● ● ● ● alone, centred.
  Videos: no colour buttons (keys 6–9 only); the stars are not shown there either.
  The zone fades with the stars in `hover` mode, hidden with details open, zoomed or in a slideshow.
  No label (or a viewer who does not receive it): no frame.
```

### Photo view – cull badge and Caps Lock advance (v8)

```
+==================================================================+
| (✓)                    ⚑  ✓  ✕  ⟲ ⟳ ✎ 🗑                          |  <- circle top-left (top-right in RTL), 50 %
|                                                                  |     opacity, green ✓ picked, red ✕ rejected,
|                           photo                                  |     none when unflagged
|  Title                                                           |
|                     ★ ★ ★ ☆ ☆   ● ● ● ●                          |
+==================================================================+
  Caps Lock on: p / x / u, 6–9 and 0–5 → write → next photo (→), once the server accepts.
  No advance on error, at the last photo, for Dock clicks or in the grid.
  Badge: for whoever receives the culling values; hidden in a slideshow (Q-129-44 B).
```

### Album grid – right-click menu, culling part (v8)

```
  ...                          +---------------------+
  ✓ Pick / Reject        ▸ ──> | ✓ Pick              |
  🎨 Colour label        ▸ ─┐  | ✕ Reject            |
  ...                       │  | ⊘ Clear pick/reject |
                            │  +---------------------+
                            │  +---------------------+
                            └> | ● Red     (red dot) |
                               | ● Yellow            |
                               | ● Green             |
                               | ● Blue              |
                               | ◌ Clear colour label|
                               +---------------------+
  Both parents need can_cull (Pro) and a view that wires the callbacks; on one photo or a selection.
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

### Settings – culling (v8, Pro to change)

```
+-----------------------------------------------------------+
| Pro                                                       |
| Culling and colour labels   [ off ]                       |
| Culling values    [ Editors                      ▾ ]       |  greyed out while
|                   | Anyone who sees the album      |       |  culling is off
|                   | Logged-in users                |       |  (required_keys)
|                   | Editors                        |       |
| Rejected photos   [ Shown                        ▾ ]       |
|                   | Shown                          |       |
|                   | Hidden from visitors           |       |
|                   | Hidden from everyone           |       |
+-----------------------------------------------------------+
| Gallery                                                   |
| Highlights        [ Editors                      ▾ ]       |
+-----------------------------------------------------------+
  Instance settings only; the album edit drawer has no entry (Q-129-22).
  Level 2: read-only without Pro, applied on every edition (Q-129-34).
  The switch is off by default (Q-129-42); off turns culling off, reading included (FR-129-21).
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-129-01 | Photo in albums X and Y; highlight in X → highlighted in X, not in Y; `photos.is_highlighted` true. |
| S-129-02 | Set cull status `1` (picked) in X → picked in X only, `0` elsewhere; set `0` → cleared. |
| S-129-03 | Set colour `red` then `blue` in X → `blue` only. |
| S-129-04 | `album_id` of a smart/tag/person album → 422. |
| S-129-05 | Photo not in the given album → 422. |
| S-129-06 | Rights in album X: `grants_highlight` only → highlight OK, cull 403; `grants_cull` only → cull OK, highlight 403; `grants_edit` → both; owner with `may_edit` and admin → both; owner without `may_edit` and no grant → 403; public permission with `grants_highlight` → a guest may highlight, but not in a password-locked X before unlocking it; no grant → 403 for both. |
| S-129-07 | Album sorted by `is_highlighted` → its highlighted photos first; another album containing the same photos unaffected. |
| S-129-08 | Cover of album X picks a photo highlighted in X, ignores one highlighted only in Y. |
| S-129-09 | Migration: photo highlighted before, in X and Y → highlighted in both rows; highlighted unsorted photo → not highlighted. |
| S-129-10 | Filter red + green → photos labelled red or green; with "Picked" → red-or-green AND picked; with "no label" → also unlabelled photos. |
| S-129-11 | Viewer with only view access → no `colour_labels`/`cull_statuses` in the ratio response, no filter controls, no badges. Viewer with `grants_cull` → sees them; viewer with only `grants_highlight` → does not (but may highlight). |
| S-129-12 | Move from X to Z → Z's row carries the three values; move or merge onto a photo Z already holds → Z's row keeps its own values; merge X into Z → Z's rows carry X's values; merge X and W (photo in both) into Z → values of the origin listed first; copy into Z with `from_id = X` → Z's rows carry X's values, without `from_id` (copy from search) → clean; move to root → values gone, `photos.is_highlighted` recomputed. |
| S-129-13 | Photo highlighted only in X → listed in the Highlighted smart album; un-highlight in X → removed from it, `photos.is_highlighted` false. |
| S-129-14 | Photo view in album X: `p` → picked, `x` → rejected, `u` → cleared; `8` → green, `8` again → cleared; no `can_cull` → nothing happens. |
| S-129-15 | Album grid in X, three photos selected (one already green): `8` → all three green; `8` again → all cleared; `x` → all rejected; `u` → upload dialog, statuses unchanged; nothing selected → `p` does nothing. |
| S-129-16 | Non-Pro instance: `Photo::cull`/`Photo::colourLabel` → 402; `can_cull` false; no pick, reject or colour controls; `p`, `x`, `u`, `6`–`9` do nothing; the users `culling_visibility` names still receive `cull_statuses`/`colour_labels` and see badges and filters; `label:red` still searches; `Photo::highlight` and `s` still work. |
| S-129-17 | Pro instance with labelled photos loses Pro → the users `culling_visibility` names still see the values, which can no longer be changed, and the settings become read-only; Pro restored → values writable again, unchanged. |
| S-129-18 | Unsorted photo: highlight has no album to target (422); Highlighted smart album offers no upload. |
| S-129-19 | Search `label:red` under `editor` by an editor of X → photos red in X; by a viewer or a `grants_cull` holder of X → none; under `authenticated` by any logged-in user who may search X → photos red in X; by anyone through a locked, not unlocked X → none; `label:red cull:picked` with red in X and picked in Y → none; album-scoped search from X does not match a value stored outside X's subtree; `label:purple` → 422; same results through v2 `/Search` and album-scoped search. |
| S-129-20 | Automatic cover of X skips a photo rejected in X; rejecting the current automatic cover picks a new one; an explicit cover stays even when rejected. |
| S-129-21 | Setting `hidden_from_visitors`, photo P rejected in X and present in Y (not rejected there): a visitor of X does not get P in X's tiers, previous/next skips it, X's `num_photos` still counts it; the visitor still sees P in Y, in Recent and in search; an editor of X gets P (dimmed). |
| S-129-22 | Sharing on a non-Pro instance: no Cull column; turning `grants_cull` on → 422; a share or public permission whose stored `grants_cull` is true is saved in v8, which sends false, and loses it; resending the stored true → 422; a v7 edit sends both false and clears them; a request without either field → 422; giving either grant without `may_edit` → refused like `grants_edit`. |
| S-129-23 | Migration of `photos_star_visibility`: `anonymous` → every permission, public included, gets `grants_highlight`; `authenticated` → user and group permissions only; `editor` → none; config row removed. |
| S-129-24 | Setting `hidden_from_everyone`, P rejected in X: visitor as S-129-21; editor gets P in the ratio response but the grid hides it until "Show rejected" is on or the Rejected filter is chosen; the toggle is off again after leaving and reopening X. |
| S-129-25 | Non-Pro instance with stored rejects and the setting stored as `hidden_from_visitors`: guests do not see the rejects, logged-in users do (dimmed for those who receive the culling values), the setting cannot be changed; the automatic cover still skips them (Q-129-26, Q-129-28, Q-129-33, Q-129-34). |
| S-129-26 | Setting `hidden_from_visitors`, P rejected in X: a visitor's v2 `Album::photos` (v7, or v8 with a tag filter), Flow, download of X, X's map (v2 and v3), a slideshow of X, the embed of X and adding X to the basket leave P out; an RSS item for P links through another album where P is visible, or P is left out of the feed; parent W of X with sub-album views (zip, map, Flow, Frame) leaves P out as X's photo; an editor of X gets P everywhere. |
| S-129-27 | Visitor opens `/gallery/X/P` for a hidden reject P → not opened in X (same as an id not in X); `/gallery/Y/P` opens it when P is visible in Y. |
| S-129-28 | P in X is picked, green, highlighted; P is uploaded or imported again into X (duplicate, not skipped) → the row keeps its values; copy of P into X without `from_id` → values kept. |
| S-129-29 | Guest with only `grants_cull` on X (public permission, Pro): may select photos in the grid, sees the Dock with pick/reject and colours only, keys and context-menu entries work; no edit, delete or download controls appear. |
| S-129-30 | Setting `hidden_from_everyone`, editor of X with the toggle off: grid, previous/next, ⚑ count and bucket counts leave rejects out, empty buckets disappear; Rejected filter on → rejects shown; a filter matching nothing → empty state, the filter stays visible. |
| S-129-31 | Copy with `from_id = X` by a user who may not access X → 403; by a user who may access X but does not receive its culling values → all three values carried; move from X by a `grants_move` holder who does not receive X's culling values → same. |
| S-129-32 | `culling_visibility`: `editor` (default) → the owner with `may_edit`, `grants_edit` holders and admins receive the values, a `grants_cull` or `grants_highlight` holder without edit does not; `authenticated` → every logged-in user who may access the album, guests not; `anonymous` → guests who may access the album too; a locked album sends nothing until unlocked. |
| S-129-33 | `hidden_from_visitors` → guests do not get the rejects, any logged-in viewer does; `hidden_from_everyone` under `editor` → a logged-in viewer who is not an editor does not get them, an editor gets them hidden by the browser with the Show rejected toggle. |
| S-129-34 | Without Pro, `Settings::setConfigs` refuses `culling_visibility`, `highlight_visibility` and `rejected_photos_visibility` (level 2); their stored values keep applying. |
| S-129-35 | `highlight_visibility`: `editor` (default) → `can_see_highlight` for admins, the owner with `may_edit` and `grants_edit` holders, not for a viewer or a `grants_highlight` holder (who still has `can_highlight`); `authenticated` → every logged-in user who may access the album; `anonymous` → guests too; in a smart album under `editor` → users with `may_edit`. A change flushes the album listings. |
| S-129-36 | Pro instance, `culling_enabled` off (the default), photo P green and rejected in X, `culling_visibility` `anonymous`, `rejected_photos_visibility` `hidden_from_visitors`: `Photo::cull` and `Photo::colourLabel` → 403 for the owner and the admin; `can_cull` false; `PhotoResource.cull_status`/`colour_label` `null` and no `cull_statuses`/`colour_labels` in the ratio response, for the admin too; `label:green` finds nothing; a guest gets P in X; `AlbumConfig.rejected_photos_visibility` is `shown`; `grants_cull: true` → 422 on sharing and the protection policy; the stored values are unchanged, and turning the switch on brings every effect back. |
| S-129-38 | Photo view in X, Caps Lock on: `p` → picked, then the next photo opens; `x` under `hidden_from_everyone` with Show rejected off → rejected, the next shown photo opens; `8` → green, next photo; `3` → rated 3, next photo (also with culling off or without Pro); at the last photo → the view stays; server error → toast, the view stays; Caps Lock off → the view stays; Dock ✓ click with Caps Lock on → the view stays; `p` on a grid selection with Caps Lock on → no photo opens. |
| S-129-39 | Photo view: a photo picked in X shows a green ✓ badge top-left (top-right in RTL), a rejected one a red ✕, an unflagged one none; a viewer `culling_visibility` does not name sees none; `x` on the open photo shows ✕ once the server accepts; none during a slideshow. |
| S-129-37 | Settings: `culling_enabled`, `culling_visibility` and `rejected_photos_visibility` are in category `Mod Pro`, the last two with `required_keys` `culling_enabled`; `highlight_visibility` stays in Gallery; without Pro `culling_enabled` cannot be changed; changing it flushes the photo and album listings and reruns no stats job. |

## Test Strategy
- **Models / Actions:** unit tests for `CullStatus`, `ColourLabel`, `RejectedPhotosVisibility` and `PhotoBucketComputer` with the row's highlight; feature tests for the highlight, cull and colour actions, the derived `photos.is_highlighted` on every write path (NFR-129-02), `MoveOrDuplicate` and `Merge` (S-129-12), the cover and count jobs (S-129-08, S-129-20, S-129-21).
- **Policies:** `AlbumPolicy` highlight and cull rights over the grant order (S-129-06), on Pro and non-Pro; SQL parity for the culling-visibility condition (NFR-129-06).
- **REST API (v2/v3):** `Photo::highlight` with `album_id` (S-129-01, 04, 05, 06), `Photo::cull`, `Photo::colourLabel`, sharing and protection policy with the new grants (S-129-22), ratio resource fields and gating (S-129-11), hiding in every listing tier, the v2 album listing, other album views and views with descendants (S-129-21, S-129-24, S-129-26), re-linking that keeps existing rows (S-129-28), search tokens (S-129-19).
- **Migrations:** no migration tests (project rule); run up/down on the SQLite test DB, including the `photos_star_visibility` conversion (S-129-23) checked by hand.
- **Frontend (v8):** `PhotosState` filter getters, the show-rejected rule and neighbour linking (S-129-10, S-129-24, S-129-30), controls for grant-only users (S-129-29), `PhotoThumbPanelControl`, dock, `adaptPhotoTile`, keys in the photo view and on a grid selection (S-129-14, S-129-15), sharing and protection-policy grants.
- **Frontend (v7):** highlight toggle sends the album id and reads album rights (FR-129-19, FR-129-20).
- **MCP:** `SetPhotoHighlightedTool` with `album_id`.
- **Edition:** the culling write endpoints and `can_cull` are tested on a Pro and a non-Pro instance (S-129-16); resources, hiding, search and the setting are tested without Pro to pin that reading ignores the edition (S-129-17, S-129-25); highlight tests run without Pro; the culling tests turn `culling_enabled` on, and S-129-36 runs with it off on a Pro instance.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-129-01 | `photo_album.is_highlighted` bool default false, `cull_status` tinyint not null default 0 (`-1` rejected, `0` unflagged, `1` picked), `colour_label` string(8) nullable. | migration, `App\Constants\PhotoAlbum` |
| DO-129-02 | `App\Enum\CullStatus` (int): `REJECTED = -1`, `UNFLAGGED = 0`, `PICKED = 1`; TS `-1 \| 0 \| 1`. | enum, TS types |
| DO-129-03 | `App\Enum\ColourLabel`: `red`, `yellow`, `green`, `blue`. | enum, TS types |
| DO-129-04 | `access_permissions.grants_highlight`, `grants_cull` bool default false. | migration, `AccessPermission`, `APC`, `EffectiveAccessPermission`, sharing and protection-policy requests/resources |
| DO-129-05 | `photos.is_highlighted` derived (FR-129-09), indexes unchanged. | `photos` |
| DO-129-06 | `App\Enum\RejectedPhotosVisibility`: `shown`, `hidden_from_visitors`, `hidden_from_everyone`; config `rejected_photos_visibility` (default `shown`, level 2, Q-129-34; category `Mod Pro`, requires `culling_enabled`, Q-129-43), the only place the setting lives (Q-129-22); `AlbumConfig.rejected_photos_visibility` (the setting for a regular album, `shown` otherwise). | configs migration, `AlbumConfig` |
| DO-129-07 | `App\Http\Resources\Rights\AlbumRightsResource.can_highlight`, `can_cull` (album head and thumbs); `RootAlbumRightsResource.can_highlight` removed; `V3\AlbumRightsResource` unchanged. | resources, TS types |
| DO-129-08 | `App\Enum\VisibilityLevel`: `anonymous`, `authenticated`, `editor`; configs `culling_visibility` (Q-129-32) and `highlight_visibility` (Q-129-36), default `editor`, level 2 (Q-129-34); `culling_visibility` in category `Mod Pro` requiring `culling_enabled`, `highlight_visibility` in Gallery (Q-129-43). `AlbumRightsResource.can_see_highlight`. | configs migrations, `AlbumPolicy`, `AlbumQueryPolicy`, `RejectedPhotosScope`, `CullingValueStrategy`, `AlbumRightsResource` |
| DO-129-09 | Config `culling_enabled` (`0\|1`, default `0`, category `Mod Pro`, level 2, Q-129-41 … 43); `InitConfig.is_culling_enabled`, `LycheeState.is_culling_enabled`. | configs migration `100004`, `ConfigIntegrity`, `AlbumPolicy`, `CullingValueStrategy`, `RejectedPhotosScope`, `AlbumConfig`, sharing and protection-policy requests, `InitConfig`, v8 |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-129-01 | REST POST /api/v2/Photo::highlight | `photo_ids[]`, `album_id` (new, required), `is_highlighted`. | `SetPhotosHighlightedRequest` |
| API-129-02 | REST POST /api/v2/Photo::cull | `photo_ids[]`, `album_id`, `cull_status` (`-1`, `0`, `1`; `0` clears). | new request + action; `support:pro` |
| API-129-03 | REST POST /api/v2/Photo::colourLabel | `photo_ids[]`, `album_id`, `colour_label` (`red`, `yellow`, `green`, `blue`, null). | new request + action; `support:pro` |
| API-129-04 | REST GET /api/v3/Albums/{id}/Photos (and `buckets`, `details`, `urls`, `placeholders`, `statistics`) | `PhotoRatioResource` gains `cull_statuses[]`, `colour_labels[]` (`Optional`, only for the users `culling_visibility` names, FR-129-08); `is_highlighteds[]` reads the album's row; hidden rejects excluded (FR-129-18). | `QueryPhotoRatios` and siblings |
| API-129-05 | MCP `set_photo_highlighted` | gains required `album_id`. | FR-129-14 |
| API-129-06 | REST POST/PATCH /api/v2/Sharing, PUT /api/v2/Sharing (propagate) | accept `grants_highlight`, `grants_cull`. | `AddSharingRequest`, `EditSharingRequest`, `Share`, `Propagate` |
| API-129-07 | REST POST /api/v2/Album::updateProtectionPolicy | accepts `grants_highlight`, `grants_cull` for the public permission. | `SetAlbumProtectionPolicyRequest` |
| API-129-08 | REST GET /api/v3/Search/Photos | `label:` and `cull:` modifiers. | new token strategies (Feature 027) |
| API-129-09 | REST POST /api/v2/Settings::setConfigs | `rejected_photos_visibility` is set like any config; read back through `AlbumConfig`. The album update request takes no such field (Q-129-22). | flushes photo listings |
| API-129-10 | `PhotoResource` (returned by `PATCH /api/v2/Photo`, `Photo::rotate`, MCP `get_photo` and others) | With a regular album id: `is_highlighted` from that album's row, plus `cull_status`, `colour_label` (nullable: `null` for users `culling_visibility` does not name, FR-129-08). Without: the derived `photos.is_highlighted`, both culling fields `null`. The producer supplies both: `PhotoResource` takes the photo's album row (`AlbumRowValues::of()`, one query per batch, Q-129-30 A) and `shows_culling` (default false), which each producer whose photos reach a culling view sets from `AlbumPolicy::CAN_SEE_CULLING` on that album (Q-129-29 B): the v2 album listing (v8 grid while a tag or person filter is active), album-scoped search, `PATCH Photo` and `Photo::rotate` (the Dock state). The album map, Flow and `Photo::random` show no culling and pass neither, so their photos carry the derived `photos.is_highlighted` (FR-129-09) and no culling values (owner, 2026-12-08). The resource reads no data itself. | `PhotoResource` and its producers |
| API-129-11 | REST POST /api/v2/Photo::copy, MCP `copy_photos` | accept an optional `from_id` (FR-129-10). | `CopyPhotosRequest`, `CopyPhotosTool` |
| API-129-12 | REST GET /api/v2/Album::photos | album-photos scope (FR-129-18), album-row highlight sort (FR-129-05), row values in `PhotoResource` (API-129-10). | `AlbumPhotosController`, `PhotoRepository::getPhotosForAlbumPaginated` |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-129-01 | Colour filter active | One or more colour toggles on → only matching photos shown. |
| UI-129-02 | Cull filter active | Picked / Rejected / Unflagged selected → only matching photos shown. |
| UI-129-03 | Rejected thumbnail | Dimmed, ✕ badge. |
| UI-129-04 | Labelled thumbnail | Shadow in the label's colour on every side of the thumbnail, no offset. |
| UI-129-05 | Read-only highlight | Photo opened outside a regular album → ⚑ shown to users with `can_see_highlight`, not clickable. |
| UI-129-08 | Highlight visibility | `highlight_visibility` names the viewer (`can_see_highlight`) → ⚑ on thumbnails and the highlighted filter; otherwise neither, though `is_highlighted` is in the data; highlighters always see the toggle state. |
| UI-129-09 | Labelled photo view | The photo view's content (`data-slot="content"` of the fullscreen modal) gets a soft inner shadow in the label's colour at 50 %, `box-shadow: inset 0 0 24px 6px` (owner 2026-12-09, instead of a border, then softened), on its `::after` stretched over it (`absolute inset-0`, `z-50`, no pointer events) so the children's backgrounds do not hide it and the layout does not change; none without a label. |
| UI-129-10 | Colour buttons in the photo view | Right of the star rating, alone and centred without stars, none on videos; no longer in the Dock (Q-129-40). |
| UI-129-11 | Culling submenus | Right-click on photos → Pick / Reject ▸ (Pick, Reject, Clear) and Colour label ▸ (the four colours with a filled dot of their colour, Clear). |
| UI-129-12 | Cull badge in the photo view | Open photo picked → ✓ on a green circle, rejected → ✕ on a red circle, at 50 % opacity, top-left of the photo area (top-right in RTL); none when unflagged, for viewers who do not receive the values, outside a regular album, or in a slideshow (Q-129-44 B). |
| UI-129-06 | Edit implies grants | Edit ticked in the sharing dialog → Highlight and Cull ticked and disabled. |
| UI-129-07 | Show rejected | Setting `hidden_from_everyone`, viewer who receives the culling values → eye toggle in the filter bar, off on load; on → rejects shown dimmed. |

## Telemetry & Observability
No new telemetry events. `PhotoHighlightToggled` gains the album id; cull and colour changes dispatch an event carrying `album_id` and photo ids for cache invalidation (NFR-129-04).

## Documentation Deliverables
- Knowledge map: `photo_album` columns, derived `photos.is_highlighted`, the two grants (next to the Feature 072 move-grant entry), cover and count readers, hide-rejected setting, search tokens.
- ADR-129-01: highlight and culling state belong to the photo-in-album; `photos.is_highlighted` is derived (Q-129-01, Q-129-02).
- ADR-129-02: highlight and cull as album permissions; `photos_star_visibility` removed and converted (Q-129-03, Q-129-11, Q-129-18, Q-129-19).
- ADR-129-03: hiding rejected photos through one album-photos scope (Q-129-12 … 16, Q-129-22), and the culling switch that turns it off with the rest of culling (Q-129-41).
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
      - { name: cull_status, type: tinyint, default: 0, enum: CullStatus }
      - { name: colour_label, type: string(8), nullable: true, enum: ColourLabel }
  - id: DO-129-02
    name: CullStatus
    values: { rejected: -1, unflagged: 0, picked: 1 }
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
    config: { key: rejected_photos_visibility, default: shown, level: 2, category: Mod Pro, requires: culling_enabled }
  - id: DO-129-07
    resource: Rights\AlbumRightsResource
    fields: [can_highlight, can_cull]
    removed: [RootAlbumRightsResource.can_highlight]
  - id: DO-129-08
    name: VisibilityLevel
    values: [anonymous, authenticated, editor]
    configs:
      - { key: culling_visibility, default: editor, level: 2, category: Mod Pro, requires: culling_enabled }
      - { key: highlight_visibility, default: editor, level: 2, category: Gallery }
  - id: DO-129-09
    config: { key: culling_enabled, type: boolean, default: false, level: 2, category: Mod Pro }
    resource: InitConfig.is_culling_enabled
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
  - { id: API-129-12, method: GET, path: /api/v2/Album::photos }
ui_states:
  - { id: UI-129-01, description: Colour filter active }
  - { id: UI-129-02, description: Cull filter active }
  - { id: UI-129-03, description: Rejected thumbnail }
  - { id: UI-129-04, description: Labelled thumbnail }
  - { id: UI-129-05, description: Read-only highlight outside a regular album }
  - { id: UI-129-06, description: Edit implies highlight and cull in the sharing dialog }
  - { id: UI-129-07, description: Show rejected toggle }
  - { id: UI-129-09, description: Labelled photo view border }
  - { id: UI-129-10, description: Colour buttons next to the star rating }
  - { id: UI-129-11, description: Culling submenus in the right-click menu }
  - { id: UI-129-12, description: Cull badge in the photo view }
```
