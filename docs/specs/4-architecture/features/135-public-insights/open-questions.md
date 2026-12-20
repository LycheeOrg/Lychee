# Open Questions – Feature 135

Open questions for [Feature 135](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-135-01~~ | 135 | High | What is made public: one gallery-wide public Insights behind an admin switch, like `map_display_public` (A); a switch per album, read from the album (B); each user opts in for their own library (C) | Resolved (A; owner 2026-12-19, spec FR-135-01, FR-135-02, DO-135-01, DO-135-02, ADR-135-01) | 2026-12-19 | 2026-12-19 |
| ~~Q-135-02~~ | 135 | High | Which photos public Insights count: only photos a guest can find (browsable public albums, no password, not sensitive) (A); every photo of the published scope, private ones included, aggregates only (B); A plus albums the visitor unlocked with a password (C) | Resolved (A; owner 2026-12-19, spec FR-135-03, NFR-135-01, ADR-135-01) | 2026-12-19 | 2026-12-19 |
| ~~Q-135-03~~ | 135 | High | Which sections the public sees: every section except Storage, no scope or album selector (A); every section, Storage totals included (B); the admin picks the sections (C) | Resolved (A; owner 2026-12-19, spec FR-135-04, UI-135-01) | 2026-12-19 | 2026-12-19 |
| ~~Q-135-04~~ | 135 | Medium | Who reaches public Insights and where: guests on `/insights` from the left menu, logged-in users get a "Public gallery" scope beside their own (A); guests only, logged-in users unchanged (B); a separate `/insights/public` page for everyone (C) | Resolved (C; owner 2026-12-19, spec FR-135-05, API-135-01, UI-135-01, UI-135-02) | 2026-12-19 | 2026-12-19 |
| ~~Q-135-05~~ | 135 | Medium | Load from visitors: guests choose Library or Year only and their requests are throttled (A); all three periods, throttled (B); all three periods, no throttle (C) | Resolved (D, owner's own: guests cannot choose, Library only, no throttle; owner 2026-12-19, spec FR-135-06, NFR-135-02) | 2026-12-19 | 2026-12-19 |

## Question Details

### ~~Q-135-01~~ — What is made public

**Outcome (owner 2026-12-19): A.** SE setting `insights_public`, off by default; a gallery-wide public scope across every owner (FR-135-01, ADR-135-01).

**Context.** Insights (Feature 085) are login-only and cover one owner's library, the whole instance (admins) or an album tree the viewer owns ([ADR-085-02](../../../6-decisions/ADR-085-02-owner-scoped-insights.md)). The `/insights` web route uses `login_required:always`; `GetInsightsRequest::authorize()` refuses guests. Lychee already opens other pages to guests with instance switches: `map_display_public`, `timeline_photos_public`, `flow_public`; each shows guests what they could already see.

**Option A (recommended): one gallery-wide public Insights, admin switch.**
- Idea: an SE setting `insights_public` (off by default). When on, a "Public gallery" scope exists: Insights over the photos visitors can see (see Q-135-02), across every owner.
- Spec impact: FR-135-01, FR-135-02; new config row; `InsightsScope::publicGallery()`; ADR amending ADR-085-02.
- Pros: ✅ same shape as the map, timeline and flow switches; ✅ one cache entry per period for every visitor; ✅ one decision, taken by the operator.
- Cons: ❌ no way to publish only one photographer's figures on a multi-user instance; ❌ no per-album page.

**Option B: a switch per album.**
- Idea: album editors turn on "Public Insights" for an album; everyone who can open the album reads that tree's Insights from the album view (header button or the statistics drawer).
- Spec impact: new `base_albums` column, album edit drawer, album rights, entry from the album view.
- Pros: ✅ fine-grained (a trip, a project); ✅ reuses the album scope that exists.
- Cons: ❌ one cache entry per album and period; ❌ sub-albums hidden from the reader must be left out (as Statistics now does, #5147), so the album aggregate no longer matches the owner's; ❌ more UI.

**Option C: each user opts in for their own library.**
- Idea: a profile switch publishes that user's library Insights; visitors pick a photographer. Allowed only when an admin switch is on.
- Spec impact: new `users` column, profile UI, owner picker for guests, user list exposed to guests.
- Pros: ✅ consent of each photographer; ✅ fits multi-user instances.
- Cons: ❌ exposes the list of users to guests; ❌ two switches to explain; ❌ most instances have one photographer.

### ~~Q-135-02~~ — Which photos public Insights count

**Outcome (owner 2026-12-19): A.** Only photos a guest can find (FR-135-03, NFR-135-01, ADR-135-01).

**Context.** Owner Insights count every photo of the owner, private ones included. A public view built the same way publishes counts, capture times, devices and the located share of photos no visitor can open; the time-span cards also carry thumbnails (`ResolveInsightsThumbs`) and timeline events carry `photo_id`. #5147 just limited album statistics to browsable sub-albums for that reason. `PhotoQueryPolicy::applySearchabilityFilter()` already defines "photos a user can find" (browsable albums, validated uploads, optional sensitivity filter).

**Option A (recommended): only photos a guest can find.**
- Idea: the guest searchability rules (browsable albums: public, every ancestor public too; password-protected albums left out; validated uploads only; sensitive albums left out). The same set for every visitor, so it is cached once per period; logged-in users reading the public scope see the same figures.
- Spec impact: FR-135-03, NFR-135-01; `InsightsScopeQuery` gains a public branch (EXISTS over `photo_album` + browsable public albums); the revision covers that set.
- Pros: ✅ nothing published that a visitor could not already open; ✅ thumbnails safe by construction; ✅ consistent with map, timeline and #5147.
- Cons: ❌ the figures describe the public gallery, not the whole library; ❌ the browsability test costs more than an `owner_id` filter (to be measured on the 70,000-photo library of Feature 108).

**Option B: every photo of the published scope, aggregates only.**
- Idea: the public sees the owner's real figures; thumbnails and photo IDs are dropped for photos the visitor cannot open.
- Spec impact: FR-135-03; redaction step after the cache.
- Pros: ✅ the real library figures; ✅ no new query.
- Cons: ❌ publishes habits (when, where share, which devices) of private photos; ❌ the album count includes private albums.

**Option C: A plus albums the visitor unlocked.**
- Idea: password-protected albums count once the visitor unlocked them in the session.
- Spec impact: cache key includes the unlocked album IDs.
- Pros: ✅ exactly what the visitor can open.
- Cons: ❌ one cache entry per set of unlocked albums; ❌ more complex for little gain.

### ~~Q-135-03~~ — Which sections the public sees

**Outcome (owner 2026-12-19): A.** Every section except Storage, no scope or album selector (FR-135-04).

**Context.** The page has Overview, Storage, People, Places, Time span, Timeline, Calendar, Rhythm, Devices, Focal lengths, Exposure and Image formats. Storage reads `Statistics::sizeVariantSpace` / `albumSpace` / `totalAlbumSpace`, which are owner/admin-only and list album titles and owners. The scope selector is admin-only; the album selector lists owned albums.

**Option A (recommended): every section except Storage, no selectors.**
- Idea: visitors get Overview, People, Places, Time span, Timeline, Calendar, Rhythm, Devices, Focal lengths, Exposure, Image formats; the API returns no `storage` figures for the public scope; no scope or album selector, only the period.
- Spec impact: FR-135-04, UI-135-01; `InsightsResource::$storage` nullable (or zeroed) for the public scope.
- Pros: ✅ disk usage stays operator information; ✅ no album list for guests.
- Cons: ❌ the public page is shorter than the owner's.

**Option B: every section, Storage totals included.**
- Idea: total and average sizes shown; the meter, album table and space diagram hidden.
- Pros: ✅ "how big is this gallery" for visitors.
- Cons: ❌ disk figures are rarely meant for visitors.

**Option C: the admin picks the sections.**
- Idea: a multi-select setting of public sections.
- Pros: ✅ flexible.
- Cons: ❌ a new setting type to build and test; ❌ every section combination to support.

### ~~Q-135-04~~ — Who reaches public Insights and where

**Outcome (owner 2026-12-19): C.** A separate `/insights/public` page for guests and logged-in users, with its own left-menu entry; `/insights` keeps its scopes unchanged (FR-135-05).

**Context.** The left menu shows Insights only to logged-in users (`leftMenu.ts`). A logged-in non-admin sees only "My library".

**Option A (recommended): `/insights` for guests, plus a scope for logged-in users.**
- Idea: with the switch on, guests see the left-menu entry and `/insights` opens on the public scope; logged-in users keep "My library" and gain "Public gallery" in the scope selector (admins keep theirs too).
- Spec impact: FR-135-05, UI-135-01, UI-135-02; web route `login_required:root` instead of `always`; menu access rule.
- Pros: ✅ one page; ✅ a user can compare their library with the public gallery.
- Cons: ❌ the scope selector now shows to every logged-in user.

**Option B: guests only.**
- Idea: guests see the public scope; logged-in users unchanged.
- Pros: ✅ smallest change for users.
- Cons: ❌ a logged-in user sees less than a guest on that page.

**Option C: separate `/insights/public` page.**
- Idea: a second route and view for everyone.
- Pros: ✅ clean link to share.
- Cons: ❌ two entries in the menu; ❌ a second view to keep in step.

### ~~Q-135-05~~ — Load from visitors

**Context.** One aggregate over a 70,000-photo library takes seconds (Feature 108); each (scope, period) is cached one hour per revision. Year periods are bounded by the years list; Range periods are unbounded (any from–to pair is a new entry), so an anonymous visitor could make the server compute many aggregates.

**Option A (recommended): Library and Year only, throttled.**
- Idea: guests get Library and Year; the public API refuses `range` for guests (422); guest requests go through a rate limiter (for example 30 per minute per IP).
- Spec impact: FR-135-06, NFR-135-02; `GetInsightsRequest` rule; route throttle for guests.
- Pros: ✅ bounded number of cache entries; ✅ no unbounded work from anonymous users.
- Cons: ❌ visitors cannot pick a range.

**Option B: all three periods, throttled.**
- Pros: ✅ same page for everyone.
- Cons: ❌ each range is a fresh computation, only the throttle bounds it.

**Option C: all three periods, no throttle.**
- Pros: ✅ simplest.
- Cons: ❌ anonymous users can keep the server busy.

**Outcome (owner 2026-12-19): D, "guest can't choose".** Guests have no period selector: the public page always shows them the Library period, and the API refuses any other period from a guest (422). Logged-in users choose Library, Year or Range on the public page like on their own. With one public entry per revision for guests, no throttle is added.
