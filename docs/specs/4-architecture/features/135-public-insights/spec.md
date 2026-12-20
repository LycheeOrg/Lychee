# Feature 135 – Public Insights

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-20 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #135 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Insights (Feature 085) are login-only: every user reads their own library, administrators any owner or the whole instance, album owners their album trees ([ADR-085-02](../../../6-decisions/ADR-085-02-owner-scoped-insights.md)). This feature adds a public scope: an SE setting publishes Insights over the photos a guest can find in the gallery, on a separate `/insights/public` page that guests and logged-in users open from the left menu ([ADR-135-01](../../../6-decisions/ADR-135-01-public-insights-scope.md)).

Clarifications Q-135-01 … 05 are resolved (owner 2026-12-19); their history is in [open-questions.md](open-questions.md).

Layers: one config row; `InsightsScope::publicGallery()` and its branch in `InsightsScopeQuery`, `InsightsRevision`, `ComputeInsights`; `GET /api/v3/Insights/public` with its own request; `ResolveInsightsThumbs` limited to photos the viewer can open; `InitConfig` flag; v8 `/insights/public` route, view and left-menu entry; the sections and period controls shared with `/insights` (`InsightsSections.vue`, `InsightsPeriodControls.vue`, `useInsightsPeriod`).

## Owner requirements (2026-12-19)

- R1: it is possible to make Insights public.
- R2: one gallery-wide public Insights, turned on by an admin switch (Q-135-01 A).
- R3: public Insights count only photos a guest can find (Q-135-02 A).
- R4: the public sees every section except Storage, with no scope or album selector (Q-135-03 A).
- R5: a separate `/insights/public` page for everyone (Q-135-04 C).
- R6: guests cannot choose the period (Q-135-05 D).

## Goals

- G1: an administrator publishes Insights to visitors with one SE setting.
- G2: a visitor never learns anything about photos a guest could not open.
- G3: the work done for anonymous visitors does not grow with their number: they share one Library aggregate, computed again only when the gallery changes or its one-hour cache entry expires.

## Non-Goals

