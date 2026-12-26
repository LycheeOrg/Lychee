# Feature Plan 142 – Fix Watermark Preview Direct Load

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete  
_Last updated:_ 2026-12-26

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
`/admin/watermark` opened directly or reloaded shows the stored settings (FR-142-01), and Save can no longer clear the watermark with an unloaded form (FR-142-02). The two new `WatermarkPreview.test.ts` cases red before the fix, green after; the browser check confirms both at 390 and 1280 px.

## Scope Alignment
- **In scope:** `WatermarkPreview.vue` (load trigger, Save guard), two test cases, roadmap row.
- **Out of scope:** see the spec's Non-Goals.

## Dependencies & Interfaces
- `LycheeState` (`is_se_enabled`, `is_se_preview_enabled`, set by `Gallery::Init`), `SettingsService` (`getAll`, `setConfigs`).
- Pattern: `GallerySizes.vue` (`watch(canEdit, …, { immediate: true })`) and its draft (`save()` returns early, Save disabled while not dirty).

## Assumptions & Risks
- **Assumptions:** all Watermarker keys share one level, so `GET /api/v2/Settings` returns all of them or none; a loaded flag is enough, no per-key bookkeeping.
- **Risks / Mitigations:** if SE turns off and on again while the page is open, the settings load again and replace unsaved edits. Accepted: `is_se_enabled` and `is_se_preview_enabled` are instance-wide (`InitConfig`) and change only with the licence or the SE preview setting.

## Implementation Drift Gate
2026-12-26, contributor self-review after T-142-01 … 03, all listed commands green.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-142-01 | `watch(isSeAvailable, …, { immediate: true })` replaces the `onMounted` check | "loads the settings when SE becomes available after mount"; browser check |
| FR-142-02 | `isLoaded`, set at the end of `loadSettings()`; Save `:disabled` and early return in `save()` | "clears nothing on Save before the settings are loaded"; browser check |
| NFR-142-01 | same pattern as `GallerySizes.vue` | code review |

Findings: none.

## Increment Map
1. **I1 – Failing tests** (T-142-01). _Commands:_ `npx vp test run resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`. _Exit:_ the two new cases red, the eleven existing green.
2. **I2 – Fix** (T-142-02). _Commands:_ as I1, `npx vp check` on the changed files, `npm run typecheck`, `npx vp test run`. _Exit:_ all green.
3. **I3 – Docs and browser check** (T-142-03). Roadmap row, drift gate, throwaway instance at 390 and 1280 px.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-142-01 | I1, I2, I3 / T-142-01 … 03 | test case; browser: direct load and reload |
| S-142-02 | I1, I2, I3 / T-142-01 … 03 | test case; browser: settings request held back |
| S-142-03 | I2 / T-142-02 | existing `WatermarkPreview.test.ts` cases |

## Analysis Gate
2026-12-26, contributor self-review (maintainer review pending):
1. Specification completeness: **pass**. Goals, FR, NFR filled; one UI state (Save disabled until loaded) with its ASCII mock-up (UI-142-01).
2. Open questions review: **pass**. None open, so no `open-questions.md`; no ADR (local fix inside one page).
3. Plan alignment: **pass**. Links and success criteria match the spec.
4. Tasks coverage: **pass**. FR-142-01/02 map to T-142-01/02; tests (T-142-01) precede code (T-142-02).
5. Working-agreement compliance: **pass**. No dependency, API or back-end change.
6. Tooling readiness: **pass**. Commands listed per increment.

## Exit Criteria
- All tasks `[x]`; `vp check`, `typecheck` and the full `vp test` run green; roadmap updated.

## Intent Log
- 2026-12-26: read `WatermarkPreview.vue`, its tests, `LycheeState.load()`, `SettingsController::getAll()` (all Watermarker keys are level 1) and the other v8 admin pages; only this page loads in `onMounted` behind an SE check. `GallerySizes.vue` has the same situation with rights and solves it with an immediate watch. All commands in a throwaway `node:22` container.
- Red: the two new cases failed, 11 passed; the Save case showed `setConfigs` called with `watermark_photo_id: ""`. With the watch alone the Save case stayed red (Save during the request), so the guard is needed as well. Green: 13 passed; `vp check` clean, `typecheck` clean, full run 158 files, 1266 tests passed.
- Self-review before the PR: the Save case also checks that Save is enabled once the settings arrive, and "draws the original of the watermark photo" checks a single settings request; the flag is named `isLoaded`, like `isSeAvailable`. Red again against the old component: 2 failed, 11 passed. Green: 13 passed; `vp check`, `typecheck` clean; full run 158 files, 1266 tests passed.
- Browser, throwaway instance with SE, 1280 and 390 px: with the settings request held back Save was disabled and a forced click sent nothing; direct load and reload each sent one `GET /api/v2/Settings` and filled the fields (id, size 30, opacity 60, bottom right, shift 12); Save sent the stored id, and after a reload the stored values were unchanged. No console errors apart from the instance's missing `dist/user.css` and `dist/custom.js`.

## Follow-ups / Backlog
- A failed settings load leaves the page on its defaults with Save disabled and no message on the page itself (HTTP errors other than 404 show the global error overlay); a message on the page could follow.
