# Feature 142 Tasks – Fix Watermark Preview Direct Load

_Status: Complete_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist
- [x] T-142-01 – Failing tests for the direct load (FR-142-01, FR-142-02, S-142-01, S-142-02).  
  _Intent:_ `WatermarkPreview.test.ts`: "loads the settings when SE becomes available after mount", "clears nothing on Save before the settings are loaded".  
  _Verification commands:_  
  - `npx vp test run resources/js/tests/v8/views/admin/WatermarkPreview.test.ts` (2 failed, 11 passed before T-142-02)

- [x] T-142-02 – Load on SE, Save after the load (FR-142-01, FR-142-02, NFR-142-01, S-142-01, S-142-02, S-142-03).  
  _Intent:_ `watch(isSeAvailable, …, { immediate: true })` instead of `onMounted`; `isLoaded` disables Save and makes `save()` return early until `loadSettings()` has filled the form.  
  _Verification commands:_  
  - `npx vp test run resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`  
  - `npx vp check resources/js/v8/views/admin/WatermarkPreview.vue resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`  
  - `npm run typecheck`  
  - `npx vp test run`

- [x] T-142-03 – Docs, drift gate and browser check (S-142-01, S-142-02).  
  _Intent:_ roadmap row, drift gate in the plan; throwaway instance at 390 and 1280 px.  
  _Verification commands:_ —

## Notes / TODOs
- None.
