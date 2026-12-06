# Feature 128 – Person Birthdate and Age

| Field | Value |
|-------|-------|
| Status | Implemented, in review: PR #5074 (ADR-128-01) |
| Last updated | 2026-12-06 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #128 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
A Person (AI Vision, Feature 030) has a name, an optional linked user and a searchable flag, but no birthdate. This feature adds an optional birthdate to each Person, either a full date or a year only, and shows the person's age: on the faces recognised in a photo and on the photos of the person page (age on the photo's taken date), and on the People cards and the person page (current age). Two global settings (birthdate display, off by default; age display, on by default) and two per-person switches (hide birthdate, hide age, both off by default) decide what other logged-in users see; admins and the person's linked user always see both; guests never see either (ADR-128-01). Layers: one migration on `persons` (four columns), one config migration (two keys), a pure age calculator and a visibility helper, `UpdatePersonRequest`/`PeopleController::update()`, the merge in `PersonClaimController`, `PersonResource`, `FaceResource`/`PhotoFacesResource`, a person photos resource, the v8 person page, People cards, face overlay and photo details drawer, and the `people` and `all_settings` translations.

## Goals
- G1: The person's linked user and admins can set, change and clear a person's birthdate, as a full date or a year only, and its two hide switches (Q-128-01 A).
- G2: Logged-in users see the age of a recognised person on that person's face in a photo, when the person has a birthdate, the photo has a taken date and the settings allow it.
- G3: The person page shows the person's age on each of its photos (Q-128-05 B), and the birthdate with the current age; the People cards show the birthdate and the current age (Q-128-05 C).
- G4: The birthdate never reaches a viewer who may not see it: ages are computed on the server, and API resources leave the birthdate out for such viewers (NFR-128-02).

## Non-Goals
- N1: Guests: they never see a birthdate or an age, whatever the face permission mode (`public` included).
- N2: Searching, filtering or sorting by age or birthdate; person albums by age.
- N3: Birthday reminders, birthday albums, notifications.
- N4: Ages from anything but the photo's taken date (Q-128-03 A); ages for unassigned faces.
- N5: The MCP `list_people` tool and the v3 `GET /api/v3/People` (`PeopleListController`, used by face quick naming): unchanged.
- N6: Importing birthdates from contacts, EXIF or XMP person tags.
- N7: v7 (Q-128-06 A): v7 shows no birthdate or age and cannot set them. The v2 API fields exist for both frontends; v7 ignores them.
- N8: A date of death: the current age keeps counting.

## Settings

| Key | Category | Type | Default | Meaning |
|-----|----------|------|---------|---------|
| `ai_vision_face_birthdate_display_enabled` | AI Vision | boolean | `0` | Show people's birthdates to logged-in users. Admins and the person's linked user always see them. |
| `ai_vision_face_age_display_enabled` | AI Vision | boolean | `1` | Show people's ages (on their faces, their photos and their card) to logged-in users. Admins and the person's linked user always see them. |

