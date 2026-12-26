# Feature 142 – Fix Watermark Preview Direct Load

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-26 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #142 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
The v8 watermark preview page (`/admin/watermark`, `WatermarkPreview.vue`) loaded its settings in `onMounted`, and only when SE was already available. Opened directly or reloaded, the page mounts before the `Gallery::Init` response has reached `LycheeState` (`is_se_enabled`, `is_se_preview_enabled`), so no `GET /api/v2/Settings` is sent and every field keeps its default: an empty watermark id, size 50, opacity 75, centre. Saving then sends these defaults, including `watermark_photo_id: ""`, and clears the configured watermark. Reached from inside the app the page works, because the init has finished by then. Present since the Watermarker module (#4534); found during the Feature 140 browser check. Layers: one Vue page.

## Goals
- The page loads its settings whenever it is opened, directly, by reload or from inside the app.
- Save never writes values the page has not loaded.

## Non-Goals
- A message on the page itself when the settings cannot be loaded: unchanged. HTTP errors other than 404 already show the global error overlay (`axios-config.ts`, `Error.vue`).
- Sending only changed keys, as the gallery sizes page does: not needed once Save waits for the load.
- Back end: no change.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-142-01 | The page loads the settings as soon as SE is available, also when that happens after mount. | One `GET /api/v2/Settings`; the fields show the stored values. | — | SE never available: the SE notice shows, nothing is loaded, as before. | — | Feature 140 browser check |
| FR-142-02 | Save stays disabled, and sends nothing, until the settings are loaded. | After the load Save works as before. | — | Load in flight or failed: Save stays disabled. | — | Same |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-142-01 | Follows the page pattern for values that may arrive after mount: `watch(…, { immediate: true })`, as `GallerySizes.vue` does for the rights. | Consistency | Code review. | — | `GallerySizes.vue` |

## UI / Interaction Mock-ups

UI-142-01, the Save row at the bottom of the settings panel; nothing else on the page changes:

```
+---------------------------------------------------------------------------------+
| Settings not loaded (request in flight or failed):  [ Save Settings ]  disabled |
| Settings loaded:                                    [ Save Settings ]  enabled  |
+---------------------------------------------------------------------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-142-01 | SE becomes available after mount (direct load, reload): the settings load and fill the fields. |
| S-142-02 | Save before the settings are loaded: the button is disabled and no `setConfigs` request is sent. |
| S-142-03 | SE already available at mount (in-app navigation): unchanged, the settings load at once. |

## Test Strategy
- **UI (JS):** `WatermarkPreview.test.ts` gains "loads the settings when SE becomes available after mount" (S-142-01) and "clears nothing on Save before the settings are loaded" (S-142-02), both red before the fix; the second also checks that Save is enabled once the load answers. A failed load leaves the page in the not-loaded state, which is the state S-142-02 tests. The existing cases mount with SE available and cover S-142-03; the first of them also checks that the settings are requested only once.
- **Browser:** a throwaway instance at 390 and 1280 px: direct load and reload fill the fields, Save is disabled while the settings request is held back, and Save keeps the watermark id.

## Interface & Contract Catalogue

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|----------------------------|
| UI-142-01 | Settings not loaded yet | Save disabled; the fields show their defaults until the load fills them. |

## Telemetry & Observability
No change.

## Documentation Deliverables
- Roadmap row 142.
- Knowledge map: no change (no new module or contract).

## Fixtures & Sample Data
None: the tests use the existing `SettingsService` mock.
