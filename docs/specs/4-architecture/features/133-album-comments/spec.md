# Feature 133 – Album Comments

| Field | Value |
|-------|-------|
| Status | Implemented (#5132; ADR-133-01) |
| Last updated | 2026-12-18 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #133 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

Users discuss an album through comments. A comment always belongs to one regular album and may refer to one photo of that album. In the v8 album view the comments open in the left column, in place of the album tree, closed by default; in the photo view the same panel shows only the comments that refer to the open photo. Comments are a Pro feature, turned on for the instance, then for every album by default or per album, written by logged-in users (guests only behind a setting, off by default). Authors edit and delete their own comments; admins delete any comment, up to 500 at once, with Shift range selection, from the Moderation page or from the panel. Layers: a migration (table, album column, settings), a model, `AlbumPolicy` and the album rights resource, API v3 read endpoints, API v2 write endpoints, the v8 album view, photo view, album edit drawer and Moderation page. v7, API v2 resources and MCP tools are unchanged.

Clarifications Q-133-01 … 12 are resolved (owner 2026-12-15 and 2026-12-17); their history is in [open-questions.md](open-questions.md). Who reads and who writes is recorded in [ADR-133-01](../../../6-decisions/ADR-133-01-comment-read-write-rights.md).

## Owner requirements (2026-12-15)

- R1: comments are a Pro feature.
- R2: writing a comment requires an account. Guests may write only when a setting allows it; that setting is off by default.
- R3: the comment panel is on the left and closed by default.
- R4: comments are a setting of each album, which turns the feature on or off for that album.
- R5: a comment always belongs to an album. Smart albums take no comments.
- R6: a comment may refer to a photo ("reference").
- R7: with a photo open, the panel can be shown on the left and then lists only the comments that refer to that photo.
- R8: an admin can delete any comment, several at once (up to 500), choosing them with Shift range selection.
- R9: v8 only.

## Owner requirements (2026-12-17)

- R10: a comment written on a photo also shows in the album view when going back to it.
- R11: the comment list looks like a chat: bubbles pointing right for the current user's comments, left for other people's.
- R12: the album setting takes three values, Default (`NULL`), On, Off: an instance toggle and a per-album override. `comments_enabled` stays the instance off switch; a new `comments_default` gives the value of albums on Default (Q-133-12 B).
- R13: Escape in the comment box takes the focus out of it.
- R14: in the album view and the photo view, `c` opens and closes the comments.
- R15: the album view toggle keeps only the comments without a photo (it kept only those on photos).
- R16: guest comments can be controlled per album too: the instance keeps its guest off switch, a new `comments_guest_default` gives the value of albums on Default, and albums choose Default / On / Off for guests (Q-133-13 A).
- R17: authors edit and delete their own comments only during the 10 minutes after posting; admins delete any comment at any time.

## Goals

- G1: users with access to an album where comments are on read and write comments in the left column of the v8 album view.
- G2: with a photo open, the panel lists and writes the comments of that photo.
- G3: admins turn comments and guest comments on or off for the instance and choose whether albums take comments, and guest comments, by default; album editors choose Default, On or Off per album, for comments and for guests.
- G4: authors edit and delete their own comments; admins delete any comments, one or up to 500 at once.
- G5: the album rights tell v8 whether the user may read and write comments in the album.

## Non-Goals

- N1: v7 UI, API v2 album or photo resources, MCP tools (R9).
- N2: comments on smart albums, the root album, Unsorted, tag albums and person albums (R5, Q-133-04).
- N3: notifications (mail, webhook, in-app) of new comments.
- N4: reactions, mentions, attachments, rich text or Markdown; threads or a stored link between a reply and the comment it answers (a reply is a plain comment, FR-133-14, Q-133-11).
- N5: comments on a photo outside an album (R5).
- N6: pre-moderation (comments held for approval, Q-133-09).
- N7: exporting comments (album download, RSS, embed, sitemap).
- N8: album owners deleting other people's comments in their albums (Q-133-06); admins editing other people's comments.

## Design decisions (lightweight, noted here per AGENTS.md)

- D1: Pro means `Status::PRO_EDITION` or higher (Pro, Signature): routes carry `support:pro`, settings are level 2 under `Mod Pro`. When the licence lapses, stored comments and switches are kept; nobody reads or writes comments and v8 hides the panel.
- D2: content is plain text, 1 … 2000 characters after trimming, line breaks kept. It is never rendered as HTML (text interpolation only, no `v-html`); links are not made clickable.
- D3: reads go through API v3 (GET), writes through API v2, as the rest of v8 does (API v3 has no write routes).
- D4: comment ids are auto-increment integers (a deletion list of 500 ids stays small).
- D5: the panel lists comments oldest first, the writing box at its bottom; it loads the 50 newest first and older ones on demand ("Show older").
- D6: a comment written from the photo view refers to the open photo. One written from the album view refers to none, unless it is a reply to a comment that refers to a photo (FR-133-14, Q-133-10). There is no photo picker.
- D7: one open state for the comment panel, shared by the album view and the photo view: open it on the album and it is still open when a photo opens, and the other way round. A page load starts closed (R3).
- D8: "left" is the start side: mirrored for right-to-left locales, as `AlbumNavPanel` uses `inset-s`. In the photo view the panel sits on the start side, the details and Lightroom drawers stay on the end side.
- D9: deleting an album deletes its comments; deleting a user deletes the comments they wrote (foreign keys `ON DELETE CASCADE`). The album delete runs with foreign key checks off, which on MySQL/MariaDB also turns the cascade off, so it deletes the album's comments explicitly (`AlbumsToBeDeletedDTO::executeDelete`, as for `tracks`).
- D10: turning comments off for an album, or for the instance, hides its comments (read and write) and keeps them; turning them on again shows them. Turning `comments_default` off does the same for the albums left on Default. For guests alike: `comments_guest_enabled` off, `comments_guest_default` off for albums on Default, or an album's guest choice Off hides the comments from guests and keeps them.
- D11: the panel opens from a button in the album header and from a button in the photo header, and with `c` in both views (R14) where the reader may read comments. Like the other panel keys, `c` waits while a box is typed in or a modal is open. The keyboard help lists it in the album and photo lists where albums may have comments (Pro with `comments_enabled` on).
- D12: the delete endpoint takes 1 … 500 distinct ids; 501 or more is a validation error (422), nothing deleted.
- D13: guests cannot edit or delete their comments (nothing ties a guest to a comment across requests); only admins delete them.
- D14: only the author edits a comment, and only its content (the photo reference never changes). `edited_at` is set and v8 shows "(edited)". Only during the 10 minutes after posting (D23).
- D15: the panel's selection mode (FR-133-12) is shown to admins only and selects among the comments loaded in the panel.
- D16: the left column shows the album tree or the comments, never both (Q-133-01). Opening comments replaces the tree; closing comments shows the tree again if it was open before; opening the tree closes comments.
- D17: the "Only comments without a photo" toggle (FR-133-07, R15) keeps the comments that refer to no photo. It filters on the server, so paging stays right; it is off on every panel open and does not exist in the photo view.
- D18: only guest posts are throttled (FR-133-05); logged-in writers are not.
- D20: admins list (API-133-04) and delete every stored comment on Pro, whatever `comments_enabled` and the album switches, so spam can be cleared after comments are turned off; authors edit and delete only while they may still write in the album, and only during the 10 minutes after posting (D23, FR-133-10, FR-133-13).
- D19: merging albums moves the comments of the merged albums to the target album (the merge deletes them, D9 would delete their comments); their photo references stay valid, the photos move along.
- D21: the panels of one album share their writes (R10). The album column stays mounted under the photo view, so a comment written, edited or deleted in one panel is applied at once to every other panel of the same album, without a request; each keeps only what its scope lists (that photo's comments, or "Only comments without a photo").
- D22: comments are chat bubbles (R11). The reader's own comments (`CommentResource::$is_own`: the logged-in author) sit on the end side with their tail pointing to the end; other people's sit on the start side, tail to the start. Mirrored in right-to-left locales, as D8. A guest's comments are always other people's, as nothing ties a guest to a comment (D13). The author line and the actions sit with their bubble. The photo of a comment (FR-133-07) sits beside its bubble on the side away from the tail: before the reader's own bubbles, after other people's.
- D23: the author's 10 minutes (R17). A logged-in author edits and deletes their comment during the 10 minutes after its `created_at`; an edit does not restart them. The 10 minutes are fixed in the code (`CommentAuthorship::CHANGE_MINUTES`), not a setting. Admins delete any comment at any time (D20), their own included; they edit their own only during the 10 minutes, like every author. `CommentResource::$changeable_seconds` gives v8 the whole seconds left of the 10 minutes when the response is built, on the reader's own comments (`null` on the others, 0 once they are over). v8 turns them into a deadline on the browser's own clock as soon as the response arrives, so a browser clock that is off does not count, only the network delay; a write replayed later in another panel (D21) keeps the deadline it got on arrival (Q-133-15 A). The edit action, and for non-admins the delete action, go away at that moment without a reload. An editor already open stays; a save after the end is refused (403) and shows the usual save error.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-133-01 | Edition. | Every comment endpoint carries `support:pro`; the album rights (FR-133-11) are false without Pro; the comment settings are level 2 (D1). | — | Without Pro the endpoints answer as `support:pro` does for other Pro routes. | — | R1. |
| FR-133-02 | Instance settings. | Category `Mod Pro`, level 2, in `SettingsController::V8_CONFIGS` (R9). `comments_enabled` (`0\|1`, default `0`): off turns comments off for every album, reading included, stored comments and album switches kept (D10). `comments_default` (`0\|1`, default `0`, `required_keys = comments_enabled`): albums on Default take comments when on (FR-133-03). `comments_guest_enabled` (`0\|1`, default `0`, `required_keys = comments_enabled`): the instance off switch for guests; off, guests read and write nowhere; on, where the album lets them in (FR-133-03, FR-133-05, FR-133-07). `comments_guest_default` (`0\|1`, default `0`, `required_keys = comments_guest_enabled`): albums whose guest choice is Default let guests in when on. | `type_range` checked by `Configs::sanity()`. | — | — | R2, R12, R16; Q-133-05 A; Q-133-12 B; Q-133-13 A. |
| FR-133-03 | Album switch. | `base_albums.is_comments_enabled` nullable boolean, default `NULL`: Default (`NULL`) follows `comments_default`, On (`true`) and Off (`false`) override it; `comments_enabled` off still stops every album (FR-133-02). Users who may edit the album (`AlbumPolicy::CAN_EDIT`) choose Default / On / Off in the v8 album edit drawer through `PATCH /api/v2/Album` (`UpdateAlbumRequest`, applied only when the key is sent, `null` included, as `is_date_scrubber_enabled`); `EditableBaseAlbumResource` returns it. The choice is shown for regular albums only, on Pro with `comments_enabled` on. Off, or Default with `comments_default` off: comments hidden and kept (D10). Guests: `base_albums.is_guest_comments_enabled` nullable boolean, default `NULL`: Default follows `comments_guest_default`, On and Off override it; `comments_guest_enabled` off still keeps guests out everywhere (FR-133-02). Same editors, request (`_provided` flag) and resource; the "Guest comments" choice is shown next to the comments choice on Pro with `comments_enabled` and `comments_guest_enabled` on. It only concerns guests: logged-in readers and writers follow the comments choice alone. | Boolean or `null`. On needs Pro (`BooleanRequireSupportRule`) and `comments_enabled` (`BooleanRequireConfigRule`), else 422; the guest On also needs `comments_guest_enabled`; Default and Off are always allowed. Only the regular-album update request takes them (FR-133-04). | — | — | R4, R12, R16; Q-133-05 A; Q-133-12 B; Q-133-13 A. |
| FR-133-04 | Album kinds. | Only regular albums (`Album`) take comments. Smart albums, the root, Unsorted, tag albums and person albums never do: no switch, no rights, endpoints answer 422 for their ids. | `album_id` must name a regular album. | — | — | R5; Q-133-04 A. |
| FR-133-05 | Writing a comment (`POST /api/v2/Comment`, API-133-02). | Allowed when the album is a regular album, `comments_enabled` and its switch are on, and the user passes `AlbumPolicy::CAN_COMMENT`: a logged-in user who may access the album, no share permission involved (Q-133-03 A, ADR-133-01); a guest only when `comments_guest_enabled` is on, the album lets guests in (its guest choice On, or Default while `comments_guest_default` is on, FR-133-03) and the guest may access the album. A guest gives a name, 1 … 50 characters after trim, stored in `guest_name`, shown as "<name> (guest)"; no IP address is stored. Guest posts are throttled per IP, 5 per 10 minutes (D18). The row stores the album, the optional photo (FR-133-06), the author (`user_id`, `NULL` for guests), the content (D2). Answers the new comment (DO-133-02). | Content 1 … 2000 characters after trim; `photo_id` per FR-133-06; `guest_name` required for guests and refused (422) from logged-in users. | 403 when the right fails; 422 on validation; 429 when a guest is throttled. | — | R2, R4; Q-133-03 A; Q-133-09 A; ADR-133-01. |
| FR-133-06 | Photo reference. | Optional `photo_id`, which must be a photo of the album (a `photo_album` row for this album and photo) at write time. Set by v8 from the photo view (D6) and by replies (FR-133-14). When the photo leaves the album (moved, removed from it, deleted: every path that deletes its `photo_album` row for this album), the comment is kept and its `photo_id` set to `NULL`; FK `photo_id → photos.id ON DELETE SET NULL` covers the purge of the photo row. | Unknown photo, or photo not in the album → 422. | — | — | R6; Q-133-08 A. |
| FR-133-07 | Reading comments (`GET /api/v3/Albums/{album_id}/comments`, API-133-01). | Allowed when the album is a regular album, `comments_enabled` and its switch are on, and the user passes `AlbumPolicy::CAN_READ_COMMENTS`: a logged-in user who may access the album, or a guest who may access it while the album lets guests in (FR-133-05). With `photo_id`: only the comments that refer to that photo (R7). Without it: every comment of the album; those that refer to a photo carry its id, and v8 shows its thumbnail (taken from the photos it already loaded for the album, an icon otherwise), a click opening the photo. `without_photo=1` keeps only comments that refer to no photo: the album-view toggle "Only comments without a photo" (D17). Oldest first on screen, newest page first on the wire (D5): cursor pagination, 50 per page. | `photo_id` must be a photo of the album, else 422; `without_photo` boolean, ignored with `photo_id`. | 403 when the right fails. | — | R7, R15; Q-133-02 A; Q-133-10 A + toggle; ADR-133-01. |
| FR-133-08 | Comment panel in the v8 album view. | Shown in the left column in place of the album tree (D16), on the start side (D8), closed on page load (R3, D7), opened and closed from an album-header button or `c` (D11). Lists comments (FR-133-07) with author, date, "(edited)" mark and content; header with the "Only comments without a photo" toggle; a writing box at the bottom when the user may write; an empty state otherwise. Shown only when the user may read comments in the album (FR-133-11). On narrow screens it is a slide-over from the start side, like the album tree. | Writing box: submit disabled while empty or over 2000 characters, counter shown near the limit; guest name field for guests (FR-133-05). | Failed load or post: toast, content kept in the box. | — | R3; Q-133-01 A. |
| FR-133-09 | Comment panel in the v8 photo view. | Same panel, same open state (D7), on the start side of `PhotoPanel` (details and Lightroom drawers stay on the end side, D8), opened from a photo-header button, just before the details button, or `c` (D11). Lists only the comments of the open photo (R7) and writes comments that refer to it (D6). Moving to the next or previous photo reloads the list for that photo. No toggle (D17). | As FR-133-08. | As FR-133-08. | — | R7. |
| FR-133-10 | Deleting comments (`DELETE /api/v2/Comment`, API-133-03). | Takes 1 … 500 comment ids (D12) and deletes them in one transaction. Admins may delete any comment, whatever the switches (R8, D20); a logged-in author may delete their own while they may still write in the album and during the 10 minutes after posting (Q-133-06, D23); nobody else, album owners included (N8); guests never (D13). All ids must pass, else nothing is deleted. In the panel each comment the user may delete has a delete action, with confirmation. | 0 or more than 500 ids, duplicates, unknown ids → 422. | 403 if one id fails the check; nothing deleted. | TE-133-01. | R8, R17; Q-133-06 B + author delete. |
| FR-133-11 | Rights sent to v8. | `AlbumRightsResource` gains `can_read_comments` and `can_comment` (`AlbumPolicy::CAN_READ_COMMENTS`, `CAN_COMMENT`): both false without Pro, for album kinds without comments, when `comments_enabled` is off, and when the album is Off, or on Default while `comments_default` is off; for guests, also while `comments_guest_enabled` is off or the album does not let guests in (FR-133-05). `CommentResource::$can_edit` and `$can_delete` tell v8 per comment whether to show the edit and delete actions, and `$changeable_seconds` how long the author's 10 minutes still run (D23). Like the PATCH and DELETE requests, the author's actions also need `CAN_COMMENT` on the comment's album: in the admin listing (API-133-04), an admin's own recent comment in an album that no longer takes comments has `can_edit` false and keeps `can_delete` (D20). | — | — | — | G5. |
| FR-133-12 | Admin bulk deletion, two places (Q-133-07 C). **Moderation page:** a "Comments" tab on the v8 Moderation page lists every comment of the instance, newest first, filterable by album: clicking a row's album title shows only that album's comments, a chip clears the filter (`GET /api/v3/Comments`, API-133-04, 100 per page, "Load more"). A delete shifts the pages: the tab starts again from page 1, offers no "Load more" until it is back, and keeps selected only the rows it lists. When page 1 fails to load, the tab says so with a "Retry" that loads page 1 again, in place of "Load more" and of the empty state. **Comment panel:** a "Select" action in the panel header (admins only, D15) turns on selection mode for the loaded comments. In both, a click toggles one comment and Shift-click selects the range between the last clicked one and this one (R8); a selection is capped at 500 (further items disabled, the bar says so); "Delete selected" asks for confirmation and calls API-133-03 with the selection as it is once confirmed: comments deleted meanwhile in another panel have left it (D21), and nothing is sent when none remain. | Selection over 500 refused in the UI (D12). | Failed delete: toast, selection kept. | TE-133-01. | R8; Q-133-07 C. |
| FR-133-13 | Editing a comment (`PATCH /api/v2/Comment`, API-133-05). | The logged-in author changes the content of their own comment (D14): `content` replaced, `edited_at` set to now; answers the updated comment. In the panel an "Edit" action turns the comment into a text box with Save and Cancel. Admins do not edit other people's comments (N8); guests never (D13). Allowed only while the album still takes comments (FR-133-07 conditions) and during the 10 minutes after posting (D23). | Content per D2. | 403 when not the author, after the 10 minutes, or when comments are off; 404 unknown id. | — | Q-133-06 (author edit); R17. |
| FR-133-14 | Replying. | A "Reply" action, in the album view, on a comment that refers to a photo (in the photo view every comment already refers to it), for users who may write. It shows an "About: [photo] ×" chip above the writing box (× drops it); the comment sent carries that `photo_id`. A reply is a plain comment: nothing links it to the comment answered and the list stays in time order. | As FR-133-05 and FR-133-06 (the photo must still be in the album). | As FR-133-05. | — | Owner 2026-12-15 (Q-133-10); Q-133-11 A. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-133-01 | A comment page answers in a fixed number of queries whatever the album size. | Albums with thousands of comments. | Query count asserted in a feature test (no N+1 on authors or photos); indexes `(album_id, id)` and `(album_id, photo_id, id)`. | DO-133-01. | AGENTS.md. |
| NFR-133-02 | Content and guest names are never interpreted as HTML. | Stored XSS from any writer, guests included. | Vitest renders `<script>` content as text; no `v-html` in the comment components. | D2. | Security baseline. |
| NFR-133-03 | Deleting 500 comments is one request and one transaction. | R8. | Feature test deletes 500 ids in one call. | D12. | R8. |
| NFR-133-04 | The panel is usable from the keyboard and by screen readers. | Accessibility. | Buttons have `aria-label`; the writing box has a label; focus moves to the panel on open and back to its opener on close; selection mode reachable from the keyboard (Space toggles, Shift+Space selects the range); Escape in the writing, guest-name or edit box takes the focus out of the box and goes no further, so the page does not go back nor close the slide-over (R13): the next Escape is the page's, and an Escape that ends an input method composition stays with the box. | Nuxt UI components. | Project practice. |
| NFR-133-05 | Every new string is translated in every shipped locale. | Project practice. | `LangTest` green. | `lang/*`. | Project practice. |
| NFR-133-06 | No comment or author data reaches a reader who may not read comments; `author_name` is the user's display name, falling back to the username only for logged-in readers; otherwise `null`, and v8 shows a generic "User". | Privacy. | Feature tests on the resource as guest and as user. | DO-133-02. | Q-133-02 A. |
| NFR-133-07 | Clearing references when photos leave an album costs one query per album touched, not one per comment. | Moving or deleting thousands of photos (Features 112, 119). | Feature test counts queries on a bulk move. | FR-133-06. | Q-133-08 A. |

## UI / Interaction Mock-ups

### UI-133-01 – Album view, comments open (desktop, left-to-right)

```
+--------------------------------------------------------------------------------+
| ◂  Summer 2026                         [🔍] [💬 Comments] [✎] [⋯]             |
+-----------------------------+--------------------------------------------------+
| Comments        [Select][⇤] |  Summer 2026                                     |
| [ ] Only without a photo    |  42 photos · 3 albums                            |
| --------------------------- |                                                  |
|        [Show older]         |  [ album ] [ album ] [ album ]                   |
| Bob · 13 Dec                |                                                  |
| ◤──────────────────┐ [▣]    |  [ ph ] [ ph ] [ ph ] [ ph ] [ ph ]              |
| │ The second one   │        |  [ ph ] [ ph ] [ ph ] [ ph ] [ ph ]              |
| │ is blurry        │        |                                                  |
| └──────────────────┘        |                                                  |
| [↩ Reply]                   |                                                  |
|      Alice · 14 Dec (edited)|                                                  |
|    ┌──────────────────────◥ |                                                  |
|    │ Lovely light on these│ |                                                  |
|    └──────────────────────┘ |                                                  |
|                     [✎] [🗑] |                                                  |
| --------------------------- |                                                  |
| ┌─────────────────────────┐ |                                                  |
| │ Write a comment…        │ |                                                  |
| └─────────────────────────┘ |                                                  |
|                 [ Send ➤ ]  |                                                  |
+-----------------------------+--------------------------------------------------+
  Reader = Alice. Own comments on the end side, tail ◥ to the end; others on the
  start side, tail ◤ to the start (D22); mirrored right-to-left.
  The column shows comments in place of the album tree (D16); [⇤] closes it.
  [▣] = the comment refers to a photo, beside the bubble away from its tail (D22);
  click opens it (FR-133-07).
  [↩ Reply] only on comments that refer to a photo (FR-133-14).
  [✎] own comments, for 10 minutes (FR-133-13, D23); [🗑] own comments for 10
  minutes, or any for admins.
  [Select] admins only (FR-133-12).
```

### UI-133-02 – Replying from the album view (FR-133-14)

```
| ------------------------- |
| About: [▣] photo   [x]    |   chip: the reply refers to Bob's photo
| ┌───────────────────────┐ |
| │ It looks fine to me…  │ |
| └───────────────────────┘ |
|               [ Send ➤ ]  |
```

### UI-133-03 – Photo view, comments open

```
+--------------------------------------------------------------------------------+
| ←                                               … [ 💬 ] [ ⓘ ] [ share ] [ QR ] |
+---------------------------+----------------------------------------+-----------+
| Comments on this photo [x]|                                        | Details   |
| ------------------------- |                                        | ...       |
| Bob · 13 Dec              |              [  photo  ]               |           |
| The second one is blurry  |                                        |           |
|                           |   ◂                               ▸    |           |
| ------------------------- |                                        |           |
| ┌───────────────────────┐ |                                        |           |
| │ Write a comment…      │ |                                        |           |
| └───────────────────────┘ |                                        |           |
|               [ Send ➤ ]  |                                        |           |
+---------------------------+----------------------------------------+-----------+
  Header: [ 💬 ] opens and closes the comments, just before [ ⓘ ] (details).
  Start side: comments. End side: details / Lightroom drawers (D8).
  ◂ ▸ reload the list for the new photo (FR-133-09).
```

### UI-133-04 – Guest writing box (`comments_guest_enabled` on)

```
| ┌───────────────────────┐ |
| │ Your name             │ |   required, 1 … 50 characters
| └───────────────────────┘ |
| ┌───────────────────────┐ |
| │ Write a comment…      │ |
| └───────────────────────┘ |
|  Shown as "<name> (guest)"|
|               [ Send ➤ ]  |
  ⚠ 429: "Too many comments, try again in a few minutes."
```

### UI-133-05 – Editing a comment

```
| Alice · 12 Dec            |
| ┌───────────────────────┐ |
| │ Lovely light on these │ |
| │ two.|                 │ |
| └───────────────────────┘ |
|        [Cancel] [ Save ]  |
```

### UI-133-06 – Album edit drawer

```
| Comments (?)             Guest comments (?)    |
| [ Default       ▾ ]      [ Default       ▾ ]   |
|   ┌──────────┐                                 |
|   │ Default  │  follows `comments_default`     |
|   │ Enabled  │  On                             |
|   │ Disabled │  Off                            |
|   └──────────┘                                 |
  (?) = the help, in a small card: mouse hover and keyboard focus open it, a tap
  opens and closes it, Escape or a tap outside closes it (Q-133-16 A). Screen
  readers read it from the button.
  Regular albums only, on Pro with comments enabled for the instance (Q-133-12 B).
  Guest comments: beside Comments, only while guest comments are on for the
  instance (Q-133-13 A); its Default follows `comments_guest_default`.
  Same control as the date scrubber's.
```

### UI-133-07 – Panel selection mode (admins)

```
| Comments  12 selected [Cancel] |
| [🗑 Delete selected]           |
| ------------------------------ |
| [✓] Alice · 12 Dec             |
|     Lovely light on these.     |
| [✓] Bob · 13 Dec               |
|     The second one is blurry   |
| [ ] Guest · 13 Dec             |
|     buy cheap …                |
  Click toggles; Shift-click selects the range from the last clicked one.
```

### UI-133-08 – Moderation page, "Comments" tab

```
+------------------------------------------------------------------------------+
| Moderation   [ Pending ] [ History ] [*Comments ]                             |
|                                                                              |
| [Album: Summer 2026 ×]   (shown after clicking an album title)               |
| 37 selected (max 500)                       [ 🗑 Delete selected ]            |
| +---+------------+-----------------+----------+--------+-------------------+ |
| |[■]| Date       | Album           | Photo    | Author | Comment           | |
| +---+------------+-----------------+----------+--------+-------------------+ |
| |[✓]| 14 Dec     | Summer 2026     | [▣]      | Bob    | The second one …  | |
| |[✓]| 14 Dec     | Summer 2026     |          | Alice  | Lovely light …    | |
| |[ ]| 13 Dec     | Wedding         |          | Eve (guest) | buy cheap …  | |
| +---+------------+-----------------+----------+--------+-------------------+ |
|                                [ Load more ]                                 |
+------------------------------------------------------------------------------+
  Click an album title to show only its comments; × on the chip shows all again.
  Shift-click selects the range from the last clicked row.
  At 500 selected, further rows are not added and the bar says so (D12).
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-133-01 | Pro, both switches on, logged-in user with access writes from the album view: stored without photo, listed at the bottom of the panel. |
| S-133-02 | Same from the photo view: stored with the photo; listed in that photo's view only, and in the album view with its thumbnail. |
| S-133-03 | Photo view of a photo with no comments: empty state, writing box shown. |
| S-133-04 | Guest, `comments_guest_enabled` off: rights false, no panel button; GET and POST refused. |
| S-133-05 | Guest, `comments_guest_enabled` on, album accessible: reads; writes with a name, shown "<name> (guest)"; without a name 422. |
| S-133-06 | Album switch off: rights false, panel button absent, GET and POST 403; stored comments back when switched on (D10). |
| S-133-07 | Smart album, root, Unsorted, tag album, person album: no switch, no button, endpoints 422. |
| S-133-08 | Without Pro: rights false, endpoints refused by `support:pro`, album-edit toggle hidden, stored data kept (D1). |
| S-133-09 | `photo_id` not in the album: 422 on POST and GET. |
| S-133-10 | Content empty or over 2000 characters: 422. |
| S-133-11 | Content or guest name with HTML: stored as is, shown as text (NFR-133-02). |
| S-133-12 | Admin deletes one comment from the panel. |
| S-133-13 | Admin deletes 500 comments in one call; 501 ids → 422, nothing deleted. |
| S-133-14 | Non-admin deletes someone else's comment (album owner included): 403, nothing deleted; a list mixing own and others' ids: 403, nothing deleted. |
| S-133-15 | Moderation tab: Shift-click selects a range; selection capped at 500. |
| S-133-16 | Album deleted: its comments are gone (D9). |
| S-133-17 | User deleted: their comments are gone (D9). |
| S-133-18 | Referenced photo moved out of the album, removed from it, or deleted: comments kept, reference cleared; the photo's other albums unaffected (FR-133-06). |
| S-133-19 | Panel open on the album, a photo is opened: panel stays open and shows that photo's comments (D7); next photo reloads the list. |
| S-133-20 | Page reload: panel closed (R3). |
| S-133-21 | Narrow screen: panel is a slide-over from the start side, closable. |
| S-133-22 | 120 comments: first page 50 newest, "Show older" loads the next 50 (D5). |
| S-133-23 | `comments_enabled` off: rights false everywhere, endpoints 403, album-edit toggle hidden, data kept (D10). |
| S-133-24 | Author edits their comment: content replaced, "(edited)" shown. Admin or album owner edits someone else's: 403. |
| S-133-25 | Author deletes their own comment. Guest tries to delete or edit a guest comment: refused (D13). |
| S-133-26 | Album view toggle "Only comments without a photo": only comments that refer to no photo listed, paging correct; ignored with `photo_id` (D17). |
| S-133-27 | Reply from the album view to a comment that refers to a photo: the reply refers to the same photo and shows in that photo's view (FR-133-14). |
| S-133-28 | Sixth guest post within 10 minutes from one IP: 429; logged-in writers not throttled (D18). |
| S-133-29 | Admin selection mode in the panel: Shift range, delete selected (FR-133-12). |
| S-133-30 | Comments opened while the album tree is open: tree replaced; comments closed: tree back (D16). |
| S-133-31 | Albums merged into a target: their comments now belong to the target, references kept (D19). |
| S-133-32 | Album panel open, a photo opened, a comment written, edited or deleted there, photo closed: the album list shows the change without a reload; with "Only comments without a photo" on, a comment written about a photo is not added (D21). |
| S-133-33 | The reader's own comments are end-side bubbles, other people's and guests' start-side bubbles; `is_own` true only for the logged-in author (D22). |
| S-133-34 | Album on Default: comments follow `comments_default`. On while `comments_default` is off: comments shown. Off while it is on: none. `comments_enabled` off: none, whatever the album says (Q-133-12 B). |
| S-133-35 | Edit drawer: Default is sent as `null`, Enabled as `true`, Disabled as `false`; the key left out keeps the stored value; On refused (422) without Pro or with `comments_enabled` off, Default and Off accepted. |
| S-133-36 | `c` in the album view and the photo view opens and closes the comments where the reader may read them; nothing without the right, nor while typing in a box; the keyboard help lists `c` with Pro and `comments_enabled` on (D11). |
| S-133-37 | Escape in the writing box, the guest-name box or the edit box: the box loses the focus, the page neither goes back nor closes the slide-over; the next Escape does (NFR-133-04). |
| S-133-38 | Guests and the album's guest choice: Default follows `comments_guest_default`; On while it is off lets guests read and write; Off while it is on keeps them out; `comments_guest_enabled` off keeps guests out whatever the album says; logged-in users follow the comments choice alone (Q-133-13 A). |
| S-133-39 | Edit drawer guest choice: Default sent as `null`, Enabled as `true`, Disabled as `false`, the key left out keeps the stored value; On refused (422) without Pro, `comments_enabled` or `comments_guest_enabled`, Default and Off accepted; shown only with `comments_enabled` and `comments_guest_enabled` on. |
| S-133-40 | Author edits or deletes their comment 9 minutes after posting: allowed; 11 minutes after: 403, nothing changed; an admin deletes it at any time. v8 hides the author's edit action, and a non-admin's delete action, when the 10 minutes end (D23). |

## Test Strategy

- **Models / Actions:** unit tests of the policy abilities (`CAN_READ_COMMENTS`, `CAN_COMMENT`, edit and delete rules) over album kind, switches, edition, guest setting and access; the reference clearing on every path a photo leaves an album.
- **REST API (v2/v3):** Feature_v2 (`BaseApiWithDataTest`) for POST, PATCH and DELETE (validation, 403, 422, 429, 500 limit, mixed ids); Feature_v3 for the listings (paging, photo filter, `without_photo`, query count, rights in `AlbumRightsResource`, guest vs user payload, admin listing). Without-Pro cases use the existing edition helpers. Tests written red first.
- **Artisan commands:** none.
- **Frontend (v8):** Vitest for the panel (list order, show older, empty state, writing box limits, text rendering of HTML, edit, reply chip), the shared open state with the album tree, and the Shift range selection helper shared by the panel and the Moderation tab.
- **Docs/Contracts:** generated TypeScript types (`lychee.d.ts`) for the new resources; knowledge map entry.

## Interface & Contract Catalogue

### Domain Objects

| ID | Description | Modules |
|----|-------------|---------|
| DO-133-01 | Table `album_comments`: `id` bigint auto-increment; `album_id` char(24) FK `albums.id` cascade; `photo_id` char(24) nullable FK `photos.id` set null; `user_id` int nullable FK `users.id` cascade (`NULL` for guests); `guest_name` string(50) nullable; `content` text; `edited_at` timestamp nullable; timestamps. Indexes `(album_id, id)`, `(album_id, photo_id, id)`, `(user_id)`. Model `App\Models\AlbumComment`. | migration, model |
| DO-133-02 | `CommentResource`: `id`, `album_id`, `photo_id` (nullable), `author_name` (NFR-133-06), `is_guest`, `is_own` (the reader wrote it, D22), `content`, `created_at`, `edited_at` (nullable), `can_edit`, `can_delete`, `changeable_seconds` (nullable, D23). `CommentPageResource`: `comments` (oldest first), `next_cursor`. Admin listing: `CommentModerationPageResource` with `items` (`comment`, `album_title`), `current_page`, `last_page`, `total`. | API v3 resources |
| DO-133-03 | `StoreCommentRequest`: `album_id` (required), `photo_id` (nullable), `content` (string, 1 … 2000 after trim), `guest_name` (guests only, 1 … 50 after trim). | API v2 request |
| DO-133-04 | `DeleteCommentsRequest`: `comment_ids` (array of 1 … 500 distinct integers). | API v2 request |
| DO-133-05 | `base_albums.is_comments_enabled` and `base_albums.is_guest_comments_enabled`, nullable booleans, default `NULL` (Default); `UpdateAlbumRequest` (`?bool` + `_provided`) / `EditableBaseAlbumResource` (`?bool`) fields; `InitConfig::$is_guest_comments_enabled` (Pro, `comments_enabled` and `comments_guest_enabled` on) for the edit drawer; `AlbumRightsResource::$can_read_comments`, `$can_comment`. | migration, requests, resources |
| DO-133-06 | `UpdateCommentRequest`: `comment_id` (integer), `content` (as DO-133-03). | API v2 request |
| DO-133-07 | Settings `comments_enabled`, `comments_default`, `comments_guest_enabled`, `comments_guest_default` (FR-133-02). | migration, config |

### API Routes / Services

| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-133-01 | REST GET `/api/v3/Albums/{album_id}/comments?photo_id=&without_photo=&cursor=` | Album or photo comments, cursor paged, 50 per page. | `support:pro`; FR-133-07. |
| API-133-02 | REST POST `/api/v2/Comment` | Write a comment. | `support:pro`; guest throttle; FR-133-05. |
| API-133-03 | REST DELETE `/api/v2/Comment` | Delete 1 … 500 comments. | `support:pro`; FR-133-10. |
| API-133-04 | REST GET `/api/v3/Comments?album_id=&page=` | Admin listing of every comment, newest first, 100 per page. | Admin only, `support:pro`; FR-133-12. |
| API-133-05 | REST PATCH `/api/v2/Comment` | Edit own comment. | `support:pro`; FR-133-13. |

### CLI Commands / Flags

None.

### Telemetry Events

| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-133-01 | Log line `info` on a deletion by an admin of comments they did not write | Acting user id, number of comments, album ids; never the content or guest names. |

### Fixtures & Sample Data

None: tests build albums, photos and comments with factories.

### UI States

| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-133-01 | Album view, comments open | Album-header button; column lists the album's comments in place of the tree. |
| UI-133-02 | Reply chip | "Reply" on a comment that refers to a photo. |
| UI-133-03 | Photo view, comments open | Photo-header button, or the panel was open on the album; lists the photo's comments. |
| UI-133-04 | Guest writing box | `comments_guest_enabled` on, guest viewer. |
| UI-133-05 | Editing | "Edit" on an own comment. |
| UI-133-06 | Album edit drawer toggle | Pro, `comments_enabled` on, regular album, user may edit it. |
| UI-133-07 | Panel selection mode | Admin, "Select". |
| UI-133-08 | Moderation "Comments" tab | Admin, Moderation page. |
| UI-133-09 | Empty state | No comments yet: "No comments yet" (and "Be the first" when the user may write). |
| UI-133-10 | Read-only | User may read but not write: list without writing box. |

## Telemetry & Observability

No telemetry events beyond TE-133-01. Validation and authorisation failures go through the usual exception handling.

## Documentation Deliverables

- Roadmap row (Feature 133).
- Knowledge map: `AlbumComment`, policy abilities, endpoints, v8 panel, the reference clearing hook.
- ADR-133-01: who reads and who writes comments (Q-133-02, Q-133-03).
- Translations for every new string (NFR-133-05).

## Fixtures & Sample Data

None.

## Spec DSL

```
domain_objects:
  - id: DO-133-01
    name: album_comments
    fields:
      - { name: id, type: bigint }
      - { name: album_id, type: char(24), fk: albums.id, on_delete: cascade }
      - { name: photo_id, type: char(24), nullable: true, fk: photos.id, on_delete: set_null }
      - { name: user_id, type: int, nullable: true, fk: users.id, on_delete: cascade }
      - { name: guest_name, type: string(50), nullable: true }
      - { name: content, type: text, constraints: "1..2000 chars after trim" }
      - { name: edited_at, type: timestamp, nullable: true }
  - id: DO-133-02
    name: CommentResource
  - id: DO-133-03
    name: StoreCommentRequest
  - id: DO-133-04
    name: DeleteCommentsRequest
    fields:
      - { name: comment_ids, type: "int[]", constraints: "1..500, distinct" }
  - id: DO-133-05
    name: "is_comments_enabled, is_guest_comments_enabled"
  - id: DO-133-06
    name: UpdateCommentRequest
  - id: DO-133-07
    name: comment settings
    keys: [comments_enabled, comments_default, comments_guest_enabled, comments_guest_default]
routes:
  - { id: API-133-01, method: GET, path: "/api/v3/Albums/{album_id}/comments" }
  - { id: API-133-02, method: POST, path: /api/v2/Comment }
  - { id: API-133-03, method: DELETE, path: /api/v2/Comment }
  - { id: API-133-04, method: GET, path: /api/v3/Comments }
  - { id: API-133-05, method: PATCH, path: /api/v2/Comment }
telemetry_events:
  - { id: TE-133-01, event: comments.deleted_by_admin }
ui_states:
  - { id: UI-133-01, description: Album view, comments open }
  - { id: UI-133-02, description: Reply chip }
  - { id: UI-133-03, description: Photo view, comments open }
  - { id: UI-133-04, description: Guest writing box }
  - { id: UI-133-05, description: Editing }
  - { id: UI-133-06, description: Album edit drawer toggle }
  - { id: UI-133-07, description: Panel selection mode }
  - { id: UI-133-08, description: Moderation comments tab }
  - { id: UI-133-09, description: Empty state }
  - { id: UI-133-10, description: Read-only }
```
