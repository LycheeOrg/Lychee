# Open Questions – Feature 129

Open questions for [Feature 129](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-129-01~~ | 129 | High | Whose state: one shared value per photo-in-album on `photo_album` (A); per user per album in a new table, highlight stays shared (B) | Resolved (A, owner 2026-12-06, spec FR-129-01 … 03, NFR-129-01, ADR-129-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-02~~ | 129 | High | Views without an album: `photos.is_highlighted` kept as a derived "highlighted in at least one album" column (A); no photo column, "highlighted in an album the viewer can see" computed per query (B); A, plus unsorted photos keep their own highlight (C) | Resolved (A, owner 2026-12-06, spec FR-129-04, FR-129-09, S-129-13, S-129-18, ADR-129-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-03~~ | 129 | High | Who may write: highlight keeps the `photos_star_visibility` rule checked against the album, pick/reject and colours need album edit (A); everything needs album edit, `photos_star_visibility` removed (B); everything follows `photos_star_visibility` (C) | Resolved (D, owner 2026-12-06: new `grants_highlight` and `grants_cull` permissions, admin > owner > edit > highlight / cull, spec FR-129-07; follow-up Q-129-11) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-04~~ | 129 | Medium | Who sees pick/reject and colours: only users who may edit the album (A); everyone who sees the photo (B) | Resolved (A + holders of `grants_cull` or `grants_highlight`, owner 2026-12-06, spec FR-129-08) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-05~~ | 129 | Medium | Highlight vs Pick: separate and independent (A); Pick replaces highlight (B) | Resolved (A, owner 2026-12-06, spec Overview, G2) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-06~~ | 129 | Medium | What Reject does: label only, shown dimmed, the editor moves or deletes rejects in bulk (A); rejects hidden from users who cannot edit the album (B); A, and rejects never become the album cover (C) | Resolved (C + a hide-rejected setting, instance default with album override, owner 2026-12-06, spec FR-129-05, FR-129-13, FR-129-18; follow-ups Q-129-12 … 14) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-07~~ | 129 | Medium | Move and copy: a move keeps the values, a copy starts clean (A); both keep them (B); both start clean (C) | Resolved (B, owner 2026-12-06, spec FR-129-10, S-129-12) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-08~~ | 129 | Medium | Filters: in the browser next to the rating filter, colours OR'ed, plus picked/rejected/unflagged (A); A plus a `label:` search token (B); server-side filter parameters (C) | Resolved (B, owner 2026-12-06, spec FR-129-11, FR-129-17, S-129-19) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-09~~ | 129 | Medium | Keyboard: Lightroom keys `p`/`x`/`u` and `6`–`9` in the photo view (A); pick on `k` instead (B); no shortcuts in this feature (C) | Resolved (A, owner 2026-12-06: `p` freed by the incoming PR moving the face overlay to `shift f`; keys also on a grid selection except `u`, spec FR-129-12, S-129-14, S-129-15) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-10~~ | 129 | Medium | Frontends: culling UI v8 only, v7 keeps a working highlight toggle (A); v7 and v8 alike (B) | Resolved (A, owner 2026-12-06, spec FR-129-19, N6) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-11~~ | 129 | High | What replaces `photos_star_visibility`: removed, its value converted into `grants_highlight` on existing permissions, grants allowed on public permissions (A); removed, no conversion (B); kept as an instance-wide extra on top of the grants (C) | Resolved (A, owner 2026-12-06, spec FR-129-07, FR-129-20, S-129-23, ADR-129-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-12~~ | 129 | High | Where hidden rejects are hidden: only in that album's listings and counts (A); A, plus album-less views when every album of the photo hides it (B) | Resolved (A, owner 2026-12-06, spec FR-129-18, S-129-21) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-13~~ | 129 | Medium | From whom hidden rejects are hidden: users who cannot see culling values, curators still see them dimmed (A); everyone, curators get a "Show rejected" toggle (B) | Resolved (made a setting: the hide-rejected setting becomes `shown` / `hidden_from_visitors` / `hidden_from_everyone`, owner 2026-12-06, spec FR-129-18, S-129-21, S-129-24) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-14~~ | 129 | Medium | Without Pro: stored rejects keep hiding and staying off covers, the hide setting stays editable (A); rejects stop having any effect (B) | Resolved (B, owner 2026-12-06, spec FR-129-15, FR-129-16, S-129-25), superseded by Q-129-26 and Q-129-28 | 2026-12-06 | 2026-12-07 |
| ~~Q-129-15~~ | 129 | High | Hidden rejects in other album views (download, album map, slideshow, embed, RSS links): hidden there too for visitors through one shared scope (A); only in the listing tiers and the count (B) | Resolved (A, owner 2026-12-06, spec FR-129-18, S-129-26, ADR-129-03) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-16~~ | 129 | Medium | Direct link to a hidden reject inside its album: not opened in that album (A); opened through an extra fetch that skips hiding (B) | Resolved (A, owner 2026-12-06, spec FR-129-18, S-129-27, ADR-129-03) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-17~~ | 129 | Medium | Copy has no source album: request gains an optional source album to copy values from, none → clean (A); copy always starts clean (B); copy carries only the highlight (C) | Resolved (A, owner 2026-12-06: optional `from_id` as on move, spec FR-129-10, API-129-11, S-129-12) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-18~~ | 129 | Medium | Owner without `may_edit`: needs a grant like anyone (A); always may highlight and cull own albums (B) | Resolved (A, owner 2026-12-06, spec FR-129-07, ADR-129-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-19~~ | 129 | Medium | Converting `photos_star_visibility = authenticated`: user and group permissions only (A); also public permissions (B) | Resolved (A, owner 2026-12-06, spec FR-129-20, ADR-129-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-20~~ | 129 | High | `grants_highlight` holders count as curators (see culling values, see hidden rejects), and the upgrade gives that grant to every guest (`anonymous`) or every shared user (`authenticated`): reading follows edit or `grants_cull` only (A); the upgrade never writes public permissions (B); accept and document (C) | Resolved (A, owner 2026-12-06: `grants_highlight` does not allow pick/reject or colours, spec FR-129-08, S-129-11, ADR-129-02, ADR-129-03) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-21~~ | 129 | High | Copy `from_id`, move and merge can carry culling values to a user who may not see them in the source album: carry only what the caller may see there, otherwise start clean (A); copy with an unreadable `from_id` → 403 (B); copy carries only the highlight (C) | Resolved (B, owner 2026-12-06: copy with a `from_id` the caller cannot access → 403; otherwise A's rule for copy, move and merge, spec FR-129-10, S-129-31) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-22~~ | 129 | High | `rejected_photos_visibility` per album: global instance setting only, the album column and its drawer entry removed (A); keep the album override of Q-129-06 (B) | Resolved (A, owner 2026-12-06, plus: `num_photos` includes rejects, no recompute for hiding; spec FR-129-16, FR-129-18, DO-129-06, API-129-09, ADR-129-03) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-23~~ | 129 | Medium | `cull_status` as a non-null integer (rejected -1, unflagged 0, picked 1): integer in the column, the enum and the API (A); integer column only, the API keeps the words (B); keep the nullable string (C) | Resolved (A, owner 2026-12-06, spec FR-129-02, FR-129-17, DO-129-01, DO-129-02, API-129-02, ADR-129-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-24~~ | 129 | Medium | `grants_highlight`/`grants_cull` required in every request, v8 sends the values shown, v7 sends false (A); absent means false (B); absent keeps the stored value (C) | Resolved (A, owner 2026-12-06, spec FR-129-07, S-129-22, ADR-129-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-25~~ | 129 | High | After Pro lapses, `grants_cull: true` is refused on the protection policy even when stored (owner 2026-12-06). How does a non-Pro user clear it, the v8 switch being hidden: v8 sends false without Pro, sharing too (A); show the switch while the stored value is true (B); protection policy only sends false (C) | Resolved (A, owner 2026-12-06, spec FR-129-07, FR-129-16, S-129-22, ADR-129-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-26~~ | 129 | Medium | The automatic cover skips rejects on every edition (A); on Pro only, as Q-129-14 B (B) | Resolved (A, owner 2026-12-06, spec G7, FR-129-05, FR-129-15, FR-129-16, S-129-25, ADR-129-03) | 2026-12-06 | 2026-12-06 |
| ~~Q-129-27~~ | 129 | Medium | Automatic cover of X: each `photo_album` row of X and its descendants decides on its own, no subquery (A); X's own row wins for photos in X (B) | Resolved (A, owner 2026-12-07, spec FR-129-05, ADR-129-01) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-28~~ | 129 | High | What Pro gates: only writing cull statuses and colour labels (`Photo::cull`, `Photo::colourLabel`, `can_cull`, `grants_cull`, the culling keys, buttons and menu entries), reading and hiding on every edition (A); every culling part, reading included, as Q-129-14 B (B) | Resolved (A, owner 2026-12-07, spec Overview, G7, FR-129-08, FR-129-11, FR-129-13, FR-129-15 … 18, S-129-16, S-129-17, S-129-25, DO-129-06, API-129-10, ADR-129-03; supersedes Q-129-14) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-29~~ | 129 | Medium | Where `PhotoResource` learns whether to send culling values: `AlbumPhotoRows` hands out rows already blanked for non-curators (A); each producer passes a flag computed from the album it holds (B); `PhotoResource` drops the culling fields, v8 reads them from the v3 ratio tier only (C) | Resolved (B, owner 2026-12-07, spec API-129-10) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-30~~ | 129 | Medium | `PhotoResource` fetches its album row through `resolve(AlbumPhotoRows::class)`: producers pass the row in (A); producers select the row columns in their photo query (B); keep the lookup (C) | Resolved (A, owner 2026-12-07, spec API-129-10) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-31~~ | 129 | Medium | `label:`/`cull:` search: filter the `photo_album` row the search query already joins (A); keep a correlated `EXISTS` over every row of the photo (B); tokens only in album-scoped search, on the origin album's rows, curator checked once in PHP (C) | Resolved (A, owner 2026-12-07) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-32~~ | 129 | High | Who receives cull statuses and colour labels, decided by one instance setting only (owner 2026-12-07): `anonymous` / `authenticated` levels (A); the former `photos_star_visibility` levels, `editor` included (B); everyone who sees the photo, a boolean only switches the badges (C) | Resolved (B, owner 2026-12-07) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-33~~ | 129 | High | Who is a visitor for hiding rejects once Q-129-32 drops curators: whoever the setting does not show culling values to (A); keep the curator rule for hiding only (B) | Resolved (owner 2026-12-07: visitors are guests, culling rights do not matter) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-34~~ | 129 | High | "Anything culling related is Pro" (owner 2026-12-07) after Q-129-28 A (reading on every edition): the culling settings (`culling_visibility`, `rejected_photos_visibility`) are Pro, their stored values apply on every edition (A); every culling part is Pro again, reading and hiding included (B) | Resolved (A, owner 2026-12-07) | 2026-12-07 | 2026-12-07 |
| ~~Q-129-35~~ | 129 | Medium | Linking carries cull status and colour label only for users who receive the source's values (Q-129-21 B), so a move or merge by one who does not loses them for good: carry everything when the source row goes (move, merge), filter only copy (A); carry everything everywhere (B); keep the filter (C) | Resolved (B plus: an existing destination row is not overwritten, owner 2026-12-08, spec FR-129-10, S-129-12, S-129-31) | 2026-12-08 | 2026-12-08 |
| ~~Q-129-36~~ | 129 | High | Bring back a highlight visibility setting (owner 2026-12-08): `highlight_visibility` decides who sees highlights (field, ⚑, filter), like `culling_visibility`, writing stays a grant (A); restore `photos_star_visibility` for seeing and setting (B); no setting, as now (C) | Resolved (A, owner 2026-12-08; enforcement in Q-129-37) | 2026-12-08 | 2026-12-08 |
| ~~Q-129-37~~ | 129 | High | How `highlight_visibility` is enforced: display only, as `photos_star_visibility` was: a `can_see_highlight` right drives ⚑ and the filter, the field still goes to everyone (A); on the server: every `PhotoResource` producer and the ratio tier strip `is_highlighted` for non-receivers (B) | Resolved (A, owner 2026-12-08, spec FR-129-08, FR-129-20, DO-129-08, UI-129-08, S-129-35, ADR-129-02) | 2026-12-08 | 2026-12-08 |
| ~~Q-129-38~~ | 129 | Medium | Merge the feature's migrations (owner 2026-12-08): `100002` + `100003` (grant columns, star conversion that renames `photos_star_visibility` to `highlight_visibility` keeping its value) and `2026_12_07_000001` into `100004` (A); only fold the config migrations, a new migration adds `highlight_visibility` at `editor` (B); no merge (C) | Resolved (A, owner 2026-12-08, spec FR-129-20, DO-129-08) | 2026-12-08 | 2026-12-08 |
| ~~Q-129-39~~ | 129 | Medium | `VisibilityReach::of()` decides who receives values (admins, guests, editors) in an enum, and four callers repeat its ALL/NONE/EDITABLE match (owner 2026-12-08: should it be a policy?): the rule moves into `AlbumPolicy` and `AlbumQueryPolicy`, with a `canSeeRejected` ability whose SQL twin is `RejectedPhotosScope` (owner 2026-12-08), the enum goes (A); `of()` moves into `AlbumQueryPolicy`, the enum stays a plain value (B); as now (C) | Resolved (A without a shared helper: the enum goes, every caller matches on `VisibilityLevel`, owner 2026-12-08, spec FR-129-08, NFR-129-06, DO-129-08) | 2026-12-08 | 2026-12-08 |
| ~~Q-129-40~~ | 129 | Medium | Colour buttons to the right of the star rating in the photo view (owner 2026-12-09), but the stars only show with `rating_enabled`, a rating, `rating_photo_view_mode` not `never` and not on videos, while the colours follow `can_cull`: next to the stars when they show, in the Dock otherwise (A); always in the bottom zone, alone without stars, Dock for videos only (B); only next to the stars, none otherwise (C) | Resolved (B without the Dock for videos: no colour buttons on videos, owner 2026-12-09, spec FR-129-12, UI-129-10) | 2026-12-09 | 2026-12-09 |
| ~~Q-129-41~~ | 129 | High | What the new on/off setting for culling and colour labels turns off (owner 2026-12-09): everything culling, reading and hiding included, stored values kept (A); only setting values, as a lapsed Pro today (B); only the v8 display, API unchanged (C) | Resolved (A, owner 2026-12-09, spec Overview, G8, FR-129-07, 08, 15, 17, 18, 21, NFR-129-04, DO-129-09, S-129-36, ADR-129-03) | 2026-12-09 | 2026-12-09 |
| ~~Q-129-42~~ | 129 | Medium | Default of the on/off setting: off, opt-in like the other Pro modules (A); on (B) | Resolved (A, owner 2026-12-09, spec FR-129-21, DO-129-09) | 2026-12-09 | 2026-12-09 |
| ~~Q-129-43~~ | 129 | Medium | Which settings move to the Pro category (owner 2026-12-09): the switch, `culling_visibility` and `rejected_photos_visibility`, the last two requiring the switch; `highlight_visibility` stays in Gallery (A); the same plus `highlight_visibility` (B) | Resolved (A, owner 2026-12-09, spec FR-129-21, DO-129-06, DO-129-08, DO-129-09, settings mock-up, S-129-37) | 2026-12-09 | 2026-12-09 |
| ~~Q-129-44~~ | 129 | Medium | Visual effect when a photo is picked or rejected in the photo view (owner 2026-12-09): a short centred ✓ / ✕ / ⊘ that fades and survives the advance (A); a lasting ✓ / ✕ badge on the photo while it is picked or rejected (B); both (C) | Resolved (B, owner 2026-12-09, spec FR-129-12, UI-129-12, S-129-39) | 2026-12-09 | 2026-12-09 |
| ~~Q-129-45~~ | 129 | Medium | What advances with Caps Lock on (owner 2026-12-09: `x`, `u`, `p`): those three keys in the photo view only, after the server accepts (A); A plus the colour keys `6`–`9` (B); A plus the Dock's pick and reject buttons (C) | Resolved (B plus the rating keys `0`–`5`, owner 2026-12-09, spec FR-129-12, S-129-38) | 2026-12-09 | 2026-12-09 |

## Question Details

### ~~Q-129-01~~ — Shared per album, or per user per album

**Context.** Lychee's ratings are per user (`photo_ratings`). Culling can mean an owner or editor sorting their own album (one shared state), or several people picking in a shared album, for example a client choosing photos (one state per person). Per-user state cannot live on `photo_album`, whose key is `(photo_id, album_id)`.

**Option A (recommended): one shared value per photo-in-album, columns on `photo_album`.**
- Idea: `photo_album.is_highlighted`, `cull_status`, `colour_label`. Same pattern as `bucket_key`.
- Pros: no extra join on album listings (they already join `photo_album`); one cache entry per album, not per viewer; simplest to build.
- Cons: two editors of the same album overwrite each other; client proofing needs a later feature with its own table.

**Option B: per user per album, new table; highlight stays shared on `photo_album`.**
- Idea: `photo_album_culling (user_id, photo_id, album_id, cull_status, colour_label)`; `is_highlighted` still on the pivot.
- Pros: client proofing and collaborative picking work out of the box; nobody overwrites anybody.
- Cons: one more join keyed by the viewer; ratio and bucket caches become per user; deleting a user, album or photo must clean the table; more to build and test.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-01 … 03, NFR-129-01, ADR-129-01.

### ~~Q-129-02~~ — Views without an album

**Context.** Unsorted photos have no `photo_album` row. Smart, tag and person albums, search, timeline, map, Insights, MCP and `PhotoResource` read `photos.is_highlighted` without an album. The Highlighted smart album filters on it, `sorting_photos_col` may sort on it (smart albums included), and five `photos` indexes contain it. Uploading into the Highlighted smart album creates an unsorted photo with the highlight set (`InitParentAlbum`).

**Option A (recommended): `photos.is_highlighted` becomes derived: true when at least one `photo_album` row of the photo is highlighted.**
- Idea: written only by the code that changes `photo_album` (toggle, move, copy, unlink, album delete), never set directly. Views without an album keep reading it and only display it; highlighting happens in a regular album. Unsorted photos cannot be highlighted, and uploads no longer offer the Highlighted smart album as a target.
- Pros: the smart album, search, Insights, sorting and the existing indexes keep working unchanged and fast; small change outside the album view.
- Cons: a second copy that every pivot write must keep in sync (a test per write path); a visitor can see a photo as highlighted because of an album they cannot see (only the flag, not the album); unsorted photos lose highlighting.

**Option B: no column on `photos`; views without an album compute "highlighted in an album the viewer can see".**
- Pros: one source of truth; no cross-album leak.
- Cons: a correlated `EXISTS` with access checks in every album-less listing; sorting a smart album by highlight becomes slow; the five indexes are lost; many query rewrites.

**Option C: A, plus unsorted photos keep their own highlight on `photos`.**
- Pros: unsorted photos (and uploads into the Highlighted smart album) can still be highlighted.
- Cons: the column means two different things depending on whether the photo has an album; a move must convert between the two.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-04, FR-129-09, S-129-13, S-129-18, ADR-129-01.

### ~~Q-129-03~~ — Who may write highlight, pick/reject and colours

**Context.** `PhotoPolicy::canHighlight` follows `photos_star_visibility` (`anonymous`, `authenticated`, `editor`): today a guest can be allowed to highlight. With highlight per album, the check moves to the album.

**Option A (recommended): highlight keeps `photos_star_visibility`, checked against the album; pick/reject and colours need album edit (`AlbumPolicy::CAN_EDIT`).**
- Pros: highlight behaves as today; culling, a curator's job, stays with editors.
- Cons: two rules in one dock.

**Option B: everything needs album edit; `photos_star_visibility` is removed.**
- Pros: one rule; nobody but editors changes shared album state.
- Cons: instances that let guests or logged-in users highlight lose that.

**Option C: everything follows `photos_star_visibility`.**
- Pros: one rule, one setting.
- Cons: guests could reject or colour photos in a shared album.

**Option D (owner, 2026-12-06): highlight and cull become album permissions.**
- Idea: `access_permissions` gains `grants_highlight` and `grants_cull`, set like the other grants. Order: admin > owner > edit > highlight / cull (edit implies both; highlight and cull are independent).

Owner selected D on 2026-12-06. Normative outcome: spec FR-129-07, S-129-06. What happens to `photos_star_visibility`: Q-129-11.

### ~~Q-129-04~~ — Who sees pick/reject and colours

**Option A (recommended): only users who may edit the album.**
- Idea: the v3 ratio resource and `PhotoResource` send `cull_statuses`/`colour_labels` as `Optional` (missing) to everyone else, as `rating_avgs` is gated today.
- Pros: culling stays a private working state; visitors never see "rejected".
- Cons: an owner cannot use colours as public categories.

**Option B: everyone who sees the photo.**
- Pros: colours can mark public groupings.
- Cons: visitors see the curator's rejects and working labels.

Owner selected A on 2026-12-06, extended to users holding `grants_cull` or `grants_highlight` on the album. Normative outcome: spec FR-129-08, S-129-11.

### ~~Q-129-05~~ — Highlight and Pick

**Context.** Highlight drives presentation: Highlighted smart album, first choice for the album cover, sorting first, a visible flag icon. Pick is a culling decision ("keep").

**Option A (recommended): separate and independent.**
- Pros: presentation and workflow stay apart; a photo can be kept without being promoted.
- Cons: two similar concepts in the dock.

**Option B: Pick replaces highlight (picked = highlighted).**
- Pros: one concept fewer; a three-state flag (picked, unflagged, rejected).
- Cons: every pick becomes a cover candidate and lands in the Highlighted smart album; renames the concept users know.

Owner selected A on 2026-12-06. Normative outcome: spec Overview, G2.

### ~~Q-129-06~~ — What Reject does

**Option A (recommended): label only.**
- Idea: rejected photos stay where they are, shown dimmed to those who see the flag; the editor filters on "rejected", selects all and moves or deletes them with the existing actions.
- Pros: no change to visibility, counts, covers, sizes or statistics; nothing is lost by mistake.
- Cons: until the editor acts, visitors still see rejected photos (only the flag is hidden from them).

**Option B: rejected photos are hidden from users who cannot edit the album.**
- Pros: a culled album is presentable right away.
- Cons: touches `PhotoQueryPolicy`, album counts, sizes, covers, buckets and every cache tag; a large change.

**Option C: A, and rejected photos are never picked as album cover.**
- Pros: small step towards B, keeps covers clean.
- Cons: the cover jobs read the pivot and must rerun when a cover photo is rejected.

Owner selected C on 2026-12-06, plus a setting to hide rejected photos: an instance config as default, overridable per album (the album override was removed by Q-129-22: instance setting only). Normative outcome: spec FR-129-05, FR-129-13, FR-129-18, S-129-20, S-129-21. Scope of hiding: Q-129-12 … 14.

### ~~Q-129-07~~ — Move and copy

**Context.** `MoveOrDuplicate::do()` deletes the old `photo_album` row and inserts a new one, so without care a move loses all three values.

**Option A (recommended): a move keeps the values, a copy starts clean.**
- Pros: moving is "the same photo somewhere else"; a copy into a new selection starts a fresh cull.
- Cons: a copy of a highlighted photo is not highlighted in the destination.

**Option B: both keep them.**
- Pros: no surprise for a copy.
- Cons: a new selection inherits rejects and labels from another one.

**Option C: both start clean.**
- Pros: simplest code.
- Cons: moving a photo silently loses its highlight and labels.

Owner selected B on 2026-12-06. Normative outcome: spec FR-129-10, S-129-12.

### ~~Q-129-08~~ — Filters

**Context.** The v8 album page loads the ratio row of every photo of the album up front (`AlbumState`, `getRatios()` without a scope) and filters rating and highlighted in the browser (`PhotosState.filteredPhotos`, `PhotoThumbPanelControl.vue`). The search grammar already uses `color:`/`colour:` for palette similarity (Feature 027).

**Option A (recommended): in the browser, next to the rating filter.**
- Idea: four colour toggles (any number active, OR'ed, "no label" as a fifth choice) and a picked/rejected/unflagged choice; they combine (AND) with the rating/highlighted filter. Data comes from new `colour_labels` and `cull_statuses` arrays in the ratio resource.
- Pros: same model as the existing filters; instant; no new cache keys.
- Cons: only in the album view.

**Option B: A plus a search token `label:red` (and `cull:picked`).**
- Pros: find red photos across albums.
- Cons: search has no album, so it must mean "red in at least one album you can edit"; one more strategy to build and test.

**Option C: server-side filter parameters on `/Albums/{id}/Photos` and `/buckets`.**
- Pros: would also work if the page ever loaded buckets lazily.
- Cons: one cache entry per filter combination; not needed while ratios load whole.

Owner selected B on 2026-12-06. Normative outcome: spec FR-129-11, FR-129-17, S-129-10, S-129-19.

### ~~Q-129-09~~ — Keyboard shortcuts in the photo view

**Context.** v8 photo view keys today: `s` highlight, `p` face overlay, `o`, `m`, `e`, `i`, `v`, arrows, Space, Backspace. `u` only opens the upload dialog when no photo is open. Digits and `x` are free. Lightroom: `p` pick, `x` reject, `u` unflag, `6` red, `7` yellow, `8` green, `9` blue. Update 2026-12-06 (owner): an incoming PR moves the face overlay from `p` to `shift f`, so `p` becomes free (merged as #5075).

**Option A (recommended): Lightroom keys.**
- Pros: photographers' muscle memory works; no conflict once the face-overlay PR is merged.
- Cons: Feature 129 must land after that PR.

**Option B: Lightroom keys except pick on `k` ("keep").**
- Pros: no dependency on the face-overlay PR.
- Cons: breaks Lightroom muscle memory on the most used key.

**Option C: no shortcuts in this feature.**
- Pros: smaller feature.
- Cons: culling hundreds of photos by mouse is slow.

Owner selected A on 2026-12-06 (pointing out that `p` is being freed), then added: the keys also act on a grid selection, except `u` (upload there). Normative outcome: spec FR-129-12, S-129-14, S-129-15.

### ~~Q-129-10~~ — Frontends

**Context.** v7 shows and toggles highlight (Dock, `PhotoThumb.vue`, `PhotoListItem.vue`, header). Moving highlight to the album means its toggle must send the album id in v7 too. Recent features (126, 128) were v8 only.

**Option A (recommended): culling UI (pick/reject, colours, filters, keys) in v8 only; v7 keeps its highlight toggle working with the album id.**
- Pros: smaller feature; v7 does not break.
- Cons: v7 users cannot cull.

**Option B: v7 and v8 alike.**
- Pros: same features everywhere.
- Cons: about twice the frontend work on a frontend being phased out.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-19, Non-Goal N6.

### ~~Q-129-11~~ — What replaces `photos_star_visibility`

**Context.** Q-129-03 made highlight a per-album permission (`grants_highlight`). Today the instance setting `photos_star_visibility` (`anonymous`, `authenticated`, `editor`) decides who may highlight anywhere, and drives `rootRights.can_highlight` in v8. Both cannot be the rule. Public (guest) permissions already carry grants (`canEdit` honours `public_permissions()->grants_edit`); the public permission is edited through the album protection policy, not the sharing dialog.

**Option A (recommended): remove the setting; convert its value once into grants; grants allowed on public permissions.**
- Idea: the migration sets `grants_highlight` on existing permissions: `anonymous` → every permission, public included; `authenticated` → every user and group permission; `editor` → none. The protection-policy dialog offers both grants for guests.
- Pros: one rule; albums already shared keep today's behaviour; a link shared with a client who has no account can pick (`grants_cull` on the public permission).
- Cons: albums shared after the upgrade start without highlight rights until the owner ticks them.

**Option B: remove the setting, no conversion; grants only on user and group permissions.**
- Pros: simplest migration; no guest writes at all.
- Cons: instances that let users or guests highlight lose it on upgrade; no client proofing over a link.

**Option C: keep the setting as an instance-wide extra.**
- Idea: may highlight = hierarchy, or a grant, or `photos_star_visibility` allows it.
- Pros: one switch still opens highlighting everywhere.
- Cons: two rules; with `anonymous` the grant means nothing.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-07, FR-129-20, S-129-23, ADR-129-02.

### ~~Q-129-12~~ — Where hidden rejects are hidden

**Context.** Q-129-06: a setting hides rejected photos (instance default, album override). Rejection is per album (Q-129-01), so a photo can be rejected in X and not in Y.

**Option A (recommended): only in that album.**
- Idea: hidden from the album's listings (all v3 tiers: buckets, ratios, details, urls, placeholders, statistics), its photo count and previous/next navigation. The photo still shows in its other albums, smart albums, search, timeline and map; a direct link still opens it for anyone who may see the photo.
- Pros: one condition on the `photo_album` row the listing already joins; follows "reject is per album".
- Cons: a photo whose only album hides it still appears in Recent, search, timeline and map.

**Option B: A, plus album-less views when every album of the photo hides it.**
- Idea: a derived column on `photos` (like `is_highlighted` in Q-129-02), recomputed when a cull status, an album setting or the instance setting changes.
- Pros: a culled photo disappears for visitors everywhere.
- Cons: second derived column; touches `PhotoQueryPolicy`, every album-less listing and its caches; changing the instance setting recomputes the whole library.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-18, S-129-21. The stored album photo count (`num_photos`) is the visitor's count (FR-129-18).

### ~~Q-129-13~~ — From whom hidden rejects are hidden

**Option A (recommended): users who cannot see culling values (FR-129-08).**
- Idea: admins, owners, editors and holders of `grants_cull`/`grants_highlight` still see rejects, dimmed, and can filter on them.
- Pros: curators never lose track of a reject; visitors never see one.
- Cons: a curator sees the album as visitors do only by filtering out rejects.

**Option B: everyone; curators get a "Show rejected" toggle in the filter bar, off by default.**
- Pros: curators see the album as visitors do by default.
- Cons: one more control; a curator who forgets the toggle cannot find a rejected photo.

Owner answer 2026-12-06: "make it a setting". Folded into the hide-rejected setting of Q-129-06, which becomes a three-value setting: `shown` (default), `hidden_from_visitors` (option A behaviour), `hidden_from_everyone` (option B behaviour, with the "Show rejected" toggle). Instance default, album override. Normative outcome: spec FR-129-18, S-129-21, S-129-24.

### ~~Q-129-14~~ — Hidden rejects without Pro

**Context.** FR-129-16 keeps stored values when Pro lapses. Hiding and cover exclusion are effects visitors see.

**Option A (recommended): stored rejects keep their effects on every edition; the hide setting stays editable without Pro.**
- Idea: only writing cull status or colours, and the culling UI, need Pro. Hiding (FR-129-18) and cover exclusion (FR-129-05) read stored values whatever the edition.
- Pros: a lapsed licence never exposes photos the owner hid; the owner can still turn hiding off.
- Cons: a non-Pro instance has a Pro effect it cannot fully manage (it cannot un-reject one photo).

**Option B: without Pro, rejects have no effect.**
- Pros: simple rule: no Pro, no culling.
- Cons: hidden photos become visible to visitors, and can become covers, when the licence lapses.

Owner selected B on 2026-12-06. Normative outcome: spec FR-129-15, FR-129-16, S-129-25. The cover part is superseded by Q-129-26: stored rejects stay off the automatic cover on every edition. The rest is superseded by Q-129-28: stored rejects keep hiding and the setting stays editable without Pro, as Option A proposed.

### ~~Q-129-15~~ — Hidden rejects in other album views

**Context.** FR-129-18 hides rejects from the album's listing tiers, previous/next and `num_photos`. Other features also serve "the photos of album X" through their own queries: album download (`ZipController`, `ZipChunkCount`), the album map header (`ResolvesMapPhotoSource`), the Frame/slideshow with an album (`FrameController::random`), the album embed (`/Embed/{album_id}`, `EmbedController::getAlbum`) and RSS items that link into the album (`RSS\Generate`). Q-129-12 A scoped hiding to "that album" without listing these.

**Option A (recommended): hidden there too for visitors, through one shared scope.**
- Idea: one query helper "photos of album X as this viewer sees them" applied by every album-scoped source, the listing tiers included.
- Pros: a visitor never gets a hidden reject through the album, whatever the entry point; one place to test.
- Cons: five more call sites and their tests.

**Option B: only the listing tiers and the count, as the spec says now.**
- Pros: smaller change.
- Cons: visitors can download, embed, see on the map or get in the slideshow photos the album page hides.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-18, S-129-26, ADR-129-03.

### ~~Q-129-16~~ — Direct link to a hidden reject inside its album

**Context.** v8 opens `/gallery/{album}/{photo}` only when the photo is in the album's loaded list (`PhotoState`: `photosState.photos.find(...)`). A reject hidden from a visitor is not in that list. The Q-129-12 A text said "a direct link still opens it", which the current page cannot do.

**Option A (recommended): not opened in that album.**
- Idea: same behaviour as any photo id not in the album; FR-129-18 wording corrected. The photo stays reachable through its other albums and search.
- Pros: hidden means hidden in that album; no new loading path.
- Cons: links shared before the reject stop working inside that album.

**Option B: opened through an extra fetch.**
- Idea: when the id is missing from the loaded list, the page requests it with `photo_ids` and that scope skips hiding.
- Pros: links keep working.
- Cons: a second loading path in the photo view; anyone with the link sees the reject in the album, with previous/next around it.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-18, S-129-27, ADR-129-03.

### ~~Q-129-17~~ — Copy has no source album

**Context.** Copy calls `MoveOrDuplicate::do($photos, $target, $target)`: the request names only the destination, and a photo may be in several albums. Q-129-07 B ("both keep them") assumed a source row.

**Option A (recommended): the copy request gains an optional source album.**
- Idea: `from_album_id` (the album the user copies from), sent by v7, v8 and MCP when known; values copied from that row; no source (copying from a smart, tag or person album, or search) → the new row starts clean.
- Pros: keeps Q-129-07 B for the common case (copy from an album view).
- Cons: one more request field.

**Option B: copy always starts clean.**
- Pros: no request change.
- Cons: departs from Q-129-07 B for copies.

**Option C: copy carries only the highlight, read from `photos.is_highlighted`.**
- Pros: no request change; highlight follows.
- Cons: highlighted in any album becomes highlighted in the destination; culling starts clean.

Owner selected A on 2026-12-06. The field is named `from_id`, as on move (`RequestAttribute::FROM_ID_ATTRIBUTE`); a photo without a row in that album starts clean, so no new validation. Normative outcome: spec FR-129-10, API-129-11, S-129-12.

### ~~Q-129-18~~ — Owner without `may_edit`

**Context.** `AlbumPolicy::canEdit()` lets an owner edit only with the `may_edit` user right (Feature 118). Q-129-03 D gave the order admin > owner > edit > highlight / cull.

**Option A (recommended): follow `CAN_EDIT`.**
- Idea: an owner without `may_edit` may highlight or cull only with a grant, like anyone else.
- Pros: same rule as every other content right; an admin who removes `may_edit` removes it everywhere.
- Cons: the owner cannot curate their own album while `may_edit` is off.

**Option B: the owner always may.**
- Pros: matches "owner above edit" literally.
- Cons: highlight and cull become the only content rights `may_edit` does not control.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-07, ADR-129-02.

### ~~Q-129-19~~ — Converting `photos_star_visibility = authenticated`

**Context.** With `authenticated`, any logged-in user could highlight every photo they can see, including in albums they reach only through public access (no user or group permission). FR-129-20 converts it into `grants_highlight` on user and group permissions.

**Option A (recommended): user and group permissions only.**
- Pros: no guest gains a write right.
- Cons: logged-in users lose highlighting in albums they reach only publicly, until the owner ticks the guest grant there.

**Option B: also public permissions.**
- Pros: logged-in users keep highlighting everywhere they could.
- Cons: guests gain highlighting in every public album.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-20, ADR-129-02.

### ~~Q-129-20~~ — `grants_highlight` holders as curators, after the upgrade

**Context.** Q-129-04 (extended) lets holders of `grants_highlight` read cull statuses and colour labels, and ADR-129-03 treats them as curators, so `hidden_from_visitors` does not hide rejects from them. Q-129-11/19 convert `photos_star_visibility`: `anonymous` → `grants_highlight` on every permission including public ones, `authenticated` → on every user and group permission. On such an instance every guest, or every shared user, becomes a curator: they read the culling values and see hidden rejects. ADR-129-02's "matching what guests could already do" is wrong for reading: before, they could only highlight. Found by the independent review of 2026-12-06.

**Option A (recommended): reading culling values follows edit or `grants_cull` only.**
- Idea: curators are admin, owner, `grants_edit`, `grants_cull`. `grants_highlight` gives the highlight right only; its holders read the highlight like everyone, not cull statuses or colours, and are visitors for hiding.
- Pros: the upgrade conversion stays harmless; "may highlight" and "may see the culling" stay separate.
- Cons: a highlight-only collaborator cannot see colours; partly reverses the Q-129-04 extension.

**Option B: keep the rule, the upgrade never writes public permissions.**
- Idea: `anonymous` converts like `authenticated` (user and group permissions only).
- Pros: no guest becomes a curator.
- Cons: `anonymous` instances lose guest highlighting; every shared user still becomes a curator under `authenticated`.

**Option C: accept and document.**
- Pros: no change.
- Cons: guests and shared users read culling values and see hidden rejects after the upgrade, without anyone choosing it.

Owner answer 2026-12-06: "A grants_highlight does not allow to pick/reject or set colour", read as option A: curators are admin, the owner, `grants_edit` and `grants_cull`; `grants_highlight` gives the highlight right only, its holders do not read cull statuses or colours and are visitors for hiding. Normative outcome: spec FR-129-08, S-129-11, ADR-129-02, ADR-129-03.

### ~~Q-129-21~~ — Carrying culling values to someone who may not see them

**Context.** Q-129-17 A: copy takes `from_id` and copies values "with no new validation". `CopyPhotosRequest` only checks `CAN_EDIT` on the target and the move right on the photos (`AuthorizeCanMovePhotosTrait`), so anyone who may copy P can name any album X as `from_id`, copy P into their own album and read P's cull status and colour label in X, without access to X. Move and merge are milder: a `grants_move` holder without culling visibility in the source carries the values into an album they own, where they read them. Found by the independent review of 2026-12-06.

**Option A (recommended): carry only what the caller may see in the source album.**
- Idea: cull status and colour label are carried when the caller may see culling values in the source (FR-129-08); the highlight when the caller may access the source; otherwise those values start clean. Same rule for copy, move and merge.
- Pros: no leak; no new error; Q-129-07 B and Q-129-17 A still hold for curators.
- Cons: a non-curator mover loses the values on move.

**Option B: copy with a `from_id` the caller cannot read → 403.**
- Pros: explicit.
- Cons: moves and merges still need A's rule; a copy fails instead of starting clean.

**Option C: copy carries only the highlight; move and merge follow A.**
- Pros: smallest copy rule.
- Cons: departs from Q-129-17 A.

Owner selected B on 2026-12-06. Interpretation recorded in the spec: a copy whose `from_id` the caller may not access → 403. When the caller may access the source, the highlight is carried and cull status and colour label are carried only if the caller is a curator there (FR-129-08), otherwise they start clean; move and merge follow the same rule (the option noted they still need it). Normative outcome: spec FR-129-10, S-129-31.

### ~~Q-129-22~~ — Hide-rejected setting: global only, or with an album override

**Context.** Q-129-06 records the owner's answer as "an instance config as default, overridable per album", and commit 8ea69349b implemented it: column `albums.rejected_photos_visibility` (migration `2026_12_06_100005`), `Album` cast and `getEffectiveRejectedPhotosVisibility()`, `UpdateAlbumRequest`/`AlbumController` handling, `EditableBaseAlbumResource` fields, the "Default (value)" entry in the v8 album drawer (`AlbumProperties.vue`), the per-album subquery in `RejectedPhotosScope`, and the `SettingsController` recompute of albums with `NULL`. On 2026-12-06 the owner stated that the setting is global and is not set per album.

**Option A (recommended): global instance setting only.**
- Idea: drop the album column, its migration, model cast, request field, resource fields, drawer entry and their tests; `RejectedPhotosScope` reads the instance config only (no album subquery); changing the config recomputes the stats of every album.
- Pros: matches the owner's statement; simpler query and UI; one place to look.
- Cons: touches about a dozen backend and frontend files plus tests, FR-129-18, DO-129-06, API-129-09 and ADR-129-03; an owner cannot present one album differently from the rest.

**Option B: keep the album override as built.**
- Pros: no rework; per-album control.
- Cons: contradicts the owner's statement; keeps the more complex scope and the extra drawer field.

Owner selected A on 2026-12-06, adding: "stats includes rejected photos, no need for filtering". So `num_photos` counts every photo of the album, rejects included; neither a change of the setting nor a cull change in a hiding album reruns the stats job for the count (a cull change to or from `rejected` still does, for the automatic cover). Supersedes the album override recorded under Q-129-06. Normative outcome: spec FR-129-16, FR-129-18, S-129-21, S-129-24 … 26, S-129-30, DO-129-06, API-129-09, UI-129-07; ADR-129-03 amended.

### ~~Q-129-23~~ — Cull status as an integer: rejected -1, unflagged 0, picked 1

**Context.** `photo_album.cull_status` is `string(8)` nullable (DO-129-01), `NULL` meaning unflagged, so every "not rejected" condition must handle `NULL`: `RejectedPhotosScope` (`IS NULL OR <> 'rejected'`), `AlbumRowSql::excludeRejected` (`COALESCE(…, '') <> ?`), `AlbumRowValues::DEFAULTS` (`null`), readers using `tryFrom($row->cull_status ?? '')`. The owner proposed a non-null integer: picked 1, default 0, rejected -1. Reach: about 16 app files, 10 PHP test files, 22 frontend files; migration `100001` (branch not merged).

**Option A (recommended): integer everywhere.**
- Idea: `enum CullStatus: int { REJECTED = -1; UNFLAGGED = 0; PICKED = 1 }`; column `tinyInteger` not null, default 0 (migration `100001` edited in place); "not rejected" is `cull_status <> -1`; `Photo::cull` takes `-1`/`0`/`1` (required, no null); resources send the integer, TS type `-1 | 0 | 1`; search tokens keep the words `cull:picked`/`cull:rejected`, mapped by `CullingValueStrategy`.
- Pros: one representation from the column to the browser; no `NULL` logic left (both culling `COALESCE`s go, `whereNull` pairs go); `ORDER BY cull_status` gives rejected, unflagged, picked; smaller column.
- Cons: the REST contract changes (`cull_status: -1` is less readable than `"rejected"`); widest change (backend, frontend, tests); a dev database that already ran `100001` needs its branch migrations rolled back and rerun, or the column converted by hand.

**Option B: integer column, the API keeps the words.**
- Idea: column as A; `CullStatus` stays string-backed for the API with `toColumn()`/`fromColumn()` at every read and write of the column.
- Pros: frontend and REST contract unchanged; the SQL loses the `NULL` handling.
- Cons: two representations; a mapping in every raw `DB::table` reader and writer (`AlbumRowValues`, `AlbumPhotoRows`, `QueryPhotoRatios`, linking writers), easy to miss one.

**Option C: keep the nullable string.**
- Pros: no work; `RejectedPhotosScope` is already `NULL`-safe without `COALESCE`.
- Cons: `NULL` handling stays in every "not rejected" condition (`AlbumRowSql` keeps its `COALESCE`).

Not covered: `colour_label` has the same nullable pattern (`NULL` = no label); it stays as is unless asked.

Owner selected A on 2026-12-06. Migration `100001` is edited in place (branch not merged). Normative outcome: spec FR-129-02, FR-129-17, DO-129-01, DO-129-02, API-129-02; ADR-129-01 amended.

### ~~Q-129-24~~ — A request without the highlight and cull grants: refused, false, or keep the stored value

**Context.** FR-129-07 made `grants_highlight` and `grants_cull` optional with "absent keeps the stored value", so v7 forms (which predate the grants) and non-Pro v8 (which left `grants_cull` out) never cleared them. That needed a nullable `AlbumProtectionPolicy::$grants_highlight`/`$grants_cull` and a fallback to the stored permission in `SetProtectionPolicy` and `EditSharingRequest`.

**Option A (recommended): required in every request.**
- Idea: add, edit and the protection policy refuse a request without either field (422); the v8 sharing rows and the protection-policy dialog send the values shown on every edition, the hidden Cull value included without Pro; the v7 forms send both false. `AlbumProtectionPolicy` takes both as required constructor arguments, so admin bulk album edit passes the stored public grants.
- Pros: one contract for every client; non-null DTO fields without defaults, so no caller drops the grants by accident.
- Cons: saving a v7 form clears grants given in v8; every API client must send both.

**Option B: optional, absent means false.**
- Pros: older API clients keep working.
- Cons: a forgotten field silently clears a grant (admin bulk edit did, through the DTO default).

**Option C: optional, absent keeps the stored value.**
- Pros: v7 saves leave v8 grants alone.
- Cons: nullable DTO fields and a stored-value fallback in two places; add and edit read a missing field differently.

Owner first selected B on 2026-12-06 ("v7 forms … default to false", "non-Pro v8 … default to false", "make the front-end always send `grants_highlight`, `grants_cull`"), then A the same day ("both should always be required"). Normative outcome: spec FR-129-07, S-129-22; ADR-129-02 amended.

### ~~Q-129-25~~ — Clearing a stored cull grant after Pro lapses

**Context.** The owner decided on 2026-12-06 that, once Pro lapses, the protection policy refuses `grants_cull: true` even when the public permission already stores it ("it lapses, so they deal with the consequences and can reset it back to false"); `SetAlbumProtectionPolicyRequest` now always adds `BooleanRequireSupportRule(false, …, PRO_EDITION)`. But without Pro the v8 visibility dialog hides the Cull switch (`v-if="is_pro_enabled"`) and, since Q-129-24, sends the hidden loaded value back: while the guest cull grant is stored, every visibility save (NSFW, public, link, password) gets a 422 the user cannot clear. The sharing rows hide the Cull checkbox the same way (`isCullOffered`), but `EditSharingRequest::cullEditionRules` still accepts a stored true, so sharing and visibility follow different rules.

**Option A (recommended): without Pro, v8 sends `grants_cull: false`, sharing included.**
- Idea: `AlbumVisibility.vue` and `highlightCullGrants.payload()` send `false` for cull when `is_pro_enabled` is false; `EditSharingRequest` drops its stored-true exception like the protection policy.
- Pros: no 422 the user cannot fix; the first save after the lapse resets the grant, as the owner described; one rule for sharing and visibility.
- Cons: the reset is silent; the grant does not come back if Pro returns.

**Option B: show the switch while the stored value is true.**
- Idea: without Pro, the Cull switch and checkbox appear only when the loaded value is true, with a hint that cull needs Pro; the user unticks it to save; sharing drops its exception the same way.
- Pros: the reset is explicit and visible.
- Cons: every save fails with a 422 until the user finds and unticks the switch; more UI and translations.

**Option C: only the visibility dialog sends false without Pro; sharing keeps accepting a stored true.**
- Pros: smallest change.
- Cons: two rules for the same grant; share edits keep a grant the visibility dialog would reset.

Owner selected A on 2026-12-06. Normative outcome: spec FR-129-07, FR-129-16, S-129-22; ADR-129-02 amended.

### ~~Q-129-26~~ — Rejects and the automatic cover without Pro

**Context.** Q-129-14 B made stored rejects lose every effect without Pro, the automatic cover included: `Thumb::createFromQueryable` and `RecomputeAlbumStatsJob` applied `AlbumRowSql::excludeRejected` only when `is_pro()`.

**Option A (recommended): skip rejects on every edition.**
- Idea: both cover queries always apply `excludeRejected`.
- Pros: one cover rule whatever the edition; without Pro no photo can be rejected (`Photo::cull` is `support:pro`), so the filter changes nothing there except for rejects stored before Pro lapsed, which stay off the cover instead of becoming it.
- Cons: one more condition in every cover query on non-Pro instances.

**Option B: on Pro only.**
- Pros: no extra condition without Pro.
- Cons: a lapsed licence can turn a rejected photo into an album's cover.

Owner selected A on 2026-12-06 ("make this always the case instead of just Pro: on a normal set-up pictures are not marked as rejected"). Normative outcome: spec G7, FR-129-05, FR-129-15, FR-129-16, S-129-25; ADR-129-03 amended. Supersedes the cover part of Q-129-14.

### ~~Q-129-27~~ — Which row decides for the automatic cover

**Context.** The cover query of album X joins the `photo_album` rows of X and every descendant, one result row per membership. `AlbumRowSql::deciding()` made X's own row decide for every result row of a photo in X (a correlated subquery on `photo_album` per row, `COALESCE` falling back to the joined row for photos only in a descendant), both for skipping rejects and for ranking highlights.

**Option A (recommended): each joined row decides on its own.**
- Idea: the cover filters `photo_album.cull_status <> -1` and sorts by `photo_album.is_highlighted` on the joined row; `AlbumRowSql::deciding()`, `SortingDecorator::orderByAlbumRowHighlight()` and the raw sort entry go.
- Pros: no correlated subquery in the cover query; one plain column per condition.
- Cons: a photo rejected in X but not in a descendant can still be X's cover through the descendant's row; a photo highlighted only in a descendant ranks as highlighted for X's cover.

**Option B: X's own row wins (as implemented by I8).**
- Pros: X's cull and highlight always decide for photos in X.
- Cons: a correlated subquery per joined row.

Owner selected A on 2026-12-07 ("yes we accept that"). Normative outcome: spec FR-129-05; ADR-129-01 amended.

### ~~Q-129-28~~ — What Pro gates

**Context.** The owner directive of 2026-12-06 made every culling part Pro: writing values, but also reading them (the `cull_status`/`colour_label` fields, `cull_statuses`/`colour_labels`, filters, badges, the `label:`/`cull:` search tokens) and hiding rejects (Q-129-14 B, the setting at level 2). Without Pro no photo can be rejected or labelled, so the read side only ever shows values stored before Pro lapsed or carried by a move or copy.

**Option A (recommended): Pro gates writing only.**
- Idea: `Photo::cull` and `Photo::colourLabel` (`support:pro`), `can_cull`, `grants_cull` and the culling keys, Dock buttons, context-menu entries and keybindings-help rows stay Pro. Curators read the values, see badges and dimmed rejects, filter and search by them on every edition; the hide-rejected setting is a level 0 config and the scope hides rejects whatever the edition.
- Pros: one read rule whatever the edition; a lapsed licence no longer exposes rejects the owner hid, nor hides the values from their curators; `canSeeCulling` and the SQL curator condition agree without an edition check.
- Cons: a non-Pro instance carries values it cannot change (a curator cannot un-reject a photo without Pro); the hide setting is offered on every edition, where it acts only on stored rejects.

**Option B: every culling part needs Pro (Q-129-14 B).**
- Pros: no trace of culling without Pro.
- Cons: hidden rejects become visible to visitors when the licence lapses; reading paths each carry an edition check.

Owner selected A on 2026-12-07 ("the visibility of the rejection etc. is not dependent on Pro or not, only the application of the culling and colour status"). Normative outcome: spec Overview, G7, FR-129-08, FR-129-11, FR-129-13, FR-129-15, FR-129-16, FR-129-17, FR-129-18, S-129-16, S-129-17, S-129-25, DO-129-06, API-129-10; ADR-129-03 amended. Supersedes Q-129-14.

### ~~Q-129-29~~ — Where the curator check for `PhotoResource` lives

**Context.** `PhotoResource` reads the album row through `AlbumPhotoRows::row()`, then asks `AlbumPhotoRows::isCurator($album_id)` (the `CAN_SEE_CULLING` gate, the album loaded once and cached per request) before setting `cull_status` and `colour_label` (FR-129-08, API-129-10). Producers that pass a regular album id: the v2 album listing (`HasPrepPhotoCollection`, used by v8 while a tag or person filter is active), `PATCH Photo` and `Photo::rotate` (`from_album`), the Frame, and album-scoped search. The v8 album view otherwise reads the values from the v3 ratio tier (`QueryPhotoRatios`, one gate check per album). The owner finds the check in `PhotoResource` too complex.

**Option A (recommended): `AlbumPhotoRows` serves rows as the viewer sees them.**
- Idea: `prime()` blanks `cull_status` and `colour_label` when the viewer is not a curator of the album and stores them as enums; `PhotoResource` copies the row's fields; `isCurator` becomes private to `AlbumPhotoRows`.
- Pros: `PhotoResource` loses its culling logic; one place decides, as `RejectedPhotosScope` does for hiding; no producer changes; same query count.
- Cons: the album is still loaded once per request by id, although most producers already hold it.

**Option B: each producer passes the flag.**
- Idea: `PhotoResource` gains a `bool $shows_culling` (or the row service takes it); each producer computes `Gate::check(CAN_SEE_CULLING, $album)` on the album it already holds.
- Pros: no album reload; the resource does no lookup.
- Cons: the read rule is repeated in four producers, and a new producer that forgets it either leaks the values or drops them.

**Option C: no culling fields in `PhotoResource`.**
- Idea: the v3 ratio tier stays the only source; `AlbumPhotoRows` keeps only the highlight.
- Pros: the simplest resource.
- Cons: v8 loses badges and filters while a tag or person filter is active; edit and rotate responses no longer carry the values, so the front end must keep its own when it merges them; API-129-10 changes.

Owner selected B on 2026-12-07. Normative outcome: spec API-129-10. `PhotoResource` takes `shows_culling` (default false, so a producer that omits it sends no culling values); `AlbumPhotoRows` only reads rows.

### ~~Q-129-30~~ — Who fetches the album row of a `PhotoResource`

**Context.** `PhotoResource::__construct()` calls `resolve(AlbumPhotoRows::class)->row($photo->id, $album_id)` for `is_highlighted`, `cull_status` and `colour_label` (FR-129-01, FR-129-09, API-129-10). Batch producers must call `prime()` first or the resource reads one row per photo: album-scoped search (`ResultsResource::fromData`) does not. The v3 ratio tier reads the same values from the `photo_album` join its query already has (NFR-129-01); the v2 album listing joins `photo_album` but selects `photos.*` only. The owner questions why a resource fetches data.

**Option A (recommended): producers pass the row in.**
- Idea: `PhotoResource` takes the row (a small readonly DTO, or null) instead of looking it up; batch producers read the rows of the batch once (`AlbumPhotoRows` returns a map, no request-scoped cache) and pass each photo's row; single producers (`PATCH Photo`, `Photo::rotate`, `Photo::random`) read one row. Together with `shows_culling` (Q-129-29), the resource only maps what it is given.
- Pros: no data access in the resource; the dependency is visible at every producer; a batch producer cannot forget to prime (album-scoped search gets its one query).
- Cons: every producer with a regular album changes again (the same seven as Q-129-29), plus the batch traits.

**Option B: producers select the row columns in their photo query.**
- Idea: queries that join `photo_album` for the album add `photo_album.is_highlighted`, `cull_status` and `colour_label` under aliases, as the v3 tier does; `PhotoResource` reads them off the model.
- Pros: no extra query for the listings that already join.
- Cons: single producers load the photo by id without the join and would need one; untyped aliased attributes on `Photo`; each query must remember the select.

**Option C: keep the lookup.**
- Pros: nothing changes.
- Cons: a resource doing data access; priming stays an unenforced convention.

Owner selected A on 2026-12-07. Normative outcome: spec API-129-10. `AlbumRowValues::of()` already read the same rows for linking, so it is the one reader: `app/Services/AlbumPhotoRows.php` and its `scoped` registration are deleted (owner approved 2026-12-07); `PhotoResource` takes the row as an argument.

### ~~Q-129-31~~ — How `label:` and `cull:` filter the search query

**Context.** `CullingValueStrategy` adds, per token, `WHERE EXISTS (SELECT 1 FROM photo_album AS culling_rows WHERE culling_rows.photo_id = photos.id AND culling_rows.<column> = <value> AND culling_rows.album_id IN (<albums the viewer curates>))` (FR-129-17). The search query already left-joins `photo_album` and `albums` (`PhotoQueryPolicy::applySearchabilityFilter`): one row per membership, limited to the albums the viewer may search, and to the origin's subtree in album-scoped search. Because the `EXISTS` ignores that join, album-scoped search from X matches a photo whose value sits in a curated album outside X's subtree, and `label:red cull:picked` matches a photo red in one album and picked in another. The owner asks why the filter is so complex.

**Option A (recommended): filter the joined row.**
- Idea: the strategy adds `photo_album.<column> = <value> AND photo_album.album_id IN (<curated albums>)` to the search query; no correlated subquery.
- Pros: one condition on a row the query already reads; album-scoped search only matches values in its subtree; several culling tokens must hold on the same album row; the curator rule stays the parity-tested `appendCullingCuratorCondition`.
- Cons: a value is found only through an album the viewer may search the photo in (a curated album outside the searchable set no longer counts); spec FR-129-17 and `SearchCullingTokensTest` change.

**Option B: keep the `EXISTS`.**
- Pros: no change.
- Cons: the two side effects above; a correlated subquery per photo per token.

**Update after Q-129-32 B.** The `IN (<curated albums>)` becomes "albums whose culling values the viewer receives": nothing to add under `anonymous`, a logged-in check under `authenticated`, an edit-rights subquery under `editor`. Under `anonymous` and `authenticated`, Option B's `EXISTS` would also need an access condition (a row in an album the viewer cannot open must not match); the joined row of Option A is already limited to albums the viewer may search.

**Option C: only album-scoped search knows the tokens.**
- Idea: global search treats `label:`/`cull:` as plain text; in album-scoped search the curator right is checked once on the origin in PHP and the tokens filter the origin's own rows.
- Pros: the simplest SQL, no curator subquery.
- Cons: no search by value across albums; the origin's descendants are not searched by value.


Owner selected A on 2026-12-07: the tokens filter the joined `photo_album` row, restricted to the albums whose culling values the viewer receives (Q-129-32).
### ~~Q-129-32~~ — Culling value visibility by setting only

**Context.** FR-129-08 sends `cull_status`/`colour_label` (and `cull_statuses`/`colour_labels`, the `label:`/`cull:` matches) only to the album's curators: admin, owner, `grants_edit`, `grants_cull`. The owner wants the visibility decided by one instance setting only, "just like highlight but a different setting". Highlight had `photos_star_visibility` (`anonymous`, `authenticated`, `editor`; removed by FR-129-20); `highlighted_flag_enabled` only switches the ⚑ display. Supersedes Q-129-04 A and Q-129-20 A for culling values; affects Q-129-21 B (linking carries values for curators only) and Q-129-31.

**Option A (recommended): `culling_visibility` with `anonymous` and `authenticated`.**
- Idea: `anonymous`, anyone who may see the photo receives the values; `authenticated`, logged-in users who may see it. Default `authenticated`, level 0. Resources, the ratio tier, filters, badges and search tokens follow the setting; `canSeeCulling`, `appendCullingCuratorCondition` and the curator subquery go; search filters the joined `photo_album` row (Q-129-31 A without the `IN`); linking carries the values wherever it carries the highlight.
- Pros: config only, no per-album rule; the simplest SQL; one check per request.
- Cons: under `authenticated` a guest holding a public `grants_cull` culls without seeing the values; no level keeps the values to the album's own team.

**Option B: the former `photos_star_visibility` levels (`anonymous`, `authenticated`, `editor`).**
- Idea: as A, plus `editor`: users who may edit the album (`CAN_EDIT`).
- Pros: familiar levels; `editor` keeps values to the album's team.
- Cons: `editor` is a per-album right again, so search keeps an edit-rights subquery for that level; holders of `grants_cull` without edit do not see what they set.

**Option C: everyone who sees the photo receives the values; a boolean switches the display.**
- Idea: like `is_highlighted`: always sent; `culling_flags_enabled` (with `photo_flags_enabled`) shows or hides badges and filters.
- Pros: exactly how the highlight value travels today.
- Cons: the values are readable in the API by anyone who sees the photo, whatever the switch.


Owner selected B on 2026-12-07: `anonymous`, `authenticated`, `editor` (`CAN_EDIT` on the album: admin, owner with `may_edit`, `grants_edit`), like the former `photos_star_visibility`. Holders of `grants_cull` without edit see the values only under `anonymous` or `authenticated`.
### ~~Q-129-33~~ — Visitors for hiding rejects

**Context.** FR-129-18 hides rejects from "visitors", the users who are not curators of the row's album (`RejectedPhotosScope`, through `appendCullingCuratorCondition`); `hidden_from_everyone` hides them in the browser for curators too. Q-129-32 removes curators from culling visibility.

**Option A (recommended): visitors are the users the setting shows no culling values to.**
- Idea: `hidden_from_visitors` hides rejects from whoever Q-129-32's setting leaves out (guests under `authenticated`); the scope needs no curator subquery.
- Pros: one rule for seeing culling and for seeing rejects; the scope becomes a plain condition.
- Cons: under `anonymous` nobody is a visitor, so `hidden_from_visitors` hides nothing; the album owner's collaborators and the public are treated alike.

**Option B: keep the curator rule for hiding only.**
- Pros: hiding behaves as today.
- Cons: two rules (setting for values, curators for hiding); `appendCullingCuratorCondition` and its parity test stay for the scope.

Owner answered on 2026-12-07: visitors are guests (not logged in), whatever their culling rights. `hidden_from_visitors` therefore hides rejects from guests only. Consequence for `hidden_from_everyone`: the browser can only hide a reject it can identify, so the server also leaves rejects out for logged-in users who do not receive the album's culling values under Q-129-32's setting; those who receive them get them and the Show rejected toggle.

### ~~Q-129-34~~ — Which culling parts are Pro

**Context.** Q-129-28 A (owner, 2026-12-07: "the visibility of the rejection etc. is not dependent on Pro or not, only the application of the culling and colour status") made reading, filtering, searching and hiding work on every edition and moved `rejected_photos_visibility` to level 0. Answering the new `culling_visibility` setting (Q-129-32), the owner wrote "culling_visibility => Pro edition" and "anything culling related is Pro".

**Option A (recommended): the culling settings are Pro; their stored values apply on every edition.**
- Idea: `culling_visibility` and `rejected_photos_visibility` are level 2 and in `ConfigIntegrity::PRO_FIELDS`: only a Pro instance changes them. Writing stays Pro (Q-129-28). Reading, filters, search tokens and hiding follow the stored settings whatever the edition; a never-Pro instance keeps the defaults (`editor`, `shown`) and has no values to show.
- Pros: both owner statements hold; a lapsed licence neither exposes hidden rejects nor hides the values; no edition check returns to the read paths.
- Cons: a non-Pro admin cannot turn hiding off for rejects stored before the licence lapsed.

**Option B: every culling part is Pro again (reverts Q-129-28, as Q-129-14 B).**
- Idea: without Pro, no culling values in resources or the ratio tier, no filters or badges, `label:`/`cull:` are plain text, nothing is hidden; both settings level 2.
- Pros: one rule, no Pro, no culling.
- Cons: a lapsed licence exposes the rejects the owner hid; edition checks return to `canSeeCulling`, `RejectedPhotosScope`, the parser and the v8 badges and filters.

Owner selected A on 2026-12-07. `culling_visibility` and `rejected_photos_visibility` are level 2 and in `ConfigIntegrity::PRO_FIELDS`; their stored values apply on every edition. Amends the setting part of Q-129-28 (level 0 → 2).

### ~~Q-129-35~~ — Culling values lost by a move or merge

**Context.** `AlbumRowValues::carriedFrom()` carries the highlight always and cull status and colour label only when the user receives the source album's culling values (Q-129-21 B, FR-129-10). It filters values, never photos: album move only reparents, merge reads every `photo_album` row of the origins, photo move and copy take the request's ids. A photo move deletes the source row and a merge deletes the origin albums, so a user who may move a source's content without receiving its culling values (`grants_move` without edit, under `culling_visibility = editor`) wipes them. A copy keeps the source row. The owner: "moving / copying albums should copy all the photos, not a subset of that album". The `CAN_ACCESS` half of the filter is always true for these callers (copy checks it, move and merge need move rights).

**Option A (recommended): carry everything when the source row goes; filter only copy.**
- Idea: move and merge carry all three values; copy carries cull status and colour label only for a user who receives the source's values; the highlight `CAN_ACCESS` check goes.
- Pros: no culling work is ever lost; copy, the only operation that duplicates values, still cannot reveal them.
- Cons: a mover who does not receive the source's values finds them in the destination (they held move rights, and for a merge delete rights, on the source).

**Option B: carry everything in every operation.**
- Pros: one rule, no filter, `carriedFrom()` becomes `of()`.
- Cons: a user who may only view the source copies its photos into their own album and reads its rejects and colours there.

**Option C: keep the filter (today).**
- Pros: no value ever reaches someone `culling_visibility` leaves out.
- Cons: a move or merge by such a user wipes the values.

Owner answered on 2026-12-08: "carry everything, irrespective of the cull status etc.; however we do not overwrite". Move, copy (with `from_id`) and merge carry all three values whoever runs them, superseding Q-129-21 B for the values (the 403 on an inaccessible `from_id` stays). A destination row that already exists keeps its values: the carried values only fill rows the destination did not have, reversing "the source row wins" of FR-129-10. Among several merge origins, the first listed still wins for a photo the target did not hold. `AlbumRowValues::carriedFrom()` goes.

### ~~Q-129-36~~ — A highlight visibility setting again

**Context.** FR-129-20 removed `photos_star_visibility` (`anonymous`, `authenticated`, `editor`; level 2), which decided who sees and sets the highlight; setting it became the `grants_highlight` album right (Q-129-03 D, Q-129-11 A). Today `is_highlighted` reaches anyone who sees the photo (`PhotoResource`, the ratio tier `is_highlighteds[]`), while the ⚑ flag and the highlighted filter show only to users with `can_highlight` or `can_edit` (`photoFlags.ts`, `PhotoThumbPanelControl.vue`). Culling now has `culling_visibility` with the same levels (Q-129-32 B). The owner proposes giving the highlight a visibility setting again.

**Option A (recommended): `highlight_visibility` for reading only, as `culling_visibility`.**
- Idea: config `highlight_visibility` (`anonymous`, `authenticated`, `editor`; default `editor`, the former default; level 2 like its predecessor, applied on every edition) decides who receives `is_highlighted` (a regular album's row; others get `false`) and sees ⚑ and the highlighted filter; admins always. One enum for both settings (`CullingVisibility` renamed, e.g. `VisibilityLevel`) and the same `CullingReach`-style resolution. Setting the highlight stays `grants_highlight` or edit.
- Pros: one rule shape for highlight and culling; the owner controls whether visitors see what is highlighted, as before Feature 129.
- Cons: under `editor`, a `grants_highlight` holder without edit toggles a flag they do not see (as culling accepted); an album sorted by highlight, its flag buckets, its covers and the Highlighted smart album still reveal which photos are highlighted.

**Option B: restore `photos_star_visibility` for seeing and setting.**
- Pros: exactly the pre-129 behaviour.
- Cons: two rules decide who may highlight (the setting and `grants_highlight`), and the conversion of migration `100003` would have to be undone or reconciled.

**Option C: no setting (today).**
- Pros: nothing to build.
- Cons: the field reaches everyone; only the flag is hidden from non-highlighters.

Owner selected A on 2026-12-08: `highlight_visibility` (`anonymous`, `authenticated`, `editor`; default `editor`; level 2, applied on every edition), one enum shared with `culling_visibility`; setting the highlight stays `grants_highlight` or edit. How it is enforced: Q-129-37.

### ~~Q-129-37~~ — Enforcing `highlight_visibility`

**Context.** Q-129-36 A says the setting decides who receives `is_highlighted`. On master, `photos_star_visibility` was display only: `is_highlighted` went to everyone, `InitConfig` sent the setting, `AlbumPolicy::canHighlight` answered `anonymous`/`authenticated` and left `editor` to the front end's `can_edit` on the current view. Enforcing it on the server means a highlight flag through every `PhotoResource` producer (10 call sites, the batch helper among them: album listing, map and Flow through it; edit, rotate, rate, search, timeline, tag albums, Frame, MCP, moderation) and the ratio tier, the plumbing just removed for culling from the map, Frame and Flow; and sort order, flag buckets, covers and the Highlighted smart album reveal highlights anyway.

**Option A (recommended): display only, as before Feature 129.**
- Idea: the album rights carry `can_see_highlight` (the level resolved as for culling; `editor` = `CAN_EDIT` on the view, `may_edit` for smart albums; admins always); v8 shows the ⚑ thumbnail flag and the highlighted filter on that right instead of `can_highlight || can_edit`; the Dock and menu toggles stay on `can_highlight`, whose holders see the state they set. `is_highlighted` keeps reaching everyone who sees the photo.
- Pros: one right, no producer plumbing; highlighters always see what they toggle; honest about what sorting and covers reveal; the behaviour users had before Feature 129.
- Cons: the value stays readable in the API for anyone who sees the photo.

**Option B: on the server.**
- Idea: every producer passes a highlight flag like `shows_culling`; non-receivers get `false` in `PhotoResource` and `is_highlighteds[]`.
- Pros: the value does not reach non-receivers through the photo fields.
- Cons: a flag through 10 call sites and the ratio tier; sort order, buckets, covers and the Highlighted smart album still reveal highlights; under `editor` a `grants_highlight` holder without edit toggles a flag they cannot see.

Owner selected A on 2026-12-08: display only, through the album right `can_see_highlight`. `CullingVisibility` and `CullingReach` are renamed `VisibilityLevel` and `VisibilityReach`, shared by both settings. On upgrade `highlight_visibility` takes the value of `photos_star_visibility` (Q-129-38).

### ~~Q-129-38~~ — Merging the feature's migrations

**Context.** Feature 129 has five migrations: `100001` (`photo_album` columns), `100002` (`grants_highlight`, `grants_cull` on `access_permissions`), `100003` (converts `photos_star_visibility` into grants, then deletes the row), `100004` (`rejected_photos_visibility`), `2026_12_07_000001` (`culling_visibility`); `highlight_visibility` (Q-129-36) needs a row too. Nothing is released. `photos_star_visibility` has the same values and level as `highlight_visibility`.

**Option A (recommended): three migrations.**
- Idea: `100002` adds the grant columns, converts `photos_star_visibility` into grants and renames its row to `highlight_visibility` with the new description, keeping the value; `100004` adds `rejected_photos_visibility` and `culling_visibility`; `100001` unchanged. `2026_12_06_100003_convert_photos_star_visibility_to_grants.php` and `2026_12_07_000001_add_culling_visibility_config.php` are deleted.
- Pros: one migration per concern; an upgraded instance keeps who saw highlights (`anonymous` stays `anonymous`) instead of starting at `editor`.
- Cons: databases that already ran them (the owner's dev database, the SQLite test database) need the changed migrations rolled back and rerun, or a manual fix.

**Option B: fold the config migrations only.**
- Idea: `culling_visibility` joins `100004`; a new migration adds `highlight_visibility` at `editor`; `100002`/`100003` stay.
- Pros: the grant conversion is untouched.
- Cons: four migrations; upgraded instances start at `editor` whatever `photos_star_visibility` said.

**Option C: no merge; a new migration for `highlight_visibility`.**
- Pros: nothing that already ran changes.
- Cons: six migrations; same upgrade loss as B.

Owner selected A on 2026-12-08 and approved deleting `database/migrations/2026_12_06_100003_convert_photos_star_visibility_to_grants.php` and `database/migrations/2026_12_07_000001_add_culling_visibility_config.php`.

### ~~Q-129-39~~ — `VisibilityReach` as a policy

**Context.** `App\Enum\VisibilityReach::of(?User, VisibilityLevel)` turns a level into ALL, NONE or EDITABLE for one viewer: admins all, guests none unless `anonymous`, users all or the albums they may edit. That is an authorization rule, kept in an enum. `AlbumPolicy::canSeeCulling()`, `AlbumPolicy::canSeeHighlight()`, `CullingValueStrategy` and `RejectedPhotosScope` each match on it, and `CullingVisibilityParityTest` copies the match to build its expected SQL. `AlbumQueryPolicy::appendEditableCondition()` already handles admins (no condition) and guests (`1 = 0`). `hidden_from_visitors` gives the same reach as the `authenticated` level.

**Option A (recommended): the rule in the two policies, with `canSeeRejected`, the enum deleted.**
- Idea (owner 2026-12-08: name the reject rule `canSeeRejected`):
  - `AlbumPolicy`: `canSeeCulling()` and `canSeeHighlight()` each match on their level directly (`anonymous` true, `authenticated` logged in, `editor` `canEdit()`), no shared helper (owner 2026-12-08: a helper for two functions adds complexity); the private `visibilityOf()` goes too, each reads its config inline as `canReadMetrics()` reads `metrics_access`. New ability `CAN_SEE_REJECTED`, `canSeeRejected(?User, ?AbstractAlbum)`: the album is accessible and `shown` → true, `hidden_from_visitors` → logged in, `hidden_from_everyone` → `canSeeCulling()`.
  - `AlbumQueryPolicy`: `appendCanSeeCullingCondition(BaseBuilder, ?User, string $album_id_column)`, the SQL twin of the level part of `canSeeCulling()` (`anonymous` nothing, `authenticated` `1 = 0` for guests, `editor` `appendEditableCondition()`). Search makes one call to it.
  - `RejectedPhotosScope` is the SQL twin of `canSeeRejected()`: it returns early when the viewer sees every reject (admins, `shown`, a logged-in user under `hidden_from_visitors`, a `culling_visibility` that reaches them in every album), otherwise keeps `cull_status <> -1`, plus `OR <can see culling>` under `hidden_from_everyone`.
  - `CullingVisibilityParityTest` runs `appendCanSeeCullingCondition()` against `canSeeCulling()`; a new parity test runs `RejectedPhotosScope` against `canSeeRejected()` at every setting.
  - Deleted: `app/Enum/VisibilityReach.php`, `tests/Unit/Enum/VisibilityReachTest.php`.
- Pros: authorization lives only in policies; three see abilities side by side (`canSeeCulling`, `canSeeHighlight`, `canSeeRejected`); the two that filter rows (`canSeeCulling`, `canSeeRejected`) each have their SQL twin and a parity test (`canSeeHighlight` is display only, Q-129-37); the four matches go.
- Cons: `canSeeRejected()` has no runtime caller (a viewer who may not see rejects never receives them, so no controller and not the front end asks); it is the reference the SQL is tested against. The early return in `RejectedPhotosScope` is needed because Laravel drops an empty where group.

**Option B: `of()` moves into `AlbumQueryPolicy`, the enum stays as a value.**
- Pros: smallest change; the enum no longer knows about users.
- Cons: the four matches stay; `AlbumPolicy` asks the SQL policy for a decision that is not SQL.

**Option C: as now.**
- Pros: nothing to do; `of()` is pure and unit-tested.
- Cons: an authorization rule outside the policies, repeated as a match at every caller.

Owner on 2026-12-08: no `meetsLevel` and no `visibilityOf()` (a helper for two functions adds complexity), then "get rid of it then and replace the RejectedPhotoScope with the enum match". `app/Enum/VisibilityReach.php` and `tests/Unit/Enum/VisibilityReachTest.php` deleted with the owner's approval. `canSeeCulling()`, `canSeeHighlight()` and `CullingValueStrategy` match on `VisibilityLevel`; `RejectedPhotosScope` reads its setting as a level (`shown` = `anonymous`, `hidden_from_visitors` = `authenticated`, `hidden_from_everyone` = `culling_visibility`) and matches on it, admins first. No `appendCanSeeCullingCondition()` (two callers, which differ: search ANDs, the scope ORs with `cull_status`); `canSeeRejected()` not added, since nothing would call it at runtime. `CullingVisibilityParityTest` now runs the real SQL of both callers against `canSeeCulling()`.

### ~~Q-129-40~~ — Colour buttons next to the star rating

**Context.** Owner 2026-12-09: "Move the colour selection on the right of the rating selection on the photo view." The four colour buttons sit in the Dock (top, with highlight, ✓, ✕), shown on `can_cull` (Pro and the album right). The stars are `PhotoRatingOverlay` (bottom centre), shown only when `rating_enabled` gives the photo a rating, `rating_photo_view_mode` is not `never`, the photo is not a video (the zone would swallow the native seek bar), details are closed and the photo is not zoomed; in `hover` mode it fades like the Dock. Keys `6`–`9` set labels in every case.

**Option A (recommended): next to the stars when they show, in the Dock otherwise.**
- Idea: `PhotoRatingOverlay` renders the colour buttons to the right of the stars (the stars stay centred) on `can_cull`; the Dock shows them only when the overlay does not.
- Pros: never lost (ratings off, `never`, videos); one rule, the overlay's own visibility; the stars do not move.
- Cons: the buttons have two homes, so a curator with ratings off still finds them at the top.

**Option B: always in the bottom zone, alone when there are no stars; the Dock for videos only.**
- Pros: one place for photos whatever the rating settings.
- Cons: the bottom zone gets its own visibility rules (shown for colours alone, still off on videos), so more logic in the overlay; still two homes because of videos.

**Option C: only next to the stars; no colour buttons in the photo view otherwise.**
- Pros: simplest, one place.
- Cons: with ratings off, `never`, or on videos, labels are set only with the keys `6`–`9` (or the album's context menu).

Owner on 2026-12-09: "B but no colouring on the video view". The colour buttons leave the Dock for good: `PhotoRatingOverlay` shows them to the right of the stars (the stars stay centred), alone and centred when the stars do not show, never on videos (keys `6`–`9` only). In the same message the owner asked for a border in the label's colour around the photo view's content (UI-129-09).

### ~~Q-129-41~~ — What the culling on/off setting turns off

**Context.** Owner 2026-12-09: "an extra setting which enables/disables the culling/colour functionalities", in the Pro category. Today the edition decides alone (Q-129-28 A): without Pro nobody sets values (`Photo::cull` and `Photo::colourLabel` answer 402, `can_cull` false, controls and the `grants_cull` checkbox hidden, `grants_cull: true` refused), while reading runs on every edition: the users `culling_visibility` names receive the stored values, with badges, filters and `label:`/`cull:` tokens, and `rejected_photos_visibility` hides rejects. The automatic cover skips stored rejects on every edition (Q-129-26 A). Highlight is a separate concept (Q-129-05) and stays out of the switch in every option. Working name: `culling_enabled`, boolean, level 2, in `ConfigIntegrity::PRO_FIELDS`; its stored value applies on every edition like the other culling settings (Q-129-34 A), and writing still needs Pro.

**Option A (recommended): off turns the whole culling feature off, reading and hiding included; stored values kept.**
- Idea: with the switch off, `AlbumPolicy::canCull()` and `canSeeCulling()` are false for everyone, admins included: the write endpoints are refused, `cull_status` and `colour_label` go out as `null`, so no badges, filters or Show rejected toggle; the `label:`/`cull:` tokens match nothing (`CullingValueStrategy`); `RejectedPhotosScope` and `AlbumConfig` read the hide setting as `shown`; v8 hides the Dock buttons, colour buttons, culling keys, context-menu entries, keybindings-help rows and the `grants_cull` checkbox (sent false, `true` refused as without Pro, Q-129-25 A). `InitConfig` carries the switch for v8. Move, copy and merge keep carrying stored values; the automatic cover keeps skipping stored rejects, so no stats recompute when the switch changes (as Q-129-26 A). A change of the switch flushes photo listings and album listings (rights and values change).
- Pros: off means gone: nothing culling-related is sent or shown on an instance that does not cull; one check in the policy and in the two SQL callers.
- Cons: a reject stored before the switch went off still never becomes the automatic cover, with nothing on screen to say why; turning the switch off while rejects are hidden shows them to visitors again.

**Option B: off only stops setting values, as a lapsed Pro does today.**
- Idea: every `isPro()` gate of the write side becomes "Pro and the switch on"; reading, filters, search tokens and hiding keep running on stored values.
- Pros: smallest change; rejects stay hidden from visitors whatever the switch.
- Cons: albums with stored values keep their badges and filters, so "disabled" is not off; the only way to stop sending stored values is `culling_visibility = editor`.

**Option C: v8 display only.**
- Idea: the switch hides the culling controls, badges and filters in v8; the API is unchanged.
- Pros: no server change.
- Cons: the API still accepts writes and sends values; v7 and MCP ignore it; a setting that the server does not enforce.

Owner selected A on 2026-12-09 ("A A A" for Q-129-41 … 43). The switch is `culling_enabled`.

### ~~Q-129-42~~ — Default of the culling on/off setting

**Context.** The switch of Q-129-41 is level 2, so only a Pro instance changes it. The other Pro module switches start off (`album_enhanced_display_enabled`, `webshop_enabled`).

**Option A (recommended): off (`0`).**
- Pros: opt-in like the other Pro modules: an upgraded Pro instance shows no new menu entries, keys or grant checkbox until the admin turns culling on; a non-Pro instance, which cannot change the switch, never has culling on unless it had Pro.
- Cons: a Pro admin has to find the switch before using the feature.

**Option B: on (`1`).**
- Pros: Pro instances get the feature on upgrade; on a non-Pro instance nothing changes, since no value can be set there.
- Cons: every Pro instance gets the new controls without asking; an instance whose Pro lapsed cannot turn the switch off.

Owner selected A on 2026-12-09.

### ~~Q-129-43~~ — Which settings move to the Pro category

**Context.** The feature's three settings are level 2 (in `ConfigIntegrity::PRO_FIELDS`) and sit in category `Gallery`: `culling_visibility` (order 9), `rejected_photos_visibility` (order 10), both added by migration `100004`, and `highlight_visibility` (order 10), the renamed `photos_star_visibility` row of migration `100002`, which lived in `Gallery`. Category `Mod Pro` (shown as "Pro") holds the Pro modules: enhanced album header, webshop, live metrics. A setting's `required_keys` makes the v8 settings page grey it out while the named switch is off (`ConfigGroup.vue`). Nothing is released, so `100004` can be edited in place as in Q-129-38; the dev database then needs its rows moved by hand or the migration rerun.

**Option A (recommended): the switch, `culling_visibility` and `rejected_photos_visibility` in `Mod Pro`; `highlight_visibility` stays in `Gallery`.**
- Idea: `100004` adds the switch first and files the two settings under `Mod Pro` with `required_keys = culling_enabled`.
- Pros: the Pro page shows the culling module as one block, its settings greyed out while it is off; highlight, which works on every edition, stays next to the other gallery settings, where `photos_star_visibility` was.
- Cons: `highlight_visibility` is Pro to change yet not on the Pro page.

**Option B: as A, plus `highlight_visibility` in `Mod Pro` (without `required_keys`: highlight does not depend on the switch).**
- Pros: every Pro-only setting of the feature on one page.
- Cons: the setting for an every-edition feature filed under Pro; it moves away from where upgraded users knew `photos_star_visibility`; `100002` changes as well.

Owner selected A on 2026-12-09.

### ~~Q-129-44~~ — Visual effect for pick and reject in the photo view

**Context.** Owner 2026-12-09: "When Caps Lock is active, when flagging a photo with X U or P, we should switch to the next one automatically. Similarly we should have a visual effect that tells us that the photo has been Rejected or picked." Today the photo view shows the cull status only in the Dock (filled ✓ or ✕ button), which fades in `hover` mode and is not shown to users without `can_highlight`/`can_cull`; thumbnails carry the ✓ badge and the dimmed ✕. With the advance (Q-129-45) the flagged photo leaves the screen at once, so its new status is never seen there.

**Option A (recommended): a short confirmation over the photo.**
- Idea: each time a cull status is set in the photo view (key or Dock button), a large icon appears in the centre and fades in about 0.8 s: green ✓ for picked, red ✕ for rejected, grey ⊘ for cleared (`u`). It belongs to the action, not the photo, so it keeps fading over the next photo after an advance. No effect in the grid, whose thumbnails already change.
- Pros: confirms the key press even when the photo changes; nothing lasting on the photo; small (one overlay component fed by `useCulling()`).
- Cons: once it has faded, the status of the photo on screen is again only in the Dock.

**Option B: a lasting badge.**
- Idea: while the open photo is picked or rejected, a ✓ or ✕ badge sits in a corner of the photo (as on thumbnails), shown to whoever receives the culling values; no animation.
- Pros: the status of the photo on screen is always visible.
- Cons: with the advance the flagged photo is gone at once, so the badge never confirms the press; one more element over the photo.

**Option C: both.**
- Pros: confirmation of the press and the lasting status.
- Cons: two elements to build and place (corner badge next to the overlay controls, which already hold the Dock, the stars and the colour buttons).

Owner selected B on 2026-12-09 ("B B + rating numbers"). The badge sits top-left of the photo area (top-right in RTL), where the thumbnails carry theirs; the other corners hold the title overlay and the Dock and stars are centred (placement chosen locally). Hidden in a slideshow.

### ~~Q-129-45~~ — What advances with Caps Lock on

**Context.** Same request. In the photo view `p` picks, `x` rejects, `u` clears (FR-129-12); the colour keys `6`–`9` toggle a label; the Dock has pick and reject buttons. Nuxt UI matches the letters case-insensitively, so the keys already work with Caps Lock on; the handler receives the event, whose `getModifierState("CapsLock")` tells whether Caps Lock is on. Writes go to the server first, then the stores are patched and the neighbours relinked, so the next photo after a hidden reject is the next one shown (FR-129-18). Lightroom's auto-advance (Caps Lock) also covers ratings and colour labels.

**Option A (recommended): `p`, `x`, `u` in the photo view, once the server accepts.**
- Idea: with Caps Lock on, after a successful `p`, `x` or `u` in the photo view, open the next photo (the same as the right arrow); at the last photo stay. On error the toast shows and the view stays. Colour keys, Dock clicks and the grid do not advance. The keybindings help gains a "Caps Lock: next photo after p, x, u" row.
- Pros: exactly what was asked; a failed write never skips a photo silently.
- Cons: colour labelling still needs the arrow key after each photo.

**Option B: A, plus the colour keys `6`–`9`.**
- Pros: the Lightroom habit for labels too.
- Cons: a colour key on a photo that already has that colour clears it and still advances.

**Option C: A, plus the Dock's pick and reject buttons.**
- Pros: mouse users get the same flow.
- Cons: Caps Lock is a keyboard state; a click that moves on can surprise.

Owner selected B on 2026-12-09, plus the rating keys `0`–`5`: they advance too, on every edition and whatever `culling_enabled`, since rating is not culling. The keybindings help shows the Caps Lock row in the photo section always.

