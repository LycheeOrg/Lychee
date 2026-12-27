# Feature 144 – Fix Owner Locked Cover

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-26 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #144 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
When an album's public share has a password, the album listings treat it as locked for every viewer who has not typed the password in this session: the cover becomes the padlock placeholder (`/img/password.svg`) and the tile shows the closed padlock badge. The owner, admins and users with their own share never need that password (`AlbumPolicy::canAccess()`), yet they see the padlock too. Reported in discussion #4729 (Lychee 7.8.3) and confirmed by the maintainer.

Two places decide this:
- `ThumbAlbumResource` (v2 listings: root, tag page, search, paginated children) sets `is_locked` from the password and the session's unlocked albums only.
- `AlbumListController::applyLockedCoverGate()` (every v3 struct-of-arrays listing: root, children of an album, tag or person album, search, the flat `/Albums` list, pinned, tags) checks the joined `computed_access_permissions.password` and the unlocked albums. A user or group share is already right here: the join picks the viewer's own permission row, which has no password. The owner and admins have no row of their own, so the public row and its password come through.

Layers: one resource, one controller helper and its two callers.

## Goals
- The owner and admins see the cover of a password album in every listing.
- In the v2 listings `is_locked` is false for the owner, admins and users with their own share, as for a viewer who has unlocked the album.
- A viewer who needs the password still sees the padlock; the two locked-cover settings keep working for them.
- No extra query per album.

## Non-Goals
- `is_password_requireds` in the v3 listings: unchanged. It stays true for the owner and admins, so the tile shows the open padlock badge, as `is_password_required` does in v2.
- Frontend: no change. The v8 tiles take the badge and the placeholder from `cover_id`.
- Opening the album: unchanged, it already goes through `AlbumPolicy::canAccess()`.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-144-01 | `ThumbAlbumResource.is_locked` is true only when the album has a password and the viewer cannot access it (`AlbumPolicy::CAN_ACCESS` denied). | Owner, admin, own share or unlocked: `is_locked` false, `thumb` set. | — | Anyone else: `is_locked` true, `thumb` per the locked-cover settings, as before. | — | Discussion #4729 |
| FR-144-02 | The v3 cover gate passes the cover for the owner and admins. | `cover_ids[i]` set as for an unprotected album. | — | Anyone else without their own share: as before. | — | Same |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-144-01 | No query per album. v2: the policy reads the album's `access_permissions`, already loaded for the protection policy and the rights resource. v3: compares the row's `owner_id`, already selected, with the viewer. | Galleries with thousands of albums. | Code review; existing query-count tests in `AlbumListV3Test` and `AlbumCategoryV3Test` stay green. | — | Maintainer review rules |

## UI / Interaction Mock-ups

UI-144-01, a password album in the album grid; nothing else changes:

```
Owner or admin, before            Owner or admin, after             Guest without the password
+------------------+              +------------------+              +------------------+
| [eye][lock]      |              | [eye][open lock] |              |                  |
|                  |              |                  |              |                  |
|     padlock      |              |   cover photo    |              |     padlock      |
|                  |              |                  |              |                  |
| Theater          |              | Theater          |              | Theater          |
+------------------+              +------------------+              +------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-144-01 | v2 root listing, owner: `thumb` set, `is_locked` false, `is_password_required` true. |
| S-144-02 | v2 root listing, admin: `thumb` set, `is_locked` false. |
| S-144-03 | v2 root listing, user with their own share: `thumb` set, `is_locked` false. |
| S-144-04 | v3 root listing (`own`), owner: cover set, `is_password_requireds` true. |
| S-144-05 | v3 root listing (`shared`), admin: cover set. |
| S-144-06 | v3 root listing (`shared`), user with their own share: cover set, `is_password_requireds` false. Already right before this fix. |
| S-144-07 | v3 children of an album, owner: cover set. |
| S-144-08 | v3 flat `/Albums` list, owner: cover set. |
| S-144-09 | v3 tags listing, owner of a tag album with a chosen cover: cover set. |
| S-144-10 | A guest who has not unlocked: padlock, and the locked-cover settings, unchanged (existing #4704 cases). |
| S-144-11 | v2 and v3 root listings, a logged-in user who is neither owner, admin nor shared: padlock (`is_locked` true, `thumb` null, `cover_ids[i]` null). Already right before this fix; guards the new owner-or-admin branch. |

## Test Strategy
- **Feature_v2:** `AlbumsTest`: `testLockedAlbumShowsThumbToOwner`, `…ToAdmin`, `…ToSharedUser` (S-144-01 … 03), `testLockedAlbumHidesThumbFromOtherUser` (S-144-11).
- **Feature_v3:** `AlbumRootV3Test`: `testLockedAlbumShowsCoverToOwner`, `…ToAdmin`, `…ToSharedUser` (S-144-04 … 06), `testLockedAlbumHidesCoverFromOtherUser` (S-144-11); `AlbumChildrenDataV3Test::testLockedChildAlbumShowsCoverToOwner` (S-144-07); `AlbumListV3Test::testLockedAlbumShowsCoverToOwner` (S-144-08); `AlbumCategoryV3Test::testTagsShowLockedCoverToOwner` (S-144-09).
- The existing locked-cover cases in the same four classes cover S-144-10.

## Interface & Contract Catalogue

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-144-01 | REST v2 and v3 album listings | Same response shapes; `is_locked`, `thumb` and `cover_ids` follow FR-144-01/02. | No new field. |

`AlbumListController::applyLockedCoverGate()` takes the viewer (`?User $user`); its two callers pass it. `BuildsAlbumCategoryResource::toCategoryResource()` takes the viewer as a required parameter, so no caller gates as a guest by default.

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|----------------------------|
| UI-144-01 | Password album seen by its owner or an admin | Cover and open padlock badge, as after an unlock. |

## Telemetry & Observability
No change.

## Documentation Deliverables
- Roadmap row 144.
- Knowledge map: no change (no new module or contract).

## Fixtures & Sample Data
None: the tests create their albums with the factories and use the shared Feature_v2/Feature_v3 users.
