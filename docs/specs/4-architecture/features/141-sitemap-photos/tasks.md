# Feature 141 Tasks – Sitemap Photos

_Status: Complete_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.

## Checklist
- [x] T-141-01 – Settings: tests, migration, 26 languages (FR-141-01, FR-141-02).  
  _Verification commands:_ `php artisan test --filter=SitemapTest`, `vendor/bin/phpunit --testsuite Unit --filter Lang`

- [x] T-141-02 – Failing tests for the photo rows (FR-141-03 … FR-141-06, FR-141-08, FR-141-10, S-141-02 … S-141-08, S-141-10 … S-141-12, S-141-15, S-141-18).  
  _Verification commands:_ `php artisan test --filter=SitemapPhotosTest` (red)

- [x] T-141-03 – `SitemapPhotoRow` and `ListSitemapPhotos` (same IDs, NFR-141-01).  
  _Verification commands:_ `php artisan test --filter=SitemapPhotosTest`, `make phpstan`

- [x] T-141-04 – Cache key and flush, tests first (NFR-141-02, NFR-141-03, S-141-19).  
  _Verification commands:_ `php artisan test --filter=SitemapPhotosTest`

- [x] T-141-05 – Entries and view, tests first (FR-141-05, FR-141-09, FR-141-11, S-141-09, S-141-20).  
  _Verification commands:_ `php artisan test --filter=SitemapEntriesTest`, `php artisan test --filter=SitemapViewTest`

- [x] T-141-06 – `SitemapImages` and controller, HTTP tests first (FR-141-06, FR-141-07, S-141-01, S-141-13, S-141-14, S-141-16, S-141-17, S-141-19).  
  _Verification commands:_ `php artisan test --filter=SitemapTest`, `php artisan test --filter=ProtectedPhotoUrlGuardTest`

- [x] T-141-07 – Spec 117, roadmap and knowledge map.  
  _Verification commands:_ review

- [x] T-141-08 – Full gate and drift gate.  
  _Verification commands:_ `make formatting`, `make phpstan`, all test classes above
