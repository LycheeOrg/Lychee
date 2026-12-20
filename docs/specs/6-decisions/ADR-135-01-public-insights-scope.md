# ADR-135-01: Public Insights cover the photos a guest can find

- **Status:** Accepted
- **Date:** 2026-12-19
- **Related features/specs:** Feature 135 (docs/specs/4-architecture/features/135-public-insights/spec.md), Feature 085 (docs/specs/4-architecture/features/085-library-insights/spec.md)
- **Related open questions:** Q-135-01, Q-135-02, Q-135-04, Q-135-05

## Context

Insights are login-only and scoped to one owner, the whole instance (administrators) or an album tree the viewer owns ([ADR-085-02](ADR-085-02-owner-scoped-insights.md)). Those aggregates count private photos: capture times, devices, located share, album counts. The owner wants Insights to be publishable. Lychee's other guest pages (`map_display_public`, `timeline_photos_public`, `flow_public`) open a page to guests and show them only what they could already see; album statistics were just limited to browsable sub-albums (#5147).

## Decision

- An SE setting `insights_public`, off by default, publishes one gallery-wide **public scope**, the same for every viewer (guests and logged-in users), served by `GET /api/v3/Insights/public` and the v8 page `/insights/public`. `/insights` and its scopes are unchanged.
- The public scope counts only the photos a guest can find: not trashed, validated, with at least one link to an album a guest can browse (every album on its path public, not link-required, no password) with no sensitive album on that path, the link not being a reject hidden from guests. Album and highlight counts read those public links only. Password-protected albums never count, even once unlocked.
- The public response has no Storage figures; the page shows no scope or album selector.
- Guests cannot choose the period: they get Library only, the API refuses other periods from them. Logged-in users choose any period on the public page.
- The public scope is cached under `public` per period and revision; its revision fingerprints the public links (so highlights and rejects on them count), the public access permissions and the settings that hide rejects from guests. Thumbnails are checked against the viewer's visibility on every request.
- ADR-085-02 still governs every other scope; this ADR adds the public scope beside them.

## Consequences

### Positive
- Nothing reaches a visitor that a guest could not already open; thumbnails and timeline photo IDs are public by construction.
- One cache entry for every guest: the aggregate is computed again when the gallery changes or the one-hour entry expires, not per visitor.
- Same shape as the map, timeline and flow switches.

### Negative
- Public figures describe the public gallery, not the photographers' libraries.
- The public stream tests album reachability per link, costlier than an `owner_id` filter.
- A second page and menu entry beside `/insights`.

## Alternatives Considered

- **Per-album switch (Q-135-01 B):** fine-grained, but one cache entry per album and readers' hidden sub-albums to subtract.
- **Per-user opt-in (Q-135-01 C):** consent per photographer, but exposes the user list to guests.
- **Every photo of the scope, aggregates only (Q-135-02 B):** real figures, but publishes the habits of private photos.
- **Unlocked albums included (Q-135-02 C):** exact, but one cache entry per set of unlocked albums.
- **Throttle with Library and Year for guests (Q-135-05 A):** more choice for guests, but more work per visitor.

## Security / Privacy Impact

Guests gain read access to aggregates over the public gallery only. No Storage figures, album titles or owner names are exposed. A permission change, a highlight or reject on a public link, or a change of the reject-hiding settings alters the revision, so cached figures follow it; thumbnails are re-checked per request against the viewer's visibility.

## Operational Impact

One more cache entry family (`insights:public:*`). Guest requests share one Library entry per revision of the public gallery: it is computed again when the gallery changes or the one-hour entry expires, and requests that miss it together each compute it. Logged-in users may compute Year and Range aggregates as on their own scope.

## Links

- Related spec sections: `docs/specs/4-architecture/features/135-public-insights/spec.md#functional-requirements` (FR-135-01 … FR-135-07), NFR-135-01 … NFR-135-03
- Related ADRs: ADR-085-02, ADR-085-03, ADR-129-03