- N1: v7 (Insights is v8-only, ADR-085-01).
- N2: changes to the owner, whole-instance and album scopes of Feature 085, or to `/insights`.
- N3: new Insights sections; per-album or per-user publication (Q-135-01 B, C).
- N4: password-protected albums, even once unlocked by the visitor (Q-135-02 C).
- N5: a rate limiter for the public API (Q-135-05 D: guests share one Library cache entry, G3).
- N6: an SE preview of the public page.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-135-01 | SE setting `insights_public` (bool, default off, category `Gallery`) publishes the public scope. | Switch on, SE enabled: `GET /api/v3/Insights/public` answers guests and logged-in users. | Switch off: guest → 401, logged-in user → 403. | SE disabled: 402 (`support:se`). `login_required` on: guest → 401 (`login_required:root`). | None. | R1, R2, Q-135-01 |
| FR-135-02 | The public scope covers every owner: one aggregate for the whole gallery, the same for every viewer. It is cached under the key `public`. | Aggregates over the public set (FR-135-03). | — | — | None. | R2, Q-135-01 |
| FR-135-03 | A photo is in the public set when it is not trashed, is validated (`is_validated`), and has at least one public link: a `photo_album` row whose album a guest can browse (every album from the root to it is public: a public permission (`user_id` and `user_group_id` NULL), not link-required, no password) with no sensitive album (`is_nsfw`) on that path, and which is not a reject hidden from guests (`RejectedPhotosScope` for a guest, Feature 129). The album count covers those public albums (Library) or the public albums with a public link to a photo of the period (Year, Range). "Highlighted" counts photos highlighted on a public link (`photo_album.is_highlighted`), not `photos.is_highlighted`. Photos without an album never count. | Every section is computed over the public set only. | — | — | None. | R3, Q-135-02 |
| FR-135-04 | The public response carries `storage: null`; the public page shows Overview, People, Places, Time span, Timeline, Calendar, Rhythm, Devices, Focal lengths, Exposure and Image formats. Overview reads "Public gallery" and "Public albums" and drops the "Not in an album" card (always 0). No scope or album selector. | — | — | — | None. | R4, Q-135-03 |
| FR-135-05 | v8 page `/insights/public` (router name `insights-public`, web route without `login_required`, the API decides) with a left-menu entry "Public insights" in the main section, after Map, for guests and logged-in users while `Gallery::Init` reports `is_insights_public_enabled` (SE enabled, `insights_public` on, and the viewer logged in or `login_required` off). `/insights` and its entry stay as they are. | The page loads the public scope, Library period. | Flag off: no menu entry; opening the URL shows the error card of the page (API 401/403). | API error: the page leaves its loading state and shows the error card (as FR-085-21). | None. | R5, Q-135-04 |
| FR-135-06 | Guests cannot choose the period: the page shows them no period selector and always asks for Library; the API refuses any other period from a guest. Logged-in users choose Library, Year or Range on the public page as on `/insights`. | Guest: Library aggregate. Logged-in: chosen period. | Guest with `period` other than `library` → 422. Range with from > to → 422 (as FR-085-05). | — | None. | R6, Q-135-05 |
| FR-135-07 | Time-span thumbnails on the public page are resolved only for photos the viewer can open now (`PhotoQueryPolicy::applyVisibilityFilter` with the viewer and their unlocked albums); others get no thumbnail. | Thumbnails of public photos shown. | — | A photo made private since the aggregate was cached shows no thumbnail. | None. | R3, Q-135-02 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-135-01 | Public aggregates never include a photo outside the public set (FR-135-03). | Privacy (G2). | Feature tests with private, link-required, password-protected, sensitive, sensitive-parent, private-parent, unvalidated, trashed, unsorted and hidden-reject photos (S-135-03). | `AlbumQueryPolicy::appendUnreachableAlbumsCondition`, `appendRecursiveSensitiveAlbumsCondition`, `RejectedPhotosScope` | Q-135-02, ADR-135-01 |
| NFR-135-02 | The public scope is cached like the others (NFR-085-06) under (`public`, period, revision), one hour per entry; requests that miss the cache together each compute the aggregate. Its revision fingerprints the public links instead of the photos (number of public photos and their latest `updated_at`, number of public links, number of highlighted public links), the public permissions (count and latest `updated_at` of `access_permissions` rows with `user_id` and `user_group_id` NULL) and the settings that hide rejects from guests (`culling_enabled`, `rejected_photos_visibility`, `culling_visibility`), so publishing or hiding an album, a highlight or a reject on a public link, or a change of those settings recomputes it. | Load (G3); freshness after a permission, highlight, reject or setting change. | Feature tests: second guest request served from the cache; a newly public album, a highlight in a public album and a `culling_visibility` change alter the figures. | Laravel cache | Q-135-05 |
| NFR-135-03 | The public set is streamed like an album scope (NFR-108-01): pages of photo IDs over `photo_album`, the album condition as an uncorrelated `IN (public album IDs)` subquery, each page loaded by ID. Memory stays flat in the library size. | Large libraries (Feature 108). | Feature test with a chunk smaller than the photo count. | — | ADR-135-01 |
| NFR-135-04 | New strings in every locale; RTL layout unchanged. | i18n. | `php artisan lang:json` (if used), Vitest, visual check. | — | Coding conventions |

## UI / Interaction Mock-ups

Guest, switch on (UI-135-01):

```
┌──────────────────────────────────────────────────────────────────────────┐
│ ☰  Public insights                                                       │
├──────────────────────────────────────────────────────────────────────────┤
│ ┌──────────── PUBLIC GALLERY ──────────────┐ ┌──────────┐ ┌──────────┐   │
│ │  4 210                        ┌───────┐  │ │Highlight.│ │ Albums   │   │
│ │  [4 180 photos] [30 videos]   │newest │  │ │    96    │ │   23     │   │
│ │                               └───────┘  │ └──────────┘ │Public    │   │
│ └──────────────────────────────────────────┘              │albums    │   │
│                                                           └──────────┘   │
├─ PEOPLE ─────────────────────┬─ PLACES ──────────────────────────────────┤
├─ TIME SPAN ──────────────────┴───────────────────────────────────────────┤
├─ TIMELINE · CALENDAR · RHYTHM · DEVICES · FOCAL · EXPOSURE · FORMATS ────┤
│   (no period selector, no Storage section, no scope or album selector)   │
└──────────────────────────────────────────────────────────────────────────┘
```

