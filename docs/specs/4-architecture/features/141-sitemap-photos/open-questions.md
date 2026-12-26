# Open Questions – Feature 141

Open questions for [Feature 141](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-141-01~~ | 141 | High | Which photos and which image URLs may be listed | Resolved (A, ildyria 2026-12-26, spec FR-141-01, FR-141-02, FR-141-06, FR-141-07, ADR-141-01) | 2026-12-26 | 2026-12-26 |
| ~~Q-141-02~~ | 141 | Medium | Whether tag albums are listed too | Resolved (A, contributor 2026-12-26, spec N-141-01) | 2026-12-26 | 2026-12-26 |
| ~~Q-141-03~~ | 141 | Medium | What happens above 50,000 URLs | Resolved (A, contributor 2026-12-26, spec FR-141-10) | 2026-12-26 | 2026-12-26 |

## Question Details

### ~~Q-141-01~~ — Which photos and image URLs

**Context.** Feature 117 left photos out (N-117-01). Since v8, image URLs of albums without full photo access are encrypted (ADR-121-02), and each response encrypts them anew.

**Option A (recommended): images only with full photo access.** Photo pages for all listed albums. Images only where the album grants full photo access and the URL is plain and stable. None while secure or temporary links are on.
- Pros: the sitemap never reveals more than a guest already receives. Every URL stays valid.
- Cons: galleries without full photo access get pages only.

**Option B: encrypted URLs for the other albums.**
- Pros: more images listed.
- Cons: the URL of an image changes with every generated sitemap, so search engines cannot index it.

ildyria agreed to photos in the sitemap and then to A (thumbs-up) on 2026-12-26.

### ~~Q-141-02~~ — Tag albums

**Context.** Q-117-04 B leaves tag albums out of the sitemap.

**Option A (recommended): keep them out.**
- Pros: their photos are listed through their regular albums already. No duplicate pages.
- Cons: the tag album pages themselves stay unlisted.

**Option B: add a setting for public tag albums.**
- Pros: complete list of public albums.
- Cons: a third setting, and a second URL for each photo.

A selected on 2026-12-26.

### ~~Q-141-03~~ — More than 50,000 URLs

**Context.** The protocol allows 50,000 URLs per file. Albums alone rarely reach it, photos can.

**Option A (recommended): keep the cap and the warning of FR-117-08.** Albums first, then photos.
- Pros: small change, one route, one document.
- Cons: larger galleries list only part of their photos.

**Option B: a sitemap index with several files.**
- Pros: no limit.
- Cons: new routes, paging and cache entries.

A selected on 2026-12-26. B stays possible later without changing the settings.
