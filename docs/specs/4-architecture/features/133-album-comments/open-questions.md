# Open Questions – Feature 133

Open questions for [Feature 133](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-133-01~~ | 133 | High | Comment panel vs the album tree already on the left: one left column, opening one closes the other (A); both side by side (B); comments as an overlay above the content (C) | Resolved (A; owner 2026-12-15, spec FR-133-08, D16, UI-133-01) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-02~~ | 133 | High | Who reads comments: logged-in users who can open the album, guests only when guest comments are on (A); everyone who can open the album (B); a `comments_visibility` setting (C) | Resolved (A; owner 2026-12-15, spec FR-133-07, NFR-133-06) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-03~~ | 133 | High | Which logged-in users may write, now that the instance and album switches exist (Q-133-05 A): any logged-in user who can open the album, no share permission (A); a `grants_comment` share permission, owner and admins always (B); an audience on the album switch: off / everyone who can open it / owner and the users it is shared with (C) | Resolved (A: no share permission; owner 2026-12-15, spec FR-133-05, ADR-133-01) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-04~~ | 133 | Medium | Album kinds besides regular albums: none (A); tag albums too (B); tag and person albums (C) | Resolved (A; owner 2026-12-15, spec FR-133-04, N2, DO-133-01) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-05~~ | 133 | High | Settings shape: instance switch `comments_enabled` + per-album boolean, off by default (A); per-album override of an instance default (B); per-album boolean only (C) | Resolved (A; owner 2026-12-15, spec FR-133-02, FR-133-03, DO-133-05, DO-133-07) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-06~~ | 133 | Medium | Deleting and editing by non-admins: authors delete their own, album owners any in their albums, no editing (A); only admins delete (B); A plus authors edit their own (C) | Resolved (B + authors delete and edit their own; album owners get nothing extra; owner 2026-12-15, spec FR-133-10, FR-133-13, D13, D14, N8) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-07~~ | 133 | Medium | Where admins bulk-delete: a "Comments" tab on the Moderation page (A); selection mode inside the comment panel (B); both (C) | Resolved (C; owner 2026-12-15, spec FR-133-12, D15, UI-133-07, UI-133-08) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-08~~ | 133 | Medium | Referenced photo leaves the album or is deleted: comment kept, reference cleared (A); comment deleted (B); reference kept until the photo is purged (C) | Resolved (A; owner 2026-12-15, spec FR-133-06, NFR-133-07, S-133-18) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-09~~ | 133 | Medium | Guest identity and abuse: required name + "guest" badge + per-IP throttle (A); anonymous "Guest" + throttle (B); A plus approval before display (C) | Resolved (A; owner 2026-12-15, spec FR-133-05, D18, UI-133-04) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-10~~ | 133 | Medium | What the album view's panel lists: every comment, photo ones marked with a thumbnail that opens the photo (A); only comments without a photo (B); A with an "all / album only" filter (C) | Resolved (A + a toggle that hides comments without a photo + a reply to a photo comment refers to the same photo; follow-up Q-133-11; owner 2026-12-15, spec FR-133-07, FR-133-14, D6, D17) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-11~~ | 133 | Medium | What a reply is: a flat comment that takes the photo of the comment answered, nothing else stored (A); a flat comment that also stores and shows a link to the comment answered (B); one level of threads under the comment answered (C) | Resolved (A; owner 2026-12-15, spec FR-133-14, N4, UI-133-02) | 2026-12-15 | 2026-12-15 |
| ~~Q-133-12~~ | 133 | High | Album switch with three values, Default (`NULL`) / On / Off (owner 2026-12-17): `comments_enabled` becomes the default the album overrides both ways, as `is_date_scrubber_enabled` (A); `comments_enabled` stays the instance off switch and a new `comments_default` gives the default (B); A, but only admins set On while the default is Off (C) | Resolved (B; owner 2026-12-17, spec R12, FR-133-02, FR-133-03, FR-133-11, D10, DO-133-05, DO-133-07, UI-133-06, ADR-133-01) | 2026-12-17 | 2026-12-17 |
| ~~Q-133-13~~ | 133 | High | Guest comments per album (owner 2026-12-17): `comments_guest_enabled` stays the instance off switch for guests, a new `comments_guest_default` gives the value of albums on Default, albums choose Default / On / Off (A); albums may only turn guests off, `comments_guest_enabled` stays switch and default (B); `comments_guest_enabled` becomes the default the album overrides both ways, no instance off switch for guests (C) | Resolved (A; owner 2026-12-17, spec R16, G3, D10, FR-133-02, FR-133-03, FR-133-05, FR-133-07, FR-133-11, DO-133-05, DO-133-07, UI-133-06, S-133-38, S-133-39, ADR-133-01) | 2026-12-17 | 2026-12-17 |
| Q-133-14 | 133 | Medium | Comments about a photo the reader cannot see (a reject hidden from them, FR-129-18, or another user's unvalidated upload): listed without the photo, and the photo refused as a filter or a subject (A); not listed for that reader (B); listed with the photo as today, the image itself stays protected (C) | Open (raised by the PR #5132 review, 2026-12-18) | 2026-12-18 | 2026-12-18 |
| ~~Q-133-15~~ | 133 | Medium | The author's 10 minutes (D23) are measured against the browser's clock, so a skewed clock hides or keeps the edit and delete actions at the wrong moment: the server sends the time left and v8 counts it down from receipt (A); responses carry the server's clock and v8 corrects by the offset (B); keep it, the server stays the only authority (C) | Resolved (A; owner 2026-12-18, spec D23, FR-133-11, DO-133-02) | 2026-12-18 | 2026-12-18 |
| ~~Q-133-16~~ | 133 | Medium | The album drawer's field help (?) is a tooltip, which a tap does not open, so touch-only users lose the comment fields' help: a toggletip that opens on tap, click and keyboard and still on mouse hover (A); keep the tooltip and open it on tap by hand (B); show the help as text under the field on touch screens (C) | Resolved (A; owner 2026-12-18, spec UI-133-06) | 2026-12-18 | 2026-12-18 |

## Question Details

### ~~Q-133-01~~ — Comment panel and the album tree

**Context.** The v8 album view already uses the left side for the album tree (`AlbumNavPanel.vue`: a sticky column on desktop, a slide-over on narrow screens, a round folder-tree button bottom-left when closed). The owner wants the comment panel on the left, closed by default (R3). In the photo view the left side is free (details and Lightroom drawers are on the right in left-to-right locales).

**Option A (recommended): one left column, two contents.**
- Idea: opening comments shows them in the left column in place of the tree; opening the tree shows the tree in place of comments. Narrow screens: the same slide-over.
- Spec impact: FR-133-08, UI-133-01; `useTogglablesStateStore` gets one "left panel" state (`tree | comments | closed`).
- Pros: ✅ the grid keeps its width; ✅ one place, one close button; ✅ mobile already works this way.
- Cons: ❌ tree and comments are never visible together.

**Option B: two columns side by side.**
- Idea: tree then comments, each with its own toggle.
- Spec impact: FR-133-08; both widths subtracted from the grid on desktop.
- Pros: ✅ both visible at once.
- Cons: ❌ the grid loses about 600 px with both open; ❌ narrow screens still need one at a time.

**Option C: comments as an overlay.**
- Idea: comments slide over the content from the left on every screen size; the tree is untouched.
- Spec impact: FR-133-08 uses a slide-over everywhere.
- Pros: ✅ no layout change to the album page.
- Cons: ❌ hides photos while reading; ❌ differs from how the photo view shows it (beside the photo).

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-08, D16 (closing comments shows the tree again if it was open before), UI-133-01.

### ~~Q-133-02~~ — Who reads comments

**Context.** R2 says writing needs an account (guests only behind a setting). It does not say who reads. Comments carry author names; Lychee does not show user names to guests today.

**Option A (recommended): reading follows writing.**
- Idea: logged-in users who can open the album read; guests read only when `comments_guest_enabled` is on.
- Spec impact: FR-133-07, NFR-133-06; `CAN_READ_COMMENTS` = access + logged in, or guest setting on.
- Pros: ✅ no account names shown to the public by default; ✅ no extra setting.
- Cons: ❌ guests of a public album do not see an existing discussion unless they may also write.

**Option B: everyone who can open the album reads.**
- Idea: comments are part of the album, like its description.
- Spec impact: FR-133-07; `CAN_READ_COMMENTS` = access.
- Pros: ✅ simplest rule; ✅ public albums show their discussion.
- Cons: ❌ display names of commenting users become public on public albums.

**Option C: a `comments_visibility` setting.**
- Idea: `anonymous | authenticated | editor`, like `culling_visibility`; admins always read.
- Spec impact: FR-133-02, FR-133-07; one more setting.
- Pros: ✅ each instance chooses.
- Cons: ❌ one more setting; ❌ `editor` level makes comments private to editors, which contradicts letting viewers write.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-07, NFR-133-06. ADR-133-01 is written once Q-133-03 is answered.

### ~~Q-133-03~~ — Which logged-in users may write

**Context.** "Comments require an account" (R2). The owner leaned to B and asked: "do we need the grants if we have the setting (Q-133-05)?" The two do different things. The switches (`comments_enabled`, the album's `is_comments_enabled`) decide *whether* an album takes comments. A share permission would decide *who*, among the people who can open that album, may write. With the album switch on and no permission, every logged-in user who can open the album writes. A permission only adds per-person control inside one album. Permissions live on shares (`access_permissions`), so on a public album a logged-in user without a share of it could never receive one.

**Option A (recommended): no permission; the switches and access decide.**
- Idea: `CAN_COMMENT` = album switch on + logged in + `CAN_ACCESS`.
- Spec impact: FR-133-05 as written; nothing in sharing.
- Pros: ✅ the album switch already chooses which albums are discussed; ✅ no migration, no sharing-dialog column, no default setting.
- Cons: ❌ no way to let one viewer comment and not another.

**Option B: a `grants_comment` share permission.**
- Idea: owner and admins always write; anyone else needs `grants_comment` on a share of the album (user or group), default from a `grants_comment` setting as the other permissions; reading stays as Q-133-02 A.
- Spec impact: FR-133-05, DO-133-05; `access_permissions.grants_comment`, sharing dialog column, `AccessPermission` defaults, `AlbumPolicy` check.
- Pros: ✅ per user or group control.
- Cons: ❌ on public albums, logged-in users without a share cannot write; ❌ migration and sharing UI for a choice most albums never make.

**Option C: an audience on the album switch.**
- Idea: `is_comments_enabled` becomes `comments_audience`: `off | viewers` (every logged-in user who can open the album) `| shared` (owner, admins and the users or groups it is shared with).
- Spec impact: FR-133-03, FR-133-05, DO-133-05 (enum column instead of boolean), UI-133-06 (select instead of toggle).
- Pros: ✅ invited-only discussion on a public album without a per-person permission; ✅ one control in the edit drawer.
- Cons: ❌ still no per-person control; ❌ a three-value control instead of a toggle.

Owner selected A on 2026-12-15, after the switches of Q-133-05 were explained as deciding which albums take comments. Normative outcome: spec FR-133-05; ADR-133-01 (with Q-133-02).

### ~~Q-133-04~~ — Album kinds besides regular albums

**Context.** Smart albums take no comments (R5). Tag albums and person albums are `BaseAlbum`s with an owner and settings, but their photos are computed: there is no `photo_album` row tying a photo to them, which FR-133-06 uses to check a reference.

**Option A (recommended): regular albums only.**
- Idea: only `Album`; tag and person albums behave like smart albums.
- Spec impact: FR-133-04; FK on `albums.id`.
- Pros: ✅ the photo check is one `photo_album` lookup; ✅ smallest surface.
- Cons: ❌ no discussion on tag albums.

**Option B: regular and tag albums.**
- Idea: tag albums take comments; a reference is valid when the photo matches the tag album's tags at write time.
- Spec impact: FR-133-04, FR-133-06; FK on `base_albums.id`; the reference check runs the tag-album query.
- Pros: ✅ curated tag collections can be discussed.
- Cons: ❌ a photo can drop out of a tag album silently (tag removed), leaving references to clean up (Q-133-08).

**Option C: regular, tag and person albums.**
- Idea: B plus person albums.
- Spec impact: as B, plus the person-album query.
- Pros: ✅ every owned album kind.
- Cons: ❌ as B, and person albums move with face recognition.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-04, N2, DO-133-01 (FK on `albums.id`).

### ~~Q-133-05~~ — Settings shape

**Context.** R4: each album turns comments on or off. R2: an instance setting for guests, off by default. Feature 129 added an instance switch `culling_enabled` (Pro, off by default); Feature 071 used a nullable per-album override of an instance default (`is_date_scrubber_enabled`).

**Option A (recommended): instance switch + per-album boolean.**
- Idea: `comments_enabled` (Pro, off by default) turns the feature off everywhere, stored comments kept; `comments_guest_enabled` requires it; `base_albums.is_comments_enabled` boolean, `false` by default, set by album editors.
- Spec impact: FR-133-02, FR-133-03, FR-133-11; three keys in one migration.
- Pros: ✅ an admin can stop all comments at once; ✅ albums opt in one by one, nothing opens by surprise.
- Cons: ❌ comments need two switches before they show.

**Option B: per-album override of an instance default.**
- Idea: `comments_default_enabled` (off); `is_comments_enabled` nullable, `NULL` follows the default.
- Spec impact: FR-133-02, FR-133-03; edit drawer offers Default / On / Off.
- Pros: ✅ an instance can turn comments on for every album at once.
- Cons: ❌ flipping the default opens comments on albums nobody chose; ❌ no global off switch for albums set to On.

**Option C: per-album boolean only.**
- Idea: no instance switch; Pro and the album switch decide.
- Spec impact: FR-133-02 keeps only `comments_guest_enabled`.
- Pros: ✅ fewest settings.
- Cons: ❌ stopping comments everywhere means editing every album.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-02, FR-133-03, DO-133-05, DO-133-07. Owner asked whether a share permission is still needed with these switches: taken up in Q-133-03.

### ~~Q-133-06~~ — Deleting and editing by non-admins

**Context.** R8 covers admins. Authors and album owners are not mentioned.

**Option A (recommended): authors delete their own, album owners delete any in their albums; nobody edits.**
- Idea: `can_delete` = admin, or author, or owner of the album.
- Spec impact: FR-133-10, DO-133-02.
- Pros: ✅ people can take back what they wrote; ✅ owners moderate their own albums without an admin.
- Cons: ❌ a typo means delete and rewrite.

**Option B: only admins delete.**
- Idea: R8 literally; no delete action for others.
- Spec impact: FR-133-10.
- Pros: ✅ simplest rule.
- Cons: ❌ owners cannot remove spam on their albums; ❌ authors cannot retract.

**Option C: A, plus authors edit their own comment.**
- Idea: `PATCH /api/v2/Comment`, "edited" mark.
- Spec impact: FR-133-10, a new route, `updated_at` shown.
- Pros: ✅ fixes typos.
- Cons: ❌ more surface; ❌ edits can change the meaning of a discussion after replies.

Owner on 2026-12-15: "B admin/author delete + author edit": admins delete any comment, authors delete and edit their own, album owners get nothing extra, admins do not edit other people's comments. Normative outcome: spec FR-133-10, FR-133-13, D13 (guests cannot edit or delete), D14, N8.

### ~~Q-133-07~~ — Where admins bulk-delete

**Context.** R8: delete any comments, up to 500 at once, Shift multi-select. The v8 Moderation page (`views/admin/Moderation.vue`) already has tabs, a bulk bar and a table with checkboxes for photos.

**Option A (recommended): a "Comments" tab on the Moderation page.**
- Idea: every comment of the instance, newest first, filter by album, checkboxes with Shift range, "Delete selected" (≤ 500).
- Spec impact: FR-133-12, API-133-04, UI-133-05.
- Pros: ✅ spam across many albums cleared in one place; ✅ reuses the existing bulk bar.
- Cons: ❌ an admin moderating one album must filter first.

**Option B: a selection mode in the comment panel.**
- Idea: "Select" in the panel header; click and Shift-click comments; delete selected.
- Spec impact: FR-133-12 inside FR-133-08; no admin listing route.
- Pros: ✅ moderation where the comments are.
- Cons: ❌ one album (or photo) at a time; ❌ a narrow panel for 500 items.

**Option C: both.**
- Idea: A and B.
- Spec impact: FR-133-12 twice.
- Pros: ✅ both workflows.
- Cons: ❌ twice the UI to build and test.

Owner selected C on 2026-12-15. Normative outcome: spec FR-133-12, D15 (panel selection mode for admins only), UI-133-07, UI-133-08.

### ~~Q-133-08~~ — When the referenced photo leaves the album

**Context.** A photo can be in several albums (`photo_album`), be moved or removed from one, or be deleted (trash table, purged later, Feature 119). The comment belongs to the album (R5).

**Option A (recommended): keep the comment, clear the reference.**
- Idea: when the `photo_album` row for (album, photo) goes, `photo_id` is set to `NULL` on that album's comments; FK `ON DELETE SET NULL` covers the purge.
- Spec impact: FR-133-06, DO-133-01; a hook where photos leave albums (`Trash`, move, remove).
- Pros: ✅ no discussion lost; ✅ no dangling reference.
- Cons: ❌ "this one is blurry" loses its photo.

**Option B: delete the comments with the reference.**
- Idea: same hooks, deleting instead of clearing; FK `ON DELETE CASCADE`.
- Spec impact: FR-133-06, DO-133-01.
- Pros: ✅ no comment out of context.
- Cons: ❌ moving a photo by mistake deletes its discussion for good.

**Option C: keep the reference until the photo is purged.**
- Idea: no hook; the panel shows "photo no longer in this album" for such references; FK `ON DELETE SET NULL` at purge.
- Spec impact: FR-133-06, FR-133-07 (resource flags the missing photo).
- Pros: ✅ moving the photo back restores the link; ✅ no hooks.
- Cons: ❌ references to photos the reader may not see elsewhere; ❌ the photo view in another album never shows them.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-06, NFR-133-07, S-133-18.

### ~~Q-133-09~~ — Guest identity and abuse

**Context.** Guests may write only when `comments_guest_enabled` is on (R2). The contact form throttles guests (`throttle:5,1440`). Lychee has no captcha.

**Option A (recommended): required name, "guest" badge, throttle.**
- Idea: guests type a name (1 … 50 characters), shown as "<name> (guest)"; guest posts throttled per IP (5 per 10 minutes); no IP stored.
- Spec impact: FR-133-05, DO-133-01 `guest_name`, DO-133-03, UI-133-03.
- Pros: ✅ readers can tell guests apart; ✅ a spam burst is cut off; ✅ no personal data kept.
- Cons: ❌ anyone can type any name.

**Option B: anonymous "Guest", throttle.**
- Idea: no name field.
- Spec impact: FR-133-05; no `guest_name`.
- Pros: ✅ simplest form.
- Cons: ❌ a discussion between several guests is unreadable.

**Option C: A, plus approval before display.**
- Idea: guest comments are hidden until the album owner or an admin approves them.
- Spec impact: FR-133-05, a status column, an approval action, a pending view (N6 dropped).
- Pros: ✅ no spam is ever shown.
- Cons: ❌ a moderation workflow to build; ❌ guests see nothing happen after posting.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-05, D18 (logged-in writers not throttled), UI-133-04.

### ~~Q-133-10~~ — What the album view's panel lists

**Context.** R7: in the photo view, only the photo's comments. In the album view, R5/R6 leave it open whether comments that refer to a photo also show.

**Option A (recommended): every comment of the album.**
- Idea: comments that refer to a photo show its thumbnail (taken from the photos v8 already loaded for the album, an icon if not loaded); clicking opens the photo.
- Spec impact: FR-133-07, UI-133-01.
- Pros: ✅ one place to follow the whole discussion; ✅ a way to jump to the photo discussed.
- Cons: ❌ busy albums mix album and photo talk.

**Option B: only comments without a photo.**
- Idea: album view = album talk, photo view = photo talk.
- Spec impact: FR-133-07 filters `photo_id IS NULL`.
- Pros: ✅ clean separation.
- Cons: ❌ photo comments only found by opening each photo.

**Option C: A with a filter.**
- Idea: "All / Album only" toggle in the panel header, All by default.
- Spec impact: FR-133-07 takes a filter parameter.
- Pros: ✅ both views.
- Cons: ❌ one more control in a narrow panel.

Owner on 2026-12-15: "A + add toggle to filter out without reference + reply to photo with reference, makes it refered too". Read as: every comment listed; a toggle hides the comments without a photo ("Only comments on photos"); replying to a comment that refers to a photo makes the reply refer to that photo, also from the album view. Normative outcome: spec FR-133-07, FR-133-14, D6, D17. What a reply is beyond that: Q-133-11.

### ~~Q-133-11~~ — What a reply is

**Context.** Owner, answering Q-133-10: "reply to photo with reference, makes it refered too". Until now replies were out of scope (N4) and album-view comments referred to no photo (D6). The answer settles that a reply to a comment that refers to a photo refers to the same photo (FR-133-14). It does not say whether the reply is linked to the comment it answers, or where it is shown.

**Option A (recommended): a flat comment that takes the photo.**
- Idea: "Reply" only on comments that refer to a photo (album view; in the photo view every comment already does). The writing box shows an "About: [photo] ×" chip; the new comment refers to that photo. Nothing else is stored; the list stays in time order.
- Spec impact: FR-133-14, UI-133-02; no column.
- Pros: ✅ no schema or listing change; ✅ the reply shows in the photo view with the rest of that photo's talk.
- Cons: ❌ nothing shows which comment was answered.

**Option B: a flat comment with a link to the comment answered.**
- Idea: "Reply" on every comment; `reply_to_id` (nullable, `ON DELETE SET NULL`) stored, the photo taken from the comment answered; the reply shows a one-line quote ("↪ Bob: The second one…") above its text, click scrolls to it; the list stays in time order.
- Spec impact: FR-133-14, DO-133-01 (`reply_to_id`), DO-133-02 (quoted author and excerpt), DO-133-03.
- Pros: ✅ readers see who answered what; ✅ still one flat list, one pagination.
- Cons: ❌ a quote to render and a missing-parent case ("↪ deleted comment").

**Option C: one level of threads.**
- Idea: replies are listed indented under the comment they answer (one level), with the photo taken from it.
- Spec impact: FR-133-07 (pagination by top-level comment, replies loaded with them), FR-133-14, DO-133-01, the panel layout.
- Pros: ✅ readable conversations.
- Cons: ❌ paging and "Show older" by thread; ❌ a busy narrow panel; ❌ deleting a parent needs a rule for its replies.

Owner selected A on 2026-12-15. Normative outcome: spec FR-133-14, N4, UI-133-02.

### ~~Q-133-12~~ — Album switch with three values

**Context.** Owner, 2026-12-17: "The setup per album should be: default (null), true, false. so that there is a global toggle and per album override." Today (Q-133-05 A) `comments_enabled` is an instance off switch and `base_albums.is_comments_enabled` a boolean, `false` by default: comments show only where both are on. Q-133-05 option B was this shape. `is_date_scrubber_enabled` (Feature 071) already works this way: a nullable album column, `NULL` follows the instance setting `album_date_scrubber_enabled`, and the v8 edit form offers Default / On / Off. The comment migrations are not released, and the dev MySQL database has not run them yet, so migration `2026_12_15_000002` can be edited in place. What is open is whether the instance setting stays an off switch for every album.

**Option A (recommended): the instance setting is the default, the album overrides it both ways.**
- Idea: `is_comments_enabled` nullable, `NULL` by default. `NULL` follows `comments_enabled`, On and Off win over it. Pro is still required everywhere. Album editors pick Default (shows the instance value, "Default (Off)") / On / Off in the edit drawer, shown on Pro whatever `comments_enabled` says. `comments_guest_enabled` no longer requires `comments_enabled`, since an album can be On while the default is Off.
- Spec impact: FR-133-02, FR-133-03, FR-133-11, D10, DO-133-05, UI-133-06; `AlbumPolicy::areCommentsOn()`; `UpdateAlbumRequest` (nullable, `_provided` flag as for the date scrubber, the `BooleanRequireConfigRule` dropped); `EditableBaseAlbumResource` and v8 types `?bool`; migrations 000002 (nullable, default `NULL`) and 000003 (`required_keys` dropped), edited in place.
- Pros: ✅ what the request says; ✅ the same pattern and form control as the date scrubber; ✅ still two settings.
- Cons: ❌ turning the default on opens comments on every album left on Default; ❌ no single switch stops comments on albums set to On (admins can still delete comments, D20).

**Option B: keep the instance off switch, add a default.**
- Idea: `comments_enabled` stays as today: off means no comments anywhere. A new `comments_default` (`0|1`, off, requires `comments_enabled`) gives the value of albums on Default; album On/Off override only that default.
- Spec impact: as A, plus a third setting (migration 000003, `V8_CONFIGS`, `ConfigIntegrity`, translations in every locale); the album form shown only while `comments_enabled` is on.
- Pros: ✅ admins keep one switch that stops every comment; ✅ albums still choose.
- Cons: ❌ three settings; ❌ comments need two instance settings before they show on Default albums.

**Option C: as A, but only admins set On while the default is Off.**
- Idea: as A; album editors who are not admins may choose Default or Off, and On only when the default is on (422 otherwise; the choice is disabled in the form).
- Spec impact: as A, plus a rule in `UpdateAlbumRequest` and a disabled state in the form.
- Pros: ✅ admins decide where comments open while the default is off; ✅ owners can still opt out.
- Cons: ❌ an extra rule to explain; ❌ On and Default look the same to non-admins while the default is on.

Owner selected B on 2026-12-17 (first "A", then "B"). This replaces the per-album boolean of Q-133-05 A; the instance off switch stays. Normative outcome: spec R12, FR-133-02 (`comments_default`), FR-133-03 (Default / On / Off), FR-133-11, D10, DO-133-05, DO-133-07, UI-133-06; ADR-133-01 decision 1.

### ~~Q-133-13~~ — Guest comments per album

**Context.** Owner, 2026-12-17: "we want to be able to control the guest comment availability per album too." Today `comments_guest_enabled` (off by default, requires `comments_enabled`) decides for the whole instance: while it is on, guests who can open an album that takes comments read and write there (`AlbumPolicy::mayJoinComments`); while it is off, guests see no comments anywhere. Albums have no say. Q-133-12 B gave comments themselves this shape: an instance off switch (`comments_enabled`), a default (`comments_default`), and an album choice Default / On / Off (`base_albums.is_comments_enabled`, nullable). The comment migrations are not released yet, so `2026_12_15_000002` (album column) and `2026_12_15_000003` (settings) can be edited in place, as for Q-133-12. In every option below: the choice is made by the users who may edit the album, in the v8 edit drawer next to the comments choice (as FR-133-03); it covers guests reading and writing together, as today; guests still need access to the album; an album whose comments are off takes no guest comments whatever it says.

**Option A (recommended): same shape as the comments choice.**
- Idea: `comments_guest_enabled` stays the instance off switch for guests. A new `comments_guest_default` (`0|1`, off, requires `comments_guest_enabled`) gives the value of albums on Default. A nullable `base_albums.is_guest_comments_enabled`: Default (`NULL`) follows `comments_guest_default`, On and Off win over it. The edit drawer shows a "Guest comments" select (Default / Enabled / Disabled) on Pro while `comments_enabled` and `comments_guest_enabled` are on; Enabled refused (422) otherwise.
- Spec impact: R16, FR-133-02, FR-133-03, FR-133-05, FR-133-07, FR-133-11, DO-133-05, DO-133-07, UI-133-06; `AlbumPolicy::mayJoinComments`; `UpdateAlbumRequest` (`_provided` flag), `AlbumController`, `EditableBaseAlbumResource`, v8 types and `AlbumProperties.vue`; migrations 000002 and 000003 edited in place; `SettingsController`, `ConfigIntegrity`, translations in every locale; ADR-133-01 decision on guests.
- Pros: ✅ the pattern chosen in Q-133-12, same form control; ✅ admins keep one switch that stops every guest post (spam); ✅ albums choose both ways.
- Cons: ❌ a fourth setting; ❌ guests need two instance settings before albums on Default take their comments.

**Option B: albums may only turn guests off.**
- Idea: `comments_guest_enabled` stays as today, both switch and default: while it is on, every album takes guest comments unless it opts out. A boolean `base_albums.is_guest_comments_enabled`, `true` by default; the edit drawer shows "Allow guests to comment" while `comments_guest_enabled` is on.
- Spec impact: as A, without the new setting.
- Pros: ✅ no new setting; ✅ admins keep the switch; ✅ the simplest form control.
- Cons: ❌ to have guests on a few albums only, every other album must opt out, and new albums start open to guests while the setting is on; ❌ not the Default / On / Off shape used for comments.

**Option C: the instance setting becomes the default, albums override it both ways.**
- Idea: as A without the new setting: Default follows `comments_guest_enabled`, and On opens an album to guests even while it is off.
- Spec impact: as A, without the new setting; `comments_guest_enabled` loses its "instance off switch" meaning in its description.
- Pros: ✅ two settings only; ✅ fully per album.
- Cons: ❌ no single switch stops guest posts on albums set to On (admins can still delete comments, D20); ❌ any user who may edit an album can open it to anonymous posts while the admin left guests off.

Owner selected A on 2026-12-17. `comments_guest_enabled` stays the instance off switch for guests, `comments_guest_default` gives the value of albums on Default, and `base_albums.is_guest_comments_enabled` lets album editors choose Default / On / Off for guests. Normative outcome: spec R16, G3, D10, FR-133-02, FR-133-03, FR-133-05, FR-133-07, FR-133-11, DO-133-05, DO-133-07, UI-133-06, S-133-38, S-133-39; ADR-133-01 decision 2.

### Q-133-14 — Comments about a photo the reader cannot see

**Context.** Raised by the automated review of PR #5132 (2026-12-18). The album's comments are read by everyone who may read them in the album (FR-133-04), and each one carries the id of the photo it is about (FR-133-06). Some readers do not see every photo of the album: a reject is hidden from viewers below the `rejected_photos_visibility` level (Feature 129, FR-129-18, `RejectedPhotosScope`), and a photo not yet validated is hidden from everyone but its owner and admins (`FiltersUploadValidation`). Today `GET /Comment` lists the comments about such a photo with its id, the album panel shows its thumbnail and offers Reply and Open, and the photo-filtered list and the post only check that the photo is linked to the album. The image stays protected: the photo routes apply their own rules, so the thumbnail and the photo do not load for that reader. What leaks is that the photo exists, its id, and what people wrote about it. In every option below: admins see everything, and nothing changes for readers who see the photo.

**Option A (recommended): listed without the photo.**
- Idea: `GET /Comment` keeps the comment and returns `photo_id: null` for a photo hidden from the reader, checked with the album listing's own rules (`RejectedPhotosScope`, `FiltersUploadValidation`) in one query per page. A hidden photo is refused (422) as the filter of `GET /Comment` and as the subject of `POST /Comment`, as a photo of another album is.
- Spec impact: FR-133-06, FR-133-07, API-133-01, API-133-02, NFR-133-07 (one query per page), S-133 scenarios; `AlbumCommentController::index`, `GetAlbumCommentsRequest`, `StoreCommentRequest`; feature tests for rejects and unvalidated uploads.
- Pros: ✅ the conversation stays whole, every reader sees every message; ✅ nothing about the hidden photo reaches the reader; ✅ reuses Feature 129's rules, so the two stay in step.
- Cons: ❌ the comment reads as an album comment for that reader ("this one is blurry" without its photo); ❌ the "only without photo" toggle (D17) still leaves it out, since the server stores a photo.

**Option B: not listed for that reader.**
- Idea: `GET /Comment` leaves out the comments about photos hidden from the reader (a `whereNotIn` on the same rules); the filter and the post are refused as in A.
- Spec impact: as A.
- Pros: ✅ nothing about the hidden photo reaches the reader; ✅ no comment shows without the photo it is about.
- Cons: ❌ readers see different conversations, and a reply can answer a message they do not see; ❌ a rejected photo silences its discussion for most readers.

**Option C: keep it as it is.**
- Idea: the album's discussion is album content; the spec states that comment text and photo ids reach every reader of the album's comments, while the photo routes keep protecting the image.
- Spec impact: FR-133-06 and ADR-133-01 state the exception to Feature 129's hiding.
- Pros: ✅ no work; ✅ one conversation for everyone.
- Cons: ❌ hidden photos are hidden from the grid but not from the comments: their existence and their discussion show; ❌ a thumbnail that never loads, and Open leads nowhere for that reader.

### ~~Q-133-15~~ — The author's 10 minutes and the browser's clock

**Context.** Raised by the automated review of PR #5132 (2026-12-18). D23: `CommentResource::$changeable_until` gives the end of the author's 10 minutes in server time, and `useAuthorTime` compares it with the browser's `Date.now()`. A browser clock 10 minutes ahead hides edit and delete as soon as the comment is posted, while the server allows both for 10 minutes. A clock behind keeps them shown after the server refuses: a late save or delete gets a 403 and shows the usual error (D23 already accepts this for an editor left open). The server stays the authority in every option. Comments reach v8 from list pages, from the replies to a send or an edit, and from other panels replaying those writes (D21), sometimes after a delay.

**Option A (recommended): the server sends the time left, v8 counts it down from receipt.**
- Idea: `CommentResource` sends `changeable_seconds` (whole seconds left when the response was built, `null` on comments that are not the reader's) instead of `changeable_until`. v8 turns it into a deadline on its own clock as soon as the response arrives, in `useComments`, so a write replayed later in another panel keeps the deadline it got on arrival.
- Spec impact: D23, FR-133-11, DO-133-02; `CommentResource`, `lychee.d.ts`, `useComments`, `useAuthorTime`; tests in `AlbumCommentListTest`, `useAuthorTime.test.ts`, `useComments.test.ts`, `CommentPanel.test.ts`.
- Pros: ✅ the browser's clock no longer matters, only the network delay (seconds); ✅ no new endpoint or header.
- Cons: ❌ the wire field and the field v8 keeps differ (seconds vs a local deadline); ❌ every path that receives a comment must convert it.

**Option B: responses carry the server's clock.**
- Idea: keep `changeable_until`; list pages carry `server_time` and the send and edit replies get it in a header; v8 keeps the offset to its own clock and applies it.
- Spec impact: D23, DO-133-02, API-133-01, API-133-02 and the edit endpoint; `CommentPageResource`, `AlbumCommentController`, `comment-service`, `useAuthorTime`.
- Pros: ✅ the wire keeps an absolute time, readable in logs; ✅ one offset could serve other features later.
- Cons: ❌ three endpoints change, one through a header; ❌ the offset must be kept somewhere shared and refreshed.

**Option C: keep it as it is.**
- Idea: the server decides; v8's timing is a convenience. D23 states that a wrong browser clock moves the moment the actions go away.
- Spec impact: D23 gains the sentence.
- Pros: ✅ no work; ✅ no security impact either way.
- Cons: ❌ an author whose clock runs 10 minutes ahead never sees edit or delete on their own comments; ❌ a clock behind offers actions that fail.

Owner selected A on 2026-12-18. `CommentResource::$changeable_seconds` replaces `$changeable_until`; v8 turns it into a deadline on its own clock when a comment arrives (`received` in `utils/comments.ts`, applied by `useComments`). Normative outcome: spec D23, FR-133-11, DO-133-02.

### ~~Q-133-16~~ — Field help on touch screens

**Context.** Raised by the automated review of PR #5132 (2026-12-18). Commit `cf08a172b` (owner request) put the album drawer's "Comments" and "Guest comments" choices on one row and moved their descriptions into a (?) tooltip (`FieldHelp.vue`, Nuxt UI `UTooltip`). Reka UI's tooltip trigger does not open on a tap and closes on click, so on a touch-only device the help never shows. Screen readers still read it (the button carries the text), and hover and keyboard focus open it on desktop. `FieldHelp` is used by these two fields only.

**Option A (recommended): a toggletip.**
- Idea: `FieldHelp` opens a small popover (`UPopover`) on tap, click, Enter or Space, and still on mouse hover (opened on `pointerenter` for a mouse pointer, closed on `pointerleave`); Escape and a tap outside close it. Same (?) button, same text.
- Spec impact: UI-133-06 note; `FieldHelp.vue`, `FieldHelp.test.ts`.
- Pros: ✅ works on touch, mouse and keyboard; ✅ the usual pattern for help behind a button; ✅ the row the owner chose stays as it is.
- Cons: ❌ a few lines of hover handling on top of the popover; ❌ the help no longer opens on keyboard focus alone, only on Enter or Space.

**Option B: keep the tooltip and open it on tap by hand.**
- Idea: `FieldHelp` controls the tooltip's `open` state and toggles it on a touch tap.
- Spec impact: as A.
- Pros: ✅ smallest change; ✅ desktop unchanged.
- Cons: ❌ works against the trigger's own handling (it closes on click), so fragile across Reka UI upgrades; ❌ a tooltip is not meant to hold content opened by a tap.

**Option C: text under the field on touch screens.**
- Idea: on touch devices (`isTouchDevice()`), the description shows under each field as before `cf08a172b`; elsewhere the (?) tooltip stays.
- Spec impact: UI-133-06 shows both layouts.
- Pros: ✅ nothing to discover on touch; ✅ no interaction code.
- Cons: ❌ two layouts to keep; ❌ on touch the row the owner asked for gets taller again.

Owner selected A on 2026-12-18. Built with Nuxt UI's `UPopover` in `hover` mode with `enable-touch` (Reka UI's hover card): a tap toggles it, mouse hover and keyboard focus open it, Escape and a tap outside close it, so keyboard focus still opens it (the second con of A does not apply). Normative outcome: spec UI-133-06.