Logged-in user, switch on (UI-135-02):

```
┌──────────────────────────────────────────────────────────────────────────┐
│ ☰  Public insights                                                       │
│     ( Library | Year [2025 ▾] | Range [2024-01-01 → 2024-12-31] )        │
├──────────────────────────────────────────────────────────────────────────┤
│   … same sections as the guest view, for the chosen period …             │
└──────────────────────────────────────────────────────────────────────────┘

Left menu, main section (guests and users): … Map · 📊 Public insights
Left menu, profile section (users only):    … Sharing · 📊 Insights
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-135-01 | Switch off: guest → 401, logged-in user → 403; `is_insights_public_enabled` false. |
| S-135-02 | Switch on: guest reads the public scope; photos of public albums of every owner are counted. |
| S-135-03 | Not counted: photo only in a private album, a link-required album, a password-protected album, a sensitive album, an album under a sensitive or private parent; an unvalidated photo; a trashed photo; an unsorted photo; a reject while rejects are hidden from guests. |
| S-135-04 | A photo in a public and a private album counts once; it is highlighted only when highlighted on a public link. |
| S-135-05 | Album count: public albums only (Library); public albums with a photo of the period (Year). |
| S-135-06 | Guest `period=year` or `range` → 422; logged-in user gets the Year and Range aggregates of the public set. |
| S-135-07 | The response has `storage: null`. |
| S-135-08 | Second guest request with an unchanged gallery is served from the cache; after an album is made public, a photo is highlighted in a public album, or `culling_visibility` hides a reject on a public link, the figures change. |
| S-135-09 | SE disabled: 402. `login_required` on: guest → 401. |
| S-135-10 | Time-span thumbnails present for public photos, missing for a photo the viewer cannot open. |
| S-135-11 | Public stream in pages smaller than the public set returns the same aggregate. |
| S-135-12 | v8: guest menu shows "Public insights" only when the flag is on; the guest page has no period selector and no Storage section. |
| S-135-13 | v8: a logged-in user picks Range without both dates, or with the start after the end: no request, the previous figures and any pending answer are dropped, a hint asks for the dates. A failed user load shows the error message instead of loading forever. |

## Test Strategy

- **REST API (v3):** `tests/Feature_v3/Insights/PublicInsightsTest.php` for S-135-01 … S-135-11 (red first), on `BaseApiWithDataTest` fixtures plus photos placed in purpose-built albums.
- **Gallery::Init:** flag in an existing `InitConfig` test or a new case in `PublicInsightsTest`.
- **Frontend (v8):** Vitest for the left-menu rule and the public view (guest: no period selector, no Storage; incomplete Range; failed user load); `vp run typecheck`; browser pass as guest, user and admin.
- **Unchanged scopes:** existing `Feature_v3` Insights tests stay green.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-135-01 | Config `insights_public` (bool, `Gallery`, level 1 SE, default `0`), listed in `ConfigIntegrity::SE_FIELDS`. | configs |
| DO-135-02 | `InsightsScope::publicGallery()`, `isPublic()`, cache key `public`. | DTO, actions |
| DO-135-03 | `InsightsResource::$storage` becomes `?StorageData` (null for the public scope). | resources, TypeScript |
| DO-135-04 | `InitConfig::$is_insights_public_enabled`. | resources, TypeScript |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-135-01 | REST GET /api/v3/Insights/public | Public aggregates. Query: `period` (guests: `library` only), `year`, `from`, `to`. | `InsightsController::publicGallery`, `GetPublicInsightsRequest`; middleware `support:se`, `login_required:root`. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-135-01 | Guest view | Flag on, guest: public scope, Library, no controls. |
| UI-135-02 | Logged-in view | Flag on, logged in: public scope with the period selector. |
| UI-135-03 | Menu entry | "Public insights" in the main section, after Map, shown while `is_insights_public_enabled`. |
| UI-135-04 | Incomplete Range | Logged in, Range without both dates or reversed: no figures, the hint `insights.period.incomplete` in their place. |

## Documentation Deliverables

- [ADR-135-01](../../../6-decisions/ADR-135-01-public-insights-scope.md) (public scope; amends ADR-085-02), ADR index row.
- Roadmap row; knowledge map entry for the public scope.