Both: `required_keys` `ai_vision_enabled,ai_vision_face_enabled`, `level` 1 (Supporter Edition settings, FR-128-17), not expert, not secret, description and details in `lang/*/all_settings.php`, translated in every locale.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-128-01 | `persons` gains `birthdate` (date, nullable), `is_birthdate_year_only`, `is_birthdate_hidden`, `is_age_hidden` (booleans, default false). A year-only birthdate is stored as 1 January of that year with `is_birthdate_year_only` true. Existing persons get no birthdate and both switches off. The birthdate is a calendar date without a time zone: parsed and read as midnight UTC (`CalendarDateCast`), so a day the application time zone skips (Pacific/Apia, 30 December 2011) keeps its date. | Migration adds the columns; `Person` casts them. | – | – | None. | Owner request 2026-12-06 |
| FR-128-02 | `PATCH /api/v2/Person/{id}` accepts `birthdate`: a string `YYYY` (year only) or `YYYY-MM-DD` (full date), or `null` to clear it (clearing resets `is_birthdate_year_only` to false). | 200 with the updated `PersonResource`; stored `birthdate` and `is_birthdate_year_only` match the input. | 422 when not exactly `YYYY` or `YYYY-MM-DD`, not a real calendar date, after today (application time zone), or before year 1000. | 403 when the caller may not change it (FR-128-04). 422 "only available in the Supporter Edition" for a non-null value without SE (FR-128-17). | None. | Owner request 2026-12-06 |
| FR-128-03 | `PATCH /api/v2/Person/{id}` accepts `is_birthdate_hidden` and `is_age_hidden` (booleans). | 200, flags stored. | 422 when not boolean. | 403 when the caller may not change them (FR-128-04). 422 "only available in the Supporter Edition" for `true` without SE (FR-128-17). | None. | Owner request 2026-12-06 |
| FR-128-04 | Only the person's linked user and admins may change the birthdate and the two switches (`AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE`, admins through `before()`). The linked user may do so wherever they may open their own person (`canShowPerson`): every face mode except `restricted`. An unlinked person's birthdate is therefore admin only. A request that changes only these three fields needs this right alone, not the rename right (`CAN_MANAGE_PERSON`): in `privacy-preserving` mode the linked user changes their birthdate but may not rename. `PersonResource.can_edit_birthdate` tells the client whether the viewer passes this rule. | 200. | – | 403 when any of the three fields is present and the rule fails, or when the request also renames, relinks or changes `is_searchable` without those rights; nothing is stored (whole request refused, as for `is_searchable`). | None. | Q-128-01 A, ADR-128-01 |
| FR-128-05 | Birthdate visibility, with SE only (FR-128-17). `PersonResource.birthdate` (`YYYY` or `YYYY-MM-DD`, or `null`) is sent to: admins and the person's linked user, always; other logged-in users when `ai_vision_face_birthdate_display_enabled` is on and the person's `is_birthdate_hidden` is off; never to guests. | Viewer allowed: value sent. | – | Otherwise `null`. | None. | Owner request, Q-128-02 B, ADR-128-01 |
| FR-128-06 | Age visibility, with SE only (FR-128-17). Ages of a person (FR-128-08 … FR-128-10) are sent to: admins and the linked user, always; other logged-in users when `ai_vision_face_age_display_enabled` is on and the person's `is_age_hidden` is off; never to guests. Independent of the birthdate rules: a hidden birthdate with a visible age is allowed. | Viewer allowed: age sent. | – | Otherwise `null` (or no entry). | None. | Owner request, Q-128-02 B, ADR-128-01 |
| FR-128-07 | Age computation (DO-128-02), server side only, by `PersonAgeCalculator`: input the birthdate, the year-only flag and a calendar date. Full birthdate: `years` = completed years; when `years` is 0, `months` = completed months (0–11), else `months` is `null`; a 29 February birthday turns a year older on 1 March in non-leap years; `is_approximate` false. Year only: `years` = date year − birth year, `months` `null`, `is_approximate` true. A date before the birthdate (or before the birth year) gives no age. | Age record. | – | No birthdate, or date before birth: `null`. | None. | Q-128-04 A |
| FR-128-08 | Age on faces. `GET /api/v2/Photo/{id}/faces` (`PhotoFacesResource`) fills `FaceResource.person_age` for each assigned face whose person passes FR-128-06 and has a birthdate, on the photo's taken date (`taken_at` in `taken_at_orig_tz`). Photos without `taken_at` give no age (Q-128-03 A). Other `FaceResource` producers (face maintenance, clusters, assign and dismiss answers) send `person_age = null`; the v8 photo view refetches the photo's faces after an assignment. | `person_age` set. | – | `null`. | None. | Q-128-03 A, NFR-128-01 |
| FR-128-09 | Age on the person's photos. `GET /api/v2/Person/{id}/photos` answers a `PaginatedPersonPhotosResource`: the existing paginated photos plus `person_ages`, a map from photo id to the person's age on that photo's taken date, for the photos of the page that have one; empty when FR-128-06 refuses or the person has no birthdate. | Map filled. | – | Empty map. | None. | Q-128-05 B |
| FR-128-10 | Current age. `PersonResource.current_age` is the person's age today (application time zone), under FR-128-06 and FR-128-07; `null` otherwise. Every `PersonResource` answer carries it (`GET /People`, `GET /Person/{id}`, update, claim, merge). | Age sent. | – | `null`. | None. | Q-128-05 C |
| FR-128-11 | Merging (`POST /api/v2/Person/{target}/merge`): the target keeps its birthdate and switches. When the target has no birthdate, the source has one, and the caller may change the target's birthdate (FR-128-04), the target takes the source's birthdate, year-only flag and both switches. The merge runs in one transaction with both rows locked, so a birthdate edit committed meanwhile is not overwritten. | – | – | Otherwise the source's birthdate is dropped with the source. | None. | Lightweight decision 2026-12-06 (merge only receives faces into the target; writing its birthdate needs the target's right) |
| FR-128-12 | `POST /api/v2/Person` and `PersonFactory` (face assignment with a new name) create persons without a birthdate and with both switches off. | – | – | – | None. | Owner request (defaults) |
| FR-128-13 | v8 person page (`PersonDetail.vue`): under the counts, `🎂 <birthdate> (<current age>)` when `birthdate` is set (full date in the viewer's locale, `1990` for year only; Lychee's `cz` is the Intl locale `cs`); only `(<current age>)` when the birthdate is hidden but the age is not. When `can_edit_birthdate`, a ✎ button (or "Add birthdate" when none is set) opens the birthdate dialog (UI-128-03). Each photo tile with an entry in `person_ages` shows an age badge in its bottom-left corner. After a save, the page lists its photos again, drops photo pages asked before the save, and forgets the cached faces (`usePhotoFacesStore`) showing the person; a faces request still in flight no longer caches that person's faces, and the next read of its photo asks again; so no age from the previous birthdate remains. While one of the page's dialogs is open, its shortcuts are paused (Escape closes the dialog, not the page). | See UI-128-01 … 03, UI-128-06. | Dialog: year-only switch; year field (1000 … current year) or date field (`InputDatePicker`: segments in the page's locale with a calendar popover, 1000-01-01 … today, today taken when the dialog opens); Save disabled while invalid. | Server error: toast with its message; the page keeps the previous values. | None. | Q-128-05 A, B |
| FR-128-14 | v8 People cards (`PersonCard.vue`): a line `🎂 <birthdate> · <current age>` (or the part that is set) under the name when `birthdate` or `current_age` is set. | See UI-128-07. | – | – | None. | Q-128-05 C |
| FR-128-15 | v8 face overlay (`FaceOverlay.vue`): label `Name, <age>` when `person_age` is set, else `Name` as today; a long name is truncated, never the age, and the full label is the tooltip. Photo details drawer face list (`PhotoDetails.vue`): the age on a line of its own under the name. | See UI-128-04, UI-128-05. | – | – | None. | Q-128-05 A |
| FR-128-17 | Supporter Edition feature. Without SE (`request()->verify()->is_supporter()` false): both settings are SE settings (`level` 1: listed for a non-SE admin only with `enable_se_preview`, not changeable); no resource sends a birthdate, an age, or `can_edit_birthdate: true`, to anyone, admins and the linked user included, so the v8 line, badges, labels and dialog do not show; `PATCH /Person/{id}` refuses a non-null `birthdate` and a switch set to `true` (`StringRequireSupportRule`, `BooleanRequireSupportRule`), while clearing (`birthdate: null`, switches `false`) still passes. Stored birthdates and switches stay in the database and show again once SE is active; a merge still carries them (FR-128-11). The check is in `PersonalDataVisibility` (one place for what leaves the server) and in `UpdatePersonRequest`, not in `CAN_EDIT_PERSON_BIRTHDATE`, which admins pass through `before()`. | With SE: FR-128-02 … FR-128-16. | 422 "only available in the Supporter Edition". | – | None. | Q-128-07 A, ADR-128-01 |
| FR-128-16 | Age text (one client helper, `formatPersonAge()`): `is_approximate` → `~N`, or `< 1` when `years` is 0; exact with `years` 0 and `months` set → `N mo` (`people.age.months` through `trans_choice`, so a language can give plural forms); else `N`. | `34`, `7 mo`, `~34`, `< 1`. | – | – | None. | Q-128-04 A |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-128-01 | `GET /api/v2/Photo/{id}/faces`, `GET /api/v2/Person/{id}/photos` and `GET /api/v2/People` run the same number of queries as before the feature. | Photo view and listing latency. | Query-count assertions in the feature tests. | `GetPhotoFacesRequest` eager loads, `request()->configs()` | – |
| NFR-128-02 | No API resource sends a birthdate to a viewer FR-128-05 refuses, nor an age to a viewer FR-128-06 refuses. | Privacy (G4). | Feature tests per viewer (guest, other user, linked user, admin) and per setting / switch. | `PersonResource`, `FaceResource`, `PaginatedPersonPhotosResource` | ADR-128-01 |
| NFR-128-03 | The age calculator and the visibility rules are pure helpers (values in, record or boolean out), composed by the resources. | Straight-line increments (AGENTS.md). | Unit tests: leap day, birthday on the date, day before, year only, birth year, date before birth; each viewer kind × setting × switch. | – | AGENTS.md |

## UI / Interaction Mock-ups

Person page, birthdate visible, viewer may edit (UI-128-01):
```
+----------------------------------------------------------------------+
| <  Alice Martin                                                       |
+----------------------------------------------------------------------+
|   .------.    Alice Martin ✎                                          |
|  ( avatar )   142 photo(s) • 160 face(s)                              |
|   '------'    🎂 12 March 1990 (36) ✎                                 |
|               [☐ select] [⇲ merge] [👁 visible] [🗑]                   |
+----------------------------------------------------------------------+
```

Person page, year only, viewer may not edit; birthdate hidden but age visible on the right (UI-128-02):
```
|   .------.    Bob Martin              |   .------.    Carol Martin     |
|  ( avatar )   38 photo(s) • 41 face(s)|  ( avatar )   12 photo(s) • …  |
|   '------'    🎂 1962 (~64)           |   '------'    (8)              |
```

Birthdate dialog (UI-128-03), opened from ✎ or "Add birthdate":
```
+---------------------------------------------+
| Birthdate of Alice Martin                   |
|                                             |
|  Year only        [ off |●on ]              |
|  Year             [ 1990      ]             |
|   (off: Date      [ 1990-03-12 📅 ])         |
|                                             |
|  [✓] Hide birthdate from other users        |
|  [ ] Hide age from other users              |
|                                             |
|  [ Clear ]               [ Cancel ] [ Save ]|
+---------------------------------------------+
```

Face overlay with ages (UI-128-04):
```
+--------------------------------------------------+
|   +--------+        +--------+       +--------+  |
|   |  face  |        |  face  |       |  face  |  |
|   +--------+        +--------+       +--------+  |
|   [Alice, 34]       [Bob, ~62]       [Léa, 7 mo] |
+--------------------------------------------------+
```

Photo details drawer, people section (UI-128-05): the column is 56 px wide, so the age goes on its own line under the name:
```
| People in this photo                         |
|   (o)        (o)        (o)                  |
|  Alice       Bob        ???                  |
|   34         ~62                             |
```

Person page photo tiles with age badges (UI-128-06):
```
+-----------+ +-------------------+ +-----------+
|           | |                   | |           |
|           | |                   | |           |
| [34]      | | [33]              | |           |   <- no taken date: no badge
+-----------+ +-------------------+ +-----------+
```

People cards (UI-128-07):
```
+--------------+  +--------------+  +--------------+
|   (avatar)   |  |   (avatar)   |  |   (avatar)   |
| Alice Martin |  |  Bob Martin  |  |  Léa Martin  |
| 🎂 12/03/1990 |  |  🎂 1962 · ~64 |  |   · 7 mo     |
|   · 36       |  |              |  |              |
| 142 photo(s) |  | 38 photo(s)  |  | 9 photo(s)   |
+--------------+  +--------------+  +--------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-128-01 | Linked user sets `1990-03-12` on their person: stored, not year only; resource returns `1990-03-12`. |
| S-128-02 | Admin sets `1990` on an unlinked person: stored as `1990-01-01`, year only; resource returns `1990`. |
| S-128-03 | `birthdate: null` clears it and the year-only flag; faces and photos of that person get no age, `current_age` `null`. |
| S-128-04 | Invalid input (`1990-02-30`, `90`, `1990-3-1`, tomorrow, `0999`, `abcd`): 422, nothing stored. |
| S-128-05 | Other logged-in user who may rename the person sends `birthdate` or a switch: 403, nothing stored (unlinked and linked persons). |
| S-128-06 | Guest, `public` face mode, both settings on, switches off: `birthdate`, `current_age`, `person_age`, `person_ages` all empty. |
| S-128-07 | Other user, birthdate display off (default): `birthdate` `null`. |
| S-128-08 | Other user, birthdate display on, person not hidden: birthdate sent. |
| S-128-09 | Other user, birthdate display on, `is_birthdate_hidden`: `null`. |
| S-128-10 | Other user, age display on (default), person not hidden, photo with taken date: `person_age` and `person_ages` entry sent; `current_age` sent. |
| S-128-11 | Other user, age display off, or `is_age_hidden`: no ages. |
| S-128-12 | Birthdate hidden, age visible: ages sent, birthdate `null`. |
| S-128-13 | Admin and linked user, settings off and both switches on: birthdate and ages sent. |
| S-128-14 | Full birthdate 1990-03-12: date 2024-03-11 → 33, 2024-03-12 → 34. |
| S-128-15 | Birthdate 2000-02-29: 2023-02-28 → 22, 2023-03-01 → 23, 2024-02-29 → 24. |
| S-128-16 | Full birthdate 2024-01-31: 2024-01-31 → 0 years 0 months, 2024-02-29 → 0 years 0 months, 2024-03-01 → 1 month, 2025-01-30 → 0 years 11 months, 2025-01-31 → 1 year (months `null`). |
| S-128-17 | Year-only 1990: date 2024-01-01 and 2024-12-31 → `~34`; date in 1990 → `years` 0, approximate. |
| S-128-18 | Date before the birthdate (or before the birth year): no age. |
| S-128-19 | Photo without `taken_at`: no `person_age`, no `person_ages` entry. |
| S-128-20 | Merge by admin, target without birthdate: takes the source's birthdate and switches; target with one keeps it. |
| S-128-21 | Merge by a user who manages the source but not the target (target linked to someone else): target birthdate unchanged. |
| S-128-22 | `GET /Photo/{id}/faces`, `GET /Person/{id}/photos`, `GET /People` query counts unchanged (NFR-128-01). |
| S-128-23 | v8: label and badge text for `34`, `7 mo`, `~34`, `< 1`; dialog validation; edit button only with `can_edit_birthdate`. |
| S-128-24 | `privacy-preserving` mode: the linked user sets their birthdate and switches (200, `can_edit_birthdate` true) but not with a rename (403); another user gets 403. `restricted` mode: the linked user gets 403. |
| S-128-25 | Application time zone Pacific/Apia: `2011-12-30` is stored and returned as `2011-12-30`. |
| S-128-27 | No SE: admin and linked user get no `birthdate`, `current_age`, `person_age`, `person_ages` entry, and `can_edit_birthdate` false, from every route. |
| S-128-28 | No SE: `PATCH` with a birthdate or a switch set to `true`: 422 with the SE message, nothing stored; with `birthdate: null` and both switches `false`: 200. |
| S-128-29 | No SE: merge still carries the source's birthdate to a target without one. |
| S-128-26 | v8: after a save, a photo page asked before it is dropped and the cached faces showing the person are forgotten; the date bound is today when the dialog opens; page shortcuts pause while the dialog is open; Czech dates use `cs`. |

## Test Strategy
- **Unit (`tests/Unit`, `AbstractTestCase`):** `PersonAgeCalculatorTest` (S-128-14 … 18), `PersonalDataVisibilityTest` (S-128-06 … 13, 27 rules without HTTP, on a fake `ConfigManager` and licence).
- **REST API (`tests/Feature_v2`, `BaseApiWithDataTest`):** `PersonBirthdateUpdateTest` (S-128-01 … 05, 24, 25, 28), `PersonBirthdateVisibilityTest` (`GET /Person/{id}`, `GET /People`: S-128-06 … 13, S-128-22, S-128-27), `PhotoFacesAgeTest` (S-128-10 … 13, 19, 22), `PersonPhotosAgeTest` (S-128-10, 11, 19, 22), merge in the existing merge test class or a new `PersonMergeBirthdateTest` (S-128-20, 21, 29); `PhotoFacesAgeTest` and `PersonPhotosAgeTest` also cover S-128-27.
- **Frontend (v8, Vitest):** `formatPersonAge` unit test; `PersonDetail.test.ts` extended (birthdate line, edit button gating, badges); dialog validation (S-128-23); `PersonBirthdateDialog.test.ts`, `PersonDetail.test.ts` and `personAge.test.ts` (S-128-26).
- **Migrations:** no tests (owner rule); run on the dev database.
- **Docs/Contracts:** regenerated TypeScript types (`PersonResource`, `FaceResource`, `PersonAgeResource`, `PaginatedPersonPhotosResource`).

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-128-01 | `Person` columns `birthdate` (date, nullable, cast `date`), `is_birthdate_year_only`, `is_birthdate_hidden`, `is_age_hidden` (booleans, default false). | models, migrations |
| DO-128-02 | `App\DTO\PersonAge` (readonly): `years` (int ≥ 0), `months` (int 0–11 or `null`), `is_approximate` (bool). Serialized as `PersonAgeResource` with the same fields. | DTO, resources |
| DO-128-03 | `App\Actions\Person\PersonAgeCalculator::compute(Carbon $birthdate, bool $is_year_only, CarbonInterface $on): ?PersonAge` (pure). | actions |
| DO-128-04 | `App\Actions\Person\PersonalDataVisibility`, a service built by the container on `ConfigManager` and `VerifyInterface` (controller method injection, `resolve()` in resources; not scoped, so it never keeps a past request's licence): `isAvailable()` (SE active), `canSeeBirthdate(?User, Person)`, `canSeeAge(?User, Person)`, each reading its own display setting. Edit right: `AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE` (linked user; admins through `before()`), the rule of `CAN_CHANGE_PERSON_SEARCHABILITY`. | actions, policies |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-128-01 | REST PATCH `/api/v2/Person/{id}` | Optional `birthdate` (`YYYY`, `YYYY-MM-DD` or `null`), `is_birthdate_hidden`, `is_age_hidden`. | `UpdatePersonRequest`, `PeopleController::update()` |
| API-128-02 | Every `PersonResource` answer (`GET /People`, `GET /Person/{id}`, `POST /Person`, `PATCH /Person/{id}`, claim, selfie claim, merge) | New fields `birthdate` (string or `null`), `is_birthdate_hidden`, `is_age_hidden`, `current_age` (`PersonAgeResource` or `null`), `can_edit_birthdate`. | `PersonResource` |
| API-128-03 | REST GET `/api/v2/Photo/{id}/faces` | `FaceResource.person_age` (`PersonAgeResource` or `null`). | `PhotoFacesResource`, `FaceResource` |
| API-128-04 | REST GET `/api/v2/Person/{id}/photos` | Answer type `PaginatedPersonPhotosResource` = `PaginatedPhotosResource` fields + `person_ages` (photo id → `PersonAgeResource`). | `PersonPhotosController` |

### CLI Commands / Flags
None.

### Telemetry Events
None.

### Fixtures & Sample Data
None: tests create persons, faces and photos through the existing factories.

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-128-01 | Person page, birthdate shown, editable | `birthdate` set, `can_edit_birthdate`: date, current age, ✎. |
| UI-128-02 | Person page, read only / age only | `birthdate` and/or `current_age` set, no edit right. |
| UI-128-03 | Birthdate dialog | ✎ or "Add birthdate": year-only switch, field, two switches, Clear, Cancel, Save. |
| UI-128-04 | Face overlay label with age | `person_age` set. |
| UI-128-05 | Details drawer face with age | `person_age` set: age under the name. |
| UI-128-06 | Person page tile age badge | `person_ages[photo.id]` set. |
| UI-128-07 | People card birthdate / age line | `birthdate` or `current_age` set. |

## Telemetry & Observability
None: no new log lines or events.

## Documentation Deliverables
- Roadmap row for Feature 128.
- Knowledge map: Person model entry gains the birthdate columns, the switches, the age and visibility helpers.
- ADR-128-01 (edit rights and visibility of birthdates and ages).

## Fixtures & Sample Data
None.

## Spec DSL

```
domain_objects:
  - id: DO-128-01
    name: Person
    fields:
      - name: birthdate
        type: date|null
      - name: is_birthdate_year_only
        type: boolean
        default: false
      - name: is_birthdate_hidden
        type: boolean
        default: false
      - name: is_age_hidden
        type: boolean
        default: false
  - id: DO-128-02
    name: PersonAge
    fields:
      - name: years
        type: integer
        constraints: ">= 0"
      - name: months
        type: integer|null
        constraints: "0..11, only when years = 0 and not approximate"
      - name: is_approximate
        type: boolean
configs:
  - key: ai_vision_face_birthdate_display_enabled
    type: boolean
    default: false
  - key: ai_vision_face_age_display_enabled
    type: boolean
    default: true
routes:
  - id: API-128-01
    method: PATCH
    path: /api/v2/Person/{id}
  - id: API-128-02
    method: GET
    path: /api/v2/Person/{id}
  - id: API-128-03
    method: GET
    path: /api/v2/Photo/{id}/faces
  - id: API-128-04
    method: GET
    path: /api/v2/Person/{id}/photos
ui_states:
  - id: UI-128-01
    description: Person page birthdate, editable
  - id: UI-128-02
    description: Person page birthdate or age, read only
  - id: UI-128-03
    description: Birthdate dialog
  - id: UI-128-04
    description: Face overlay label with age
  - id: UI-128-05
    description: Details drawer face label with age
  - id: UI-128-06
    description: Person page tile age badge
  - id: UI-128-07
    description: People card birthdate and age line
```
