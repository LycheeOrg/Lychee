# Feature Plan 144 – Fix Owner Locked Cover

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete  
_Last updated:_ 2026-12-26

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
The owner and admins see the cover of their password albums in every listing, and the v2 `is_locked` flag follows the access rule (FR-144-01/02); guests without the password still see the padlock. The new cases red before the fix, green after, with no query per album (NFR-144-01); the browser check confirms the tile at 390 and 1280 px.

## Scope Alignment
- **In scope:** `ThumbAlbumResource` (`is_locked`), `AlbumListController::applyLockedCoverGate()` and its callers (`resolveCoverId()`, `BuildsAlbumCategoryResource`, `AlbumTagController::queryTags()`), eleven test cases, roadmap row.
- **Out of scope:** see the spec's Non-Goals.

## Dependencies & Interfaces
- `AlbumPolicy::canAccess()` (owner, own or group share, public without password or unlocked; admins pass in `before()`).
- `AlbumQueryPolicy::getComputedAccessPermissionSubQuery()`: the viewer's own row, else a group row, else the public row; only the public row can hold a password (`SetProtectionPolicy`).
- Callers of the v3 gate: `AlbumListController`, `AlbumRootController`, `BuildAlbumDataResource` (children, tag, person, search), `AlbumPinnedController`, `AlbumTagController`.

## Assumptions & Risks
- **Assumptions:** user and group permissions never carry a password, so the v3 gate needs no share check (S-144-06 guards this).
- **Risks / Mitigations:** none beyond the listing itself: the owner, admins and shared users can already open the album and see every photo in it.

## Implementation Drift Gate
2026-12-26, contributor self-review after T-144-01 … 03, all listed commands green.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-144-01 | `ThumbAlbumResource`: `!Gate::check(AlbumPolicy::CAN_ACCESS, …)` instead of `!isUnlocked()` | `AlbumsTest` (four new cases) |
| FR-144-02 | `applyLockedCoverGate()`: `isOwnerOrAdmin()`, shared with `rawCoverId()`; `toCategoryResource()` requires the viewer | `AlbumRootV3Test`, `AlbumChildrenDataV3Test`, `AlbumListV3Test`, `AlbumCategoryV3Test` (new cases) |
| NFR-144-01 | no query added; v3 reads `owner_id` from the row | query-count cases in `AlbumListV3Test`, `AlbumCategoryV3Test`; code review |

Findings: none.

## Increment Map
1. **I1 – Failing tests** (T-144-01). _Commands:_ `php artisan test --filter=<Class>` for `AlbumsTest`, `AlbumRootV3Test`, `AlbumChildrenDataV3Test`, `AlbumListV3Test`, `AlbumCategoryV3Test`. _Exit:_ the new cases red except the guards S-144-06 and S-144-11.
2. **I2 – Fix** (T-144-02). _Commands:_ as I1, plus the related classes listed in T-144-02, `vendor/bin/php-cs-fixer fix`, `make phpstan`. _Exit:_ all green.
3. **I3 – Docs and browser check** (T-144-03). Roadmap row, drift gate, throwaway instance at 390 and 1280 px.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-144-01 … 03 | I1, I2 / T-144-01, T-144-02 | `AlbumsTest` |
| S-144-04 … 06 | I1, I2, I3 / T-144-01 … 03 | `AlbumRootV3Test`; browser: root grid |
| S-144-07 | I1, I2 / T-144-01, T-144-02 | `AlbumChildrenDataV3Test` |
| S-144-08 | I1, I2 / T-144-01, T-144-02 | `AlbumListV3Test` |
| S-144-09 | I1, I2 / T-144-01, T-144-02 | `AlbumCategoryV3Test` |
| S-144-10 | I2, I3 / T-144-02, T-144-03 | existing #4704 cases; browser: guest |
| S-144-11 | I1, I2 / T-144-01, T-144-02 | `AlbumsTest`, `AlbumRootV3Test`; guards, green before and after the fix |

## Analysis Gate
2026-12-26, contributor self-review (maintainer review pending):
1. Specification completeness: **pass**. Goals, FR, NFR filled; one UI state with its ASCII mock-up (UI-144-01).
2. Open questions review: **pass**. None open, so no `open-questions.md`; no ADR (the listings now follow the existing access rule).
3. Plan alignment: **pass**. Links and success criteria match the spec.
4. Tasks coverage: **pass**. FR-144-01/02 map to T-144-01/02; tests (T-144-01) precede code (T-144-02); owner, admin, share and guest branches covered.
5. Working-agreement compliance: **pass**. No dependency, schema or response-shape change.
6. Tooling readiness: **pass**. Commands listed per increment.

## Exit Criteria
- All tasks `[x]`; the five test classes and the related ones green; `php-cs-fixer` and `make phpstan` clean; roadmap updated.

## Intent Log
- 2026-12-26: fix of discussion #4729. Read the discussion, `ThumbAlbumResource`, `AlbumProtectionPolicy`, `AlbumPolicy` (`canAccess()`, `before()`, `isUnlocked()`), `AlbumQueryPolicy` (computed and granting permission sub-queries), `AlbumListController`, `AlbumRootController`, `BuildAlbumDataResource`, `BuildsAlbumCategoryResource`, `AlbumPinnedController`, `AlbumTagController`, `SetProtectionPolicy`, the v8 tiles (`AlbumThumbVirtual.vue`, `AlbumListItemVirtual.vue`, `AlbumThumb.vue`) and `adaptAlbumChildTile.ts`, and the #4704 tests. Tests in a throwaway `ghcr.io/lycheeorg/lychee` container (PHP 8.5).
- Red on master: `AlbumsTest` 3 failed, 10 passed; `AlbumRootV3Test` 2 failed, 33 passed (the share case passed, so the v3 share path was already right); `AlbumChildrenDataV3Test` 1 failed, 24 passed; `AlbumListV3Test` 1 failed, 35 passed; `AlbumCategoryV3Test` 1 failed, 20 passed.
- Green: 13, 35, 25, 36 and 21 passed; the related classes 236 passed. `php-cs-fixer` clean after one alignment fix, `phpstan` no errors.
- Pre-review: added the S-144-11 guards for a user who is neither owner, admin nor shared (`AlbumsTest`, `AlbumRootV3Test`), green against the old code and the fix; `toCategoryResource()` takes the viewer as a required parameter; `!Gate::check()` instead of `Gate::denies()`, as elsewhere in `app/`. Counts above include the guards.
- Browser, throwaway instance, root grid at 390 and 1280 px, one public album and one public album with a password, both owned by the admin: before the fix the admin saw the padlock and the closed padlock badge on the password album; after it the cover and the open padlock badge. A guest saw the padlock before and after. No console errors apart from the instance's missing `dist/user.css` and `dist/custom.js`.

## Follow-ups / Backlog
- `adaptAlbumChildTile.ts` sets `is_locked` from `is_password_requireds`; no v8 tile that gets these tiles reads `is_locked` (the virtual tiles use `cover_id`), so it has no effect today.
- A password album without any photo still shows the padlock placeholder to its owner in v8: with no cover the tile cannot tell an empty album from a hidden cover.
