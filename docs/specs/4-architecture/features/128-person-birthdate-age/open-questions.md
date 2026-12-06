# Open Questions – Feature 128

Open questions for [Feature 128](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-128-01~~ | 128 | High | Who may change a person's birthdate and its two hide switches: the linked user and admins, as for `is_searchable` (A); birthdate by anyone who may rename the person, switches by the linked user and admins (B); everything by anyone who may rename the person (C) | Resolved (A, owner 2026-12-06, spec FR-128-04, ADR-128-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-02~~ | 128 | High | Who the settings apply to: global switches apply to everyone, admins included, per-person switches hide from everyone except admins and the linked user (A); both kinds hide from everyone except admins and the linked user (B); both apply to everyone, values only in the edit popover (C) | Resolved (B, owner 2026-12-06, spec FR-128-05, FR-128-06, S-128-13, ADR-128-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-03~~ | 128 | Medium | Date the age is computed against: photo `taken_at`, no age without it (A); `taken_at`, else upload date `created_at` (B) | Resolved (A, owner 2026-12-06, spec FR-128-08, S-128-19) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-04~~ | 128 | Medium | Age format: years, months under one year, `~N` for a year-only birthdate (A); years, `N–N+1` range for a year-only birthdate (B); plain years everywhere, year only = photo year − birth year (C) | Resolved (A, owner 2026-12-06, spec FR-128-07, FR-128-16, DO-128-02) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-05~~ | 128 | Medium | Where age and birthdate are shown: age on the face overlay and drawer face list, birthdate on the person page (A); A plus an age badge on each photo of the person page (B); A plus birthdate and current age on the People cards (C) | Resolved (A + B + C, owner 2026-12-06, spec FR-128-09, FR-128-10, FR-128-13 … FR-128-15) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-06~~ | 128 | Medium | Frontends: v8 only (A); v8, plus the age label on the v7 face overlay and drawer (B); v7 and v8 alike (C) | Resolved (A, owner 2026-12-06, spec Non-Goal N7) | 2026-12-06 | 2026-12-06 |
| ~~Q-128-07~~ | 128 | High | Birthdates and ages as a Supporter Edition feature: what a non-SE install gets. Full gate as for album slugs: SE settings, nothing sent, writes refused, data kept (A); A plus a disabled teaser in SE preview (B); entry free, display SE only (C) | Resolved (A, owner 2026-12-06, spec FR-128-17, S-128-27 … 29, ADR-128-01) | 2026-12-06 | 2026-12-06 |

## Question Details

### ~~Q-128-01~~ — Who may change the birthdate and the hide switches

**Context.** `UpdatePersonRequest` requires `AiVisionPolicy::CAN_MANAGE_PERSON` (rename): admins always; otherwise `canEditPerson` (logged-in users in `public`/`private` mode, nobody in `privacy-preserving`/`restricted`) and, for a linked person, only the linked user. `is_searchable` is stricter: `CAN_CHANGE_PERSON_SEARCHABILITY`, the linked user or an admin, so an unlinked person's searchability is admin only. A birthdate is personal data; whoever can write it also sees it in the edit popover.

**Option A (recommended): linked user and admins, as `is_searchable`.**
- Idea: birthdate, `is_birthdate_hidden` and `is_age_hidden` all need `CAN_CHANGE_PERSON_SEARCHABILITY` (renamed or aliased to a person-privacy ability).
- Pros: the person controls their own data; same rule as the existing privacy flag; no editor ever sees a hidden birthdate.
- Cons: persons without an account (children, relatives) can only get a birthdate from an admin; in `public`/`private` mode, users who can rename a person cannot fill in the birthdate.

**Option B: birthdate by anyone who may rename the person; switches by the linked user and admins.**
- Pros: in `public`/`private` mode, family members can fill in birthdates of persons without an account.
- Cons: those editors see the birthdate in the popover even when it is hidden from other users; two different rules on one form.

**Option C: everything by anyone who may rename the person.**
- Pros: one rule, simplest form.
- Cons: any editor can unhide a birthdate the admin hid on an unlinked person; weaker than `is_searchable`.

Owner selected A on 2026-12-06. Normative outcome: spec FR-128-04, ADR-128-01.

### ~~Q-128-02~~ — Who the settings apply to

**Context.** The owner asked for display "visible to users (not guests)" through two global settings, and per-person "hidden" switches. Today, a non-searchable person stays visible to admins and the linked user (`PhotoFacesResource`, `canShowPerson`). An admin who turns age display off probably expects not to see ages either.

**Option A (recommended): global switches for everyone, per-person switches spare admins and the linked user.**
- Idea: global setting off → nobody sees it on faces or on the person page (admins included). Global on → logged-in users see it unless the person hides it; the person's linked user and admins still see a hidden one. Those allowed by Q-128-01 always see the stored value in the edit popover.
- Pros: a global switch means what it says; per-person hiding works like `is_searchable`; the person and the admin can still check the values.
- Cons: two rules to explain in the help text.

**Option B: both kinds spare admins and the linked user.**
- Pros: one rule; admins always see everything.
- Cons: an admin who turns the age display off still sees ages on every face.

**Option C: both kinds apply to everyone, admins included; values only in the edit popover.**
- Pros: simplest mental model: hidden means hidden.
- Cons: the linked user and admins see a hidden age nowhere, not even on their own photos.

Owner selected B on 2026-12-06. Normative outcome: spec FR-128-05, FR-128-06, S-128-13, ADR-128-01.

### ~~Q-128-03~~ — Date the age is computed against

**Context.** `photos.taken_at` (with `taken_at_orig_tz`) comes from EXIF or a manual edit and can be null (scans, screenshots, stripped files). `created_at` is the upload date, often years after the photo.

**Option A (recommended): `taken_at` only.**
- Pros: the age is right whenever it is shown.
- Cons: photos without a taken date show no age.

**Option B: `taken_at`, else `created_at`.**
- Pros: every photo of a person with a birthdate shows an age.
- Cons: scanned old photos show the age at upload time, plainly wrong.

Owner selected A on 2026-12-06. Normative outcome: spec FR-128-08, S-128-19.

### ~~Q-128-04~~ — Age format

**Context.** With a full date the age is exact. With a year only, the real age on the photo date is either (photo year − birth year) or one less. The overlay label is small (`max-w-32`, truncated).

**Option A (recommended): years, months under one year, `~N` for year only.**
- Idea: full date: `34`; under one year: `7 mo`. Year only: `~34` (photo year − birth year); `< 1` when the photo is from the birth year.
- Pros: short; babies get a useful value; the `~` says it is approximate.
- Cons: `~34` may be one year too high.

**Option B: years, range for year only.**
- Idea: full date `34` (`0` for babies); year only `33–34`.
- Pros: never wrong.
- Cons: longer labels; no months for babies.

**Option C: plain years everywhere.**
- Idea: year only = photo year − birth year, no marker.
- Pros: simplest.
- Cons: wrong by one year about half the time for year-only birthdates, with no sign of it.

Owner selected A on 2026-12-06. Normative outcome: spec FR-128-07, FR-128-16, DO-128-02.

### ~~Q-128-05~~ — Where age and birthdate are shown

**Context.** The owner asked for the age "in the photos where they are recognized". Faces are labelled on the photo overlay (`FaceOverlay.vue`) and in the details drawer (`PhotoDetails.vue`). The person page (`PersonDetail.vue`) lists the person's photos; the People page shows cards.

**Option A (recommended): overlay and drawer for the age, person page for the birthdate.**
- Pros: exactly the request; no new query on listings.
- Cons: browsing a person's photos does not show their age in each.

**Option B: A plus an age badge on each photo tile of the person page.**
- Pros: a person's growth reads at a glance.
- Cons: `PersonPhotosController` must send a date-derived age per photo; more UI and tests.

**Option C: A plus birthdate and current age on the People cards.**
- Pros: quick overview.
- Cons: the v3 `PeopleListController` grows; cards get crowded.

Owner selected A, B and C together on 2026-12-06. Normative outcome: spec FR-128-09 (ages on the person page photos), FR-128-10 (current age), FR-128-13 … FR-128-15. The person page also shows the current age next to the birthdate, for consistency with the cards.

### ~~Q-128-06~~ — Frontends

**Context.** Recent features (124, 126) are v8 only. v7 has the same face overlay, drawer and person page; the API fields exist either way.

**Option A (recommended): v8 only.**
- Pros: one UI to build and test.
- Cons: v7 users see no age or birthdate.

**Option B: v8 full; v7 shows the age label on the overlay and drawer.**
- Pros: v7 users get the main value for two small template changes.
- Cons: v7 cannot set a birthdate; two frontends to test.

**Option C: v7 and v8 alike.**
- Pros: parity.
- Cons: the edit popover built twice.

Owner selected A on 2026-12-06. Normative outcome: spec Non-Goal N7.

### ~~Q-128-07~~ — Birthdates and ages as a Supporter Edition feature

**Context.** Owner, 2026-12-06: "make the birthday thing a SE feature". Lychee gates SE features in three places: configs with `level` 1 are SE settings (listed for a non-SE admin only with `enable_se_preview`, refused by `ConfigKeyRequireSupportRule`); requests refuse SE values with the `*RequireSupportRule` rules (422, "only available in the Supporter Edition"); resources send nothing SE-only without SE (album `slug` is `null` in `HeadAlbumResource`, `EditableBaseAlbumResource`). The v8 UI reads `is_se_enabled` / `is_se_preview_enabled`. `AiVisionPolicy::before()` lets admins through, so the SE check cannot live in `CAN_EDIT_PERSON_BIRTHDATE` alone.

**Option A (recommended): full gate, as for album slugs.**
- Idea: `ai_vision_face_birthdate_display_enabled` and `ai_vision_face_age_display_enabled` become SE settings (`level` 1). Without SE, `PersonResource`, `FaceResource` and `PaginatedPersonPhotosResource` send no birthdate, no age, and `can_edit_birthdate: false`, to everyone, admins and the linked user included; the v8 line, badges, labels and dialog disappear because they follow those fields. `PATCH /Person/{id}` refuses a birthdate or a switch turned on with the SE 422 message; clearing (`birthdate: null`, switches off) still passes, as a slug can be cleared. Stored birthdates stay in the database and show again once SE is active; a merge still carries them.
- Pros: same behaviour as the other SE features; one check in the request and in the resources; nothing lost if a license lapses.
- Cons: a non-SE admin does not see the stored birthdates (only clearing them blind through the API).

**Option B: A, plus a teaser in SE preview.**
- Idea: with `enable_se_preview` on a non-SE install, the person page shows a disabled "Add birthdate" button with an SE badge.
- Pros: the feature is discoverable before buying SE.
- Cons: more UI and one more translated string; the other face features have no such teaser.

**Option C: entry free, display SE only.**
- Idea: anyone allowed by FR-128-04 may store a birthdate without SE; birthdates and ages are only shown with SE.
- Pros: data can be prepared before buying SE.
- Cons: the dialog would have to hide the stored value it edits; users enter data they never see.

Owner selected A on 2026-12-06. Normative outcome: spec FR-128-17 (with FR-128-02, 03, 05, 06 and the Settings section), S-128-27 … 29, ADR-128-01.
