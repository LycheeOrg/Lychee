# Development Roadmap

High-level planning document for Lychee features and architectural initiatives.

## Active Features

| Feature ID | Name | Status | Priority | Assignee | Started | Updated | Progress |
|------------|------|--------|----------|----------|---------|---------|----------|
| 138 | [C2PA Validation](features/138-c2pa-validation/spec.md) | Testing | Medium | ildyria | 2026-12-22 | 2026-12-23 | Every edition, display v8 only: the C2PA manifest ("Content Credentials") of each upload is validated with `c2patool` (shipped in both Docker images, run without network) on the file as uploaded, and the verdict (none, invalid, valid, trusted on the official or the frozen interim list) stored in `photo_c2pa` with the tool's report; a file Lychee rewrites afterwards (orientation fix, metadata embedding, auto-resize, Rotate) keeps its verdict and is flagged; who sees it is `c2pa_visibility` (default `owner`); v8 shows a header badge and a summary panel; older photos are checked from the Maintenance page and `lychee:validate_c2pa`, trust lists refreshed weekly by `lychee:c2pa_trust_refresh` (ADR-138-01). Q-138-01 … 08 resolved (A A A C A A A A). Tasks T-138-01 … 42 done 2026-12-22, drift gate passed (plan.md): 193 PHP tests in the feature's own classes, Vitest 1069, 25 locales, translated. 2026-12-23: master merged in (Features 134, 136, 137): the C2PA pipes run in the shared `importStandalone` list, tests look photos up through `photo_version_checksums`, table-count tests at 62 (pgsql, sqlite) / 63 (mysql). Q-138-09 B (owner, same day): one verdict per file, `photo_c2pa` keyed by size variant (migration edited in place), the photo's verdict that of its current ORIGINAL else RAW, version uploads validated, restores show their own (I19, T-138-47 … 52 done). Left: full image build in CI (arm64 builds c2patool from source), one upload of a file signed by a real device, v8 browser pass. Branch `c2pa`. |
| 137 | [Live Video as a Size Variant](features/137-live-video-size-variant/spec.md) | In Progress | Medium | ildyria | 2026-12-21 | 2026-12-23 | After Feature 136: the live photo video becomes a `size_variants` row of a new type `LIVE` with its own disk and size, its hash in `photo_version_checksums`; `photos.live_photo_short_path` and `live_photo_checksum` dropped, `live_photo_content_id` stays. Q-137-01 A (stays at version 0), Q-137-02 B (API: `size_variants.live`, `live_photo_url` and `live_photo_checksum` removed, v7 and v8 updated), Q-137-03 A (counted in storage figures, `album_size_statistics.size_live`); ADR-137-01. Plan I1 … I9, tasks T-137-01 … 23, analysis gate passed 2026-12-21. Implemented 2026-12-21 (35 backend classes green on 8.6, key ones on 8.4, phpstan, typecheck, Vitest 1112), not committed; left: migration run on MySQL, browser pass. PR [#5163](https://github.com/LycheeOrg/Lychee/pull/5163) (CI green): review findings fixed 2026-12-21 (T-137-24, 25); Q-136-04 resolved D on 2026-12-23 (Feature 136). Q-137-04 A (2026-12-23): a still uploaded after its video takes the video photo's original row as its LIVE row, no file moved (FR-137-13, plan I11, T-137-29 … 33), implemented 2026-12-23 (181 tests green on 8.6 and 8.4, phpstan). Review of PR #5145 (2026-12-23, plan I12, T-137-36 … 39): the still is announced again after the hand-over, so its album counts the video as live video (FR-137-13); one live video entry in the download modal (UI-137-01). |
| 136 | [Photo Checksums on the Original](features/136-move-photo-checksums/spec.md) | In Progress | Medium | ildyria | 2026-12-21 | 2026-12-23 | Follow-up of Feature 134 (Q-134-25 C): `photos.checksum` and `photos.original_checksum` move into `photo_version_checksums`, one row per original of every version; a switch of version copies no hash; `live_photo_checksum` stays. Q-136-01 B (a RAW variant has a row with its own hash). Q-136-02 B (`''` only while the original is being written); ADR-137-01. Q-136-03 B (a RAW already known is recognised before its conversion). Plan I1 … I6, tasks T-136-01 … 19, analysis gate recorded 2026-12-21 (working-agreement item failed: code before the gate). Implemented 2026-12-21 after the owner's go (tests green on 8.6 and 8.4, phpstan clean), committed 4d42978c9, in `feat/v8/versions` since PR #5163 (2a38210a0); `SetChecksum.php` deleted. Q-136-04 D (2026-12-23, review of PR #5145): no photo response carries a hash (`PhotoResource`, the V3 details; the duplicate finder keeps its own), FR-136-08, plan I7, T-136-20 … 23, implemented 2026-12-23. Left: `down()` of the migration on the development database. |
| 134 | [Photo Versioning](features/134-photo-versioning/spec.md) | In Progress | Medium | ildyria | 2026-12-15 | 2026-12-22 | SE (Pro until 2026-12-18, Q-134-06 B), off by default (`photo_versioning_enabled`): an upload by the owner (trusted) into an album holding one photo of the same name (title vs file name, media extension dropped on both sides, same media kind) becomes a new version; the photo row is kept, file fields and faces/NSFW/palette/Lightroom edit refreshed. `size_variants.version` (0 current, -1 pending), switched by negative-value shifts in one transaction, no `MAX`; RAW stays current when the upload has none; `CurrentVersionScope` plus a guard test (ADR-134-01). v8 versions drawer opened from a `[ | ]` header button together with the comparison, beside the photo or from the bottom in portrait below `lg` (list, compare, download, make current, delete; Q-134-15 … 17 A); comparison of two versions with a before/after slider in place of the photo (Q-134-13 B, Q-134-14 A), side by side or stacked, wheel and keys; upload status `versioned`. Implemented 2026-12-17 and committed (`ae144cc0a` after rebase); comparison (I14, T-134-34 … 42) and the translations of every Feature 134 string (T-134-43) 2026-12-18; comparison tweaks (T-134-47) and the versions drawer (I16, T-134-48 … 52) 2026-12-19, uncommitted. Left: MySQL run of the shift tests and `EXPLAIN`, browser pass (comparison by mouse, touch, keyboard, wheel; versions drawer beside the photo and from the bottom, turning a phone, hover highlight). 2026-12-20: master merged in; versions uploaded on purpose from the drawer or the right-click menu (FR-134-20, 21; Q-134-19 A, 20 B, 21 B, 22 A), I17 … I21 and T-134-54 … 65 done (7093bbe0a); browser pass of it left too (drawer, menu, duplicate, video on an image, async queue). Then Q-134-24 A, Q-134-23 A: older versions keep their hashes (`photo_version_checksums`) and their files are duplicates of their photo (I22 … I24, T-134-66 … 70, dbd013ecc; new migration `2026_12_20_000001` for the dev DB). After merging Feature 131: versions refresh its position backups `initial_*` too (I25, T-134-71, 72). Q-134-12 A: on a `sync` queue the last chunk's answer carries the outcome and the v8 upload row reads "New version" (I11, T-134-26, 73); drift gate rerun complete, all tasks T-134-01 … 74 done, no open question. 2026-12-22: third review pass of PR 5145 (I39, T-134-101 … 105): version files answered `no-cache`, the live video moved with the current original only, an unreadable upload outcome no longer fails the upload, smart, tag and person album listings flushed on a version switch (`PhotoVersionChanged`). Branch `feat/v8/versions`. |

## Paused Features

| Feature ID | Name | Status | Priority | Reason | Paused Date |
|------------|------|--------|----------|--------|-------------|

## Completed Features

| Feature ID | Name | Completed | Notes |
|------------|------|-----------|-------|
| 135 | Public Insights | 2026-12-20 | [#5155](https://github.com/LycheeOrg/Lychee/pull/5155): SE `insights_public` (off by default) publishes Insights over the photos a guest can find (browsable public albums without password, nothing sensitive on the path, validated, guest-hidden rejects left out) at `GET /api/v3/Insights/public` and the v8 page `/insights/public`, for guests and logged-in users; no Storage, no scope or album selector, guests get Library only (ADR-135-01). |
| 133 | Album Comments | 2026-12-18 | [#5132](https://github.com/LycheeOrg/Lychee/pull/5132): Pro, v8-only comments on regular albums, optionally about a photo, behind `comments_enabled` and per-album Default / On / Off switches for users and guests; shown in the album's left column and a photo drawer, authors edit and delete for 10 minutes, admins moderate in bulk (ADR-133-01). Q-133-14 (comments about a photo hidden from the reader) still open. |
| 132 | XMP Import and Lightroom Edits | 2026-12-14 | [#5114](https://github.com/LycheeOrg/Lychee/pull/5114), [#5117](https://github.com/LycheeOrg/Lychee/pull/5117): XMP (sidecars included) read at import on every edition: rating, reject and colour label filled in, develop settings stored in `photo_lightroom_edits` (ADR-132-01); SE, v8-only Lightroom drawer and preset export; backfill from Maintenance and `lychee:extract_xmp_data`. |
| 131 | Photo GPS Edit | 2026-12-20 | [#5116](https://github.com/LycheeOrg/Lychee/pull/5116) (mlapaglia): edit, remove and reset a photo's latitude, longitude and altitude from the v7 and v8 edit forms like the taken date; the file's values kept in `initial_*` columns, three-state `is_gps_modified` on `PATCH /Photo` (ADR-131-01); map picker and decimal fields synced both ways; location decoded again and map/details caches evicted on change. |
| 130 | Magic Link Login | 2026-12-06 | [#5077](https://github.com/LycheeOrg/Lychee/pull/5077): Pro, v8-only sign-in by a mailed link, off by default and active only with a mail configuration; a stateless HMAC token keyed from `app.key` and checked by the `magic_link_login` middleware on the gallery route, never remembered, LDAP accounts excluded (ADR-130-01). |
| 129 | Album Photo Culling | 2026-12-09 | [#5078](https://github.com/LycheeOrg/Lychee/pull/5078): Per-album highlight, plus Pro, v8-only pick/reject and colour label behind `culling_enabled`; `grants_highlight`/`grants_cull` album rights, filters, `label:`/`cull:` search tokens and an instance setting that hides rejects (ADR-129-01 … ADR-129-03). |
| 128 | Person Birthdate and Age | 2026-12-06 | [#5074](https://github.com/LycheeOrg/Lychee/pull/5074): SE, per-person birthdate (full date or year only) with two hide switches, edited by the linked user or an admin; ages computed on the server and shown on faces, the person page and People cards (v8 only); admins and the linked user always see both, guests never (ADR-128-01). |
| 127 | X-Accel File Offload | 2026-12-05 | [#5070](https://github.com/LycheeOrg/Lychee/pull/5070): `/image`, `/Asset` and face photos are sent by the web server through `X-Accel-Redirect` behind `X_ACCEL_REDIRECT_ENABLED` (on by default in the LycheeOrg images), with Lychee's own Caddyfile, an nginx internal location, a signed probe and a Diagnostics check (ADR-127-01). |
| 126 | Auto-Resize Originals | 2026-12-05 | [#5067](https://github.com/LycheeOrg/Lychee/pull/5067): SE, v8-only opt-in resize of the original to a long/short edge limit, after upload or from the v8 Maintenance page and `lychee:resize-originals`, keeping its metadata; sold and shop-offered originals are never resized, failures are recorded, and resize, Rotate and S3 upload share a per-photo file lock (ADR-126-01 … ADR-126-04). 2026-12-17: CVE-2026-151084 hardening (`TagCopier` ignores JSON metadata, Docker images ship ExifTool 13.68, Diagnostics warning; T-126-51 … 53). |
| 125 | MCP Server | 2026-12-03 | [#5048](https://github.com/LycheeOrg/Lychee/pull/5048): MCP server at `/mcp` with 15 tools behind the `may_use_mcp` right, a v8 token dialog and its own `Mcp` test suite; read tools use the v3 listing API (ADR-125-01, ADR-125-02). |
| 124 | Tile Placeholders | 2026-12-03 | [#5060](https://github.com/LycheeOrg/Lychee/pull/5060): v8 album page and timeline load blurred tile placeholders ahead of the tiles from a `Photos/placeholders` tier, behind a `Gallery::Init` flag (ADR-124-01). |
| 123 | Property Contracts | 2026-12-01 | [#5038](https://github.com/LycheeOrg/Lychee/pull/5038), [#5050](https://github.com/LycheeOrg/Lychee/pull/5050): Album request values exposed as interface properties instead of getters (ADR-123-01). |
| 122 | Album EXIF Statistics | 2026-11-30 | [#5032](https://github.com/LycheeOrg/Lychee/pull/5032): Per-album EXIF counts computed server side and shown in the v8 statistics drawer (ADR-122-01). |
| 121 | Original Path Hardening | 2026-12-04 | [#5068](https://github.com/LycheeOrg/Lychee/pull/5068): Viewers without full-photo access never receive a path to the original: the live photo video needs full-photo access, and on v8 protected photos are served as `/image/<encrypted path>` checked by the temporary-link code (ADR-121-01, ADR-121-02). |
| 120 | Test Suite Speedup | 2026-11-29 | [#5027](https://github.com/LycheeOrg/Lychee/pull/5027): The `Integrate` workflow drops from 96 to 12 minutes with a new CI coverage strategy and shared Feature_v2 fixtures (ADR-120-01, ADR-120-02). |
| 119 | Background Photo Delete | 2026-11-29 | [#5018](https://github.com/LycheeOrg/Lychee/pull/5018): Photo deletes go through a trash table purged by a background job; Moderation deletes photos without an album (ADR-119-01). |
| 118 | Share Rights Decoupling | 2026-11-25 | [#5013](https://github.com/LycheeOrg/Lychee/pull/5013): `may_share` and `may_edit` user rights separated from `may_upload`; upload implies share and edit (ADR-118-01). |
| 117 | Google Sitemap | 2026-11-22 | [#4999](https://github.com/LycheeOrg/Lychee/pull/4999): `GET /sitemap.xml` lists guest-browsable albums, behind `sitemap_enable` (off by default, ADR-117-01). |
| 116 | Upload Status Query | 2026-11-19 | [#4992](https://github.com/LycheeOrg/Lychee/pull/4992): Async uploads query their outcome (processing, completed, duplicate, skipped, failed) by provisional ID (ADR-116-01). |
| 115 | Server Import Improvements | 2026-11-22 | [#4989](https://github.com/LycheeOrg/Lychee/pull/4989), [#4998](https://github.com/LycheeOrg/Lychee/pull/4998): Per-user `users.server_path` import root checked before any disk access; symbolic links never followed (ADR-115-01). |
| 114 | Fix Skipped Job Status | 2026-11-15 | [#4988](https://github.com/LycheeOrg/Lychee/pull/4988): Duplicate skips on async queues end as handled outcomes instead of failed jobs (ADR-114-01). |
| 113 | Fix S3 Asset CORS | 2026-11-11 | [#4980](https://github.com/LycheeOrg/Lychee/pull/4980): v8 S3 variants answer 200 JSON with the bucket URL instead of a 302 that failed the CORS preflight (ADR-113-01). |
| 112 | Fix Album Delete Timeout | 2026-11-28 | [#4997](https://github.com/LycheeOrg/Lychee/pull/4997): Album deletes process each chunk end to end, so albums with many photos no longer time out. |
| 111 | Login Rate Limit Feedback | 2026-11-08 | [#4964](https://github.com/LycheeOrg/Lychee/pull/4964): Inline feedback for throttled (429) password logins in v7 and v8. |
| 110 | Gallery Size Configuration | 2026-11-07 | [#4962](https://github.com/LycheeOrg/Lychee/pull/4962): v8 album tile width and gap configurable, previewed on `/admin/gallery-sizes` (ADR-110-01). |
| 109 | v8 Struct-of-Arrays Only | 2026-11-07 | [#4961](https://github.com/LycheeOrg/Lychee/pull/4961): `struct-of-array` and `nuxt_ui` flags removed; `V8_ENABLED` serves v8 on the v3 listing API (ADR-109-01). |
| 108 | Insights Speedup | 2026-11-07 | [#4959](https://github.com/LycheeOrg/Lychee/pull/4959), [#4960](https://github.com/LycheeOrg/Lychee/pull/4960): Every `GET /api/v3/Insights` query scales linearly, so libraries of about 70,000 photos answer within the 30 s limit. Q-108-06 open. |
| 107 | WebAuthn Library Replacement | 2026-11-04 | [#4957](https://github.com/LycheeOrg/Lychee/pull/4957): Archived `laragear/webauthn` replaced by `web-auth/webauthn-lib` ^5.3; stored keys converted in place (ADR-107-01, ADR-107-02). |
| 106 | On This Day Index | 2026-11-02 | [#4941](https://github.com/LycheeOrg/Lychee/pull/4941): Indexed `photos.month_day_key` replaces the `MONTH()`/`DAY()` scans of the On This Day smart album. |
| 105 | Album Edit Select Feedback | 2026-11-01 | [#4939](https://github.com/LycheeOrg/Lychee/pull/4939): v8 album edit drawer shows the applied value, "Default" entries and header/cover thumbnails. |
| 103 | Album Load Speedup | 2026-10-28 | [#4930](https://github.com/LycheeOrg/Lychee/pull/4930): `/gallery/{album_id}` and `Album::head` no longer load every photo of the album; less v8 work per tile (ADR-103-01). |
| 102 | Asset Endpoint Speedup | 2026-10-22 | [#4912](https://github.com/LycheeOrg/Lychee/pull/4912): Fewer queries per `GET /api/v3/Asset` request (ADR-102-01, ADR-102-02). Q-102-07 open. |
| 101 | JPEG XL Support | 2026-10-20 | [#4899](https://github.com/LycheeOrg/Lychee/pull/4899): `.jxl` uploads and `jxl` size variants; the Docker image ships ImageMagick with libjxl (ADR-101-01). |
| 100 | Google Motion Photos | 2026-10-19 | [#4900](https://github.com/LycheeOrg/Lychee/pull/4900), [#4933](https://github.com/LycheeOrg/Lychee/pull/4933): Motion Photo, Ultra HDR and legacy Android JPEGs import as live photos; `lychee:extract_motion_photos` backfills. |
| 099 | PDF Photo View | 2026-10-18 | [#4898](https://github.com/LycheeOrg/Lychee/pull/4898): v8: the wheel scrolls PDF pages instead of changing photo; dock hidden for PDFs. |
| 098 | Tag Albums Category | 2026-10-17 | [#4895](https://github.com/LycheeOrg/Lychee/pull/4895): Optional separate "Tag Albums" and "Person Albums" panels (`TA_separate_category`, `PA_separate_category`). |
| 097 | Open Album in New Tab | 2026-10-17 | [#4896](https://github.com/LycheeOrg/Lychee/pull/4896): "Open in a new tab" first in the single-album context menu, v7 and v8. |
| 096 | Vite+ Migration | 2026-10-17 | [#4891](https://github.com/LycheeOrg/Lychee/pull/4891): Vite+ (`vp`: Vite, Oxlint, Oxfmt) replaces ESLint, Prettier and the npm scripts (ADR-096-01). |
| 095 | Scrubber Label Formats | 2026-10-16 | [#4888](https://github.com/LycheeOrg/Lychee/pull/4888): Configurable date formats for the scrubber rail labels (year, month, day, hour). |
| 094 | Scrubber Adaptive Ticks | 2026-10-16 | [#4888](https://github.com/LycheeOrg/Lychee/pull/4888), [#4890](https://github.com/LycheeOrg/Lychee/pull/4890): v8 scrubber rail labels adapt to the granularity and the data span. |
| 093 | Face Quick Naming | 2026-10-15 | [#4886](https://github.com/LycheeOrg/Lychee/pull/4886): Keyboard-first v8 face naming view at `/people/quick-naming`. |
| 092 | Bucketing Refactor | 2026-10-16 | [#4883](https://github.com/LycheeOrg/Lychee/pull/4883): Granularity-free stored bucket keys; bucket IDs derived at read time. |
| 091 | Email as Login Username | 2026-10-14 | [#4871](https://github.com/LycheeOrg/Lychee/pull/4871): `email_login_enabled` lets users sign in with their email; the username wins on a collision. |
| 090 | Recompute Dispatch Deduplication | 2026-10-12 | [#4864](https://github.com/LycheeOrg/Lychee/pull/4864): A recompute job is queued only when no copy for the same target is waiting; recompute jobs run on a `low` queue (ADR-090-01). |
| 089 | Moderation History and NSFW Review | 2026-10-14 | [#4881](https://github.com/LycheeOrg/Lychee/pull/4881): Append-only moderation event log and a v8 NSFW findings page (ADR-089-01). |
| 088 | Frame Overlays | 2026-10-14 | [#4873](https://github.com/LycheeOrg/Lychee/pull/4873): Optional clock and info boxes over the v8 Frame, overridable per device by URL query (ADR-088-01). |
| 087 | Upload List Virtualization | 2026-10-09 | [#4859](https://github.com/LycheeOrg/Lychee/pull/4859): v8 upload modal rows virtualized with `@tanstack/vue-virtual`; rows that are uploading stay mounted. |
| 086 | Album Map Header | 2026-10-08 | [#4854](https://github.com/LycheeOrg/Lychee/pull/4854): v8 album header style `map`: the album's photos and GPX tracks on a Leaflet map. |
| 085 | Library Insights | 2026-10-07 | [#4848](https://github.com/LycheeOrg/Lychee/pull/4848): v8 Insights page replaces Statistics, served by `GET /api/v3/Insights` (ADR-085-01 to ADR-085-03). |
| 082 | 360° Photos | 2026-10-04 | [#4833](https://github.com/LycheeOrg/Lychee/pull/4833): Equirectangular photos flagged from XMP-GPano and shown as an interactive sphere in the v8 lightbox (ADR-082-01). |
| 081 | Configurable PDF MediaBox Match Limit | 2026-10-04 | [#4834](https://github.com/LycheeOrg/Lychee/pull/4834): `pdf_mediabox_max_matches` (default 25) replaces the hard-coded limit that rejected large scanned PDFs. |
| 080 | Versioning Code Simplification | 2026-10-03 | [#4830](https://github.com/LycheeOrg/Lychee/pull/4830): Version check reads `.git` locally; online updating removed. |
| 079 | Live Metrics Struct-of-Arrays | 2026-10-03 | [#4831](https://github.com/LycheeOrg/Lychee/pull/4831): `GET /api/v3/Metrics` feeds the v8 live-metrics drawer as a Struct-of-Arrays from a single query. |
| 078 | Lightbox Pan & Zoom | 2026-10-03 | [#4828](https://github.com/LycheeOrg/Lychee/pull/4828): Pan and zoom on still images in the v8 lightbox, with a minimap; `photo_click_action` picks rotate or zoom on click. |
| 077 | Upload Thumbnail Preview | 2026-10-02 | [#4825](https://github.com/LycheeOrg/Lychee/pull/4825): v8 upload rows show a miniature built in the browser from the local file. |
| 075 | Responsive Image Selection (srcset/sizes) | 2026-10-01 | [#4823](https://github.com/LycheeOrg/Lychee/pull/4823): `srcset`/`sizes` on album covers, photo view and embeds, so 1x screens stop loading 2x variants. |
| 074 | Global Gallery Password | 2026-09-27 | [#4799](https://github.com/LycheeOrg/Lychee/pull/4799): One shared gallery password gates anonymous visitors; the unlock lives in an encrypted cookie (ADR-074-01 to ADR-074-03). |
| 073 | Configurable Size-Variant Format and Quality | 2026-09-26 | [#4790](https://github.com/LycheeOrg/Lychee/pull/4790): `size_variant_format` (original, jpeg, webp) and `compression_quality` 0 to 100 with lossless WebP. |
| 072 | Move Grant & Edit-Grant Escalation Fix | 2026-09-25 | [#4787](https://github.com/LycheeOrg/Lychee/pull/4787): New `grants_move` share grant; cross-owner guards on photo and album copy, move and merge. |
| 071 | Album Date Scrubber | 2026-09-24 | [#4785](https://github.com/LycheeOrg/Lychee/pull/4785): Date scrubber in v8 album views; `album_date_scrubber_enabled` with a per-album override. |
| 070 | Fix Full-Photo-Access Over-Grant | 2026-09-22 | [#4777](https://github.com/LycheeOrg/Lychee/pull/4777), [#4783](https://github.com/LycheeOrg/Lychee/pull/4783): Full-resolution access decided per photo from real permissions, no longer from the share seed value. |
| 069 | Search Struct-of-Arrays | 2026-09-22 | [#4777](https://github.com/LycheeOrg/Lychee/pull/4777): v3 Struct-of-Arrays search endpoints (`/api/v3/Search/*`) used by v8. |
| 068 | Flow Struct-of-Arrays & Publish-Date Scheduling | 2026-09-17 | [#4754](https://github.com/LycheeOrg/Lychee/pull/4754): v3 Struct-of-Arrays Flow and album publish-date scheduling (`published_at`). |
| 067 | Map Geo-Bucketing | 2026-09-15 | [#4751](https://github.com/LycheeOrg/Lychee/pull/4751), [#4753](https://github.com/LycheeOrg/Lychee/pull/4753), [#4795](https://github.com/LycheeOrg/Lychee/pull/4795): Map page fetches grid buckets bounded by the viewport instead of every geotagged photo. |
| 066 | Timeline Struct-of-Arrays Refactor | 2026-09-11 | [#4734](https://github.com/LycheeOrg/Lychee/pull/4734): v8 Timeline moved from the v2 paginated API to v3 Struct-of-Arrays buckets. |
| 065 | Photo Listing Struct-of-Arrays Frontend Adoption | 2026-09-06 | [#4718](https://github.com/LycheeOrg/Lychee/pull/4718): v8 album photo grid virtualized over the v3 photo endpoints, all five layouts. |
| 064 | Photo Listing Struct-of-Arrays | 2026-09-05 | [#4718](https://github.com/LycheeOrg/Lychee/pull/4718): v3 Struct-of-Arrays album photo endpoints (buckets, photos, details). |
| 063 | Album Timeline Buckets Frontend Adoption | 2026-08-30 | [#4680](https://github.com/LycheeOrg/Lychee/pull/4680): v8 sub-album grid and list virtualized over the v3 album bucket endpoints. |
| 062 | Root Album Listing Struct-of-Arrays | 2026-09-02 | [#4680](https://github.com/LycheeOrg/Lychee/pull/4680): v3 Struct-of-Arrays root album listing (buckets, index, rights). |
| 061 | Album Timeline Bucket Aggregation | 2026-08-29 | [#4680](https://github.com/LycheeOrg/Lychee/pull/4680): v3 album children endpoints with timeline bucket aggregation (`albums.bucket_id`). |
| 060 | Database-Driven Title Sorting | 2026-08-28 | [#4677](https://github.com/LycheeOrg/Lychee/pull/4677): Title sorting done in the database; description sorting dropped, natural and lexicographic merged. |
| 059 | Embed Metadata in Original/RAW File | 2026-08-28 | [#4678](https://github.com/LycheeOrg/Lychee/pull/4678): Opt-in `embed_metadata_in_files_enabled` writes edited tags, rating and more into original and RAW files. |
| 058 | Album Listing v3 Adoption | 2026-08-22 | [#4652](https://github.com/LycheeOrg/Lychee/pull/4652), [#4654](https://github.com/LycheeOrg/Lychee/pull/4654): v8 album listing on `GET /api/v3/Albums`. |
| 057 | Album Listing v3 | 2026-08-22 | [#4652](https://github.com/LycheeOrg/Lychee/pull/4652): First v3 Struct-of-Arrays endpoint, `GET /api/v3/Albums` (ADR-0009). |
| 056 | API v3 Asset Retrieval | 2026-08-21 | [#4645](https://github.com/LycheeOrg/Lychee/pull/4645): `GET /api/v3/Photo/{photo_id}/Asset/{size_variant}` serves binaries directly. |
| 055 | Multi-Track Albums | 2026-08-18 | [#4637](https://github.com/LycheeOrg/Lychee/pull/4637): Albums hold several GPX tracks in a `tracks` table instead of `albums.track_short_path`. |
| 054 | Configurable Landing Page | 2026-08-11 | [#4606](https://github.com/LycheeOrg/Lychee/pull/4606): Configurable landing page: layouts, text, animation, links and featured items. |
| 053 | Album Listing Caching | 2026-08-10 | [#4602](https://github.com/LycheeOrg/Lychee/pull/4602): Album listing queries cached, with tag-based invalidation. |
| 052 | Managed Cache Service | 2026-07-28 | [#4594](https://github.com/LycheeOrg/Lychee/pull/4594), [#4597](https://github.com/LycheeOrg/Lychee/pull/4597): `ManagedCacheService` with tag bookkeeping on any cache driver, behind `managed_cache_enabled`. |
| 051 | v8 Admin Setup Page | 2026-07-26 | [#4567](https://github.com/LycheeOrg/Lychee/pull/4567): v8 admin setup page at `/setup-admin`, sharing `CreateInitialAdmin` with the Blade installer. |
| 050 | Album Tags | 2026-07-12 | [#4523](https://github.com/LycheeOrg/Lychee/pull/4523): Tags on albums (`albums_tags`), shown on tag pages and in search. |
| 049 | Migration to Nuxt UI | 2026-07-03 | [#4487](https://github.com/LycheeOrg/Lychee/pull/4487): v8 Nuxt UI tree served beside v7. T-049-41 to T-049-45 (route parity, cutover, v7 and PrimeVue removal) marked complete 2026-11-30. |
| 048 | Fix Multi-Group Permissions | 2026-07-01 | [#4482](https://github.com/LycheeOrg/Lychee/pull/4482): Album permissions merge every matching user and group grant instead of taking the first. |
| 047 | Person Smart Album | 2026-06-28 | [#4471](https://github.com/LycheeOrg/Lychee/pull/4471): Person smart albums (`PersonAlbum`) with AND/OR person matching, v8 with face recognition. |
| 046 | Tag Album Custom Cover | 2026-06-28 | [#4470](https://github.com/LycheeOrg/Lychee/pull/4470): Custom cover for tag albums (`tag_albums.cover_id`). |
| 045 | NSFW Detection & Moderation | 2026-06-21 | [#4441](https://github.com/LycheeOrg/Lychee/pull/4441): NSFW detection on upload and the moderation queue. |
| 044 | Folder Drag-and-Drop Album Creation | 2026-06-13 | [#4417](https://github.com/LycheeOrg/Lychee/pull/4417): Dropping a folder on the upload panel creates matching albums. Frontend only. |
| 043 | Webshop Print & Pixel Sizes | 2026-05-31 | [#4388](https://github.com/LycheeOrg/Lychee/pull/4388): Global print and pixel size catalogue, per-purchasable size prices, shipping address for print orders. Q-043-06 to Q-043-17 closed as implemented. |
| 042 | Photo Display Enrichment | 2026-06-12 | [#4411](https://github.com/LycheeOrg/Lychee/pull/4411): Part A: order items show their album title and thumbnail in the order download view. |
| 041 | Upload Photo Metadata | 2026-05-31 | [#4385](https://github.com/LycheeOrg/Lychee/pull/4385): `title` and `description` accepted at upload time; `expected_id` returned. |
| 040 | Disable Request Caching | 2026-05-18 | [#4362](https://github.com/LycheeOrg/Lychee/pull/4362): `cache_enabled` forced off by migration; its settings shown only with `ENABLE_REQUEST_CACHING=true`. |
| 039 | Lychee White Label | 2026-05-05 | [#4335](https://github.com/LycheeOrg/Lychee/pull/4335): `WHITE_LABEL_ENABLED` hides Lychee branding: menu section, login line, footer link and generator meta tag. |
| 038 | PDF Thumbnail Generation Fix | 2026-05-05 | [#4334](https://github.com/LycheeOrg/Lychee/pull/4334): Imagick reads PDFs from a temporary `.pdf` file instead of a stream, so complex PDFs get thumbnails. |
| 037 | Admin Dashboard & `/admin/` URL Reorg | 2026-04-22 | [#4312](https://github.com/LycheeOrg/Lychee/pull/4312): Admin dashboard with stats tiles; admin views moved under `/admin/`. |
| 036 | Photo Page URL | 2026-04-14 | [#4294](https://github.com/LycheeOrg/Lychee/pull/4294): Photo links carry `?page=N`, so direct links open photos past the first page of large albums. |
| 035 | Chunked Archive Download | 2026-04-18 | [#4300](https://github.com/LycheeOrg/Lychee/pull/4300): `download_archive_chunked` splits album ZIPs into numbered parts of `download_archive_chunk_size` photos (`GET /Zip/chunks`). |
| 034 | Bulk Album Edit | 2026-04-12 | [#4296](https://github.com/LycheeOrg/Lychee/pull/4296): Bulk album edit page. |
| 033 | Upload Trust Level | 2026-04-12 | [#4282](https://github.com/LycheeOrg/Lychee/pull/4282): Per-user `upload_trust_level` (`check`, `monitor`, `trusted`) and `guest_upload_trust_level` hide uploads until an admin validates them. |
| 032 | Security Advisories Check | 2026-04-06 | [#4263](https://github.com/LycheeOrg/Lychee/pull/4263): Diagnostics check against Lychee security advisories. |
| 031 | Configurable Webhooks | 2026-03-31 | [#4234](https://github.com/LycheeOrg/Lychee/pull/4234): Admin-defined outgoing webhooks on photo add, move and delete, with an optional secret header. |
| 030 | AI Vision Service | 2026-03-15 | [#4186](https://github.com/LycheeOrg/Lychee/pull/4186), [#4280](https://github.com/LycheeOrg/Lychee/pull/4280): AI Vision service; facial recognition part 1. |
| 029 | Camera Capture | 2026-03-18 | [#4209](https://github.com/LycheeOrg/Lychee/pull/4209): "Take Photo" in the add menu captures from the camera into the upload queue. Frontend only. |
| 028 | Search UI Refactor | 2026-05-30 | [#4179](https://github.com/LycheeOrg/Lychee/pull/4179): Search UI with a simple input and a collapsible advanced panel. |
| 027 | Search Refactoring | 2026-03-14 | [#4179](https://github.com/LycheeOrg/Lychee/pull/4179): Token grammar on `GET /Search` (tag, date, type, ratio, colour, EXIF, rating); plain-text queries unchanged. |
| 026 | Album Photo Tag Filter | 2026-03-09 | [#4163](https://github.com/LycheeOrg/Lychee/pull/4163): Filter album photos by tags. |
| 025 | Dynamic Landing Background Options | 2026-03-03 | [#4144](https://github.com/LycheeOrg/Lychee/pull/4144): Dynamic landing background modes. |
| 024 | CLI Sync File-List Support | 2026-03-03 | [#4143](https://github.com/LycheeOrg/Lychee/pull/4143): `lychee:sync` accepts file paths alongside directories. |
| 023 | Remember Me Login | 2026-03-01 | [#4134](https://github.com/LycheeOrg/Lychee/pull/4134): "Remember me" login. |
| 022 | Contact Form | 2026-03-01 | [#4132](https://github.com/LycheeOrg/Lychee/pull/4132): SE contact form with an admin message management page. |
| 021 | Album Variant ZIP Download | 2026-02-28 | [#4133](https://github.com/LycheeOrg/Lychee/pull/4133): Album ZIP download of a chosen size variant. |
| 020 | Raw Upload Support | 2026-02-28 | [#4130](https://github.com/LycheeOrg/Lychee/pull/4130): RAW uploads kept with a JPEG conversion; RAW download. |
| 019 | Friendly URLs (Album Slugs) | 2026-02-28 | [#4123](https://github.com/LycheeOrg/Lychee/pull/4123): Album slugs as friendly URLs. |
| 018 | Photo Albums Sidebar | 2026-02-26 | [#4122](https://github.com/LycheeOrg/Lychee/pull/4122): Photo sidebar links to the albums holding the photo. |
| 017 | Apply Renamer Rules & Watermark Confirm | 2026-02-26 | [#4121](https://github.com/LycheeOrg/Lychee/pull/4121): Apply renamer rules from the album view; watermark confirmation. |
| 016 | Bulk License Edit | 2026-02-27 | [#4120](https://github.com/LycheeOrg/Lychee/pull/4120): Bulk license edit. |
| 015 | Upload Watermark Toggle | 2026-02-24 | [#4114](https://github.com/LycheeOrg/Lychee/pull/4114): Per-upload watermark toggle; `watermark_optout_disabled` enforces watermarking. |
| 014 | Photo List View Toggle | 2026-02-24 | [#4113](https://github.com/LycheeOrg/Lychee/pull/4113): List view beside the square, justified, masonry and grid photo layouts. Frontend only. |
| 013 | Starred to Highlighted Rename | 2026-02-22 | [#4106](https://github.com/LycheeOrg/Lychee/pull/4106): Starred renamed highlighted (`is_highlighted`, `HighlightedAlbum`). |
| 012 | Embeddable Photo Album Widget | 2026-02-20 | [#3778](https://github.com/LycheeOrg/Lychee/pull/3778), [#3821](https://github.com/LycheeOrg/Lychee/pull/3821): Embeddable album and photo-stream JavaScript widget with an embed code generator. |
| 011 | My Rated Pictures Smart Albums | 2026-01-28 | [#4041](https://github.com/LycheeOrg/Lychee/pull/4041): My Rated Pictures and My Best Pictures smart albums. |
| 010 | LDAP Authentication Support | 2026-01-26 | [#4020](https://github.com/LycheeOrg/Lychee/pull/4020): SE LDAP authentication with auto-provisioning and group role mapping. |
| 009 | Rating Ordering and Smart Albums | 2026-01-28 | [#3984](https://github.com/LycheeOrg/Lychee/pull/3984): Sort photos by rating; rating smart albums. |
| 008 | Shared Albums Visibility Control | 2026-01-28 | [#3981](https://github.com/LycheeOrg/Lychee/pull/3981): Control over how shared albums are displayed. |
| 007 | Photos and Albums Pagination | 2026-01-14 | [#3952](https://github.com/LycheeOrg/Lychee/pull/3952): Paginated album and photo endpoints with three UI modes. |
| 006 | Photo Star Rating Filter | 2026-01-14 | [#3978](https://github.com/LycheeOrg/Lychee/pull/3978): Minimum-rating photo filter in the album view. |
| 005 | Album List View Toggle | 2026-01-04 | [#3930](https://github.com/LycheeOrg/Lychee/pull/3930): Album list view toggle. |
| 004 | Album Size Statistics Pre-computation | 2026-01-02 | [#3922](https://github.com/LycheeOrg/Lychee/pull/3922): Precomputed album size statistics. |
| 003 | Album Computed Fields Pre-computation | 2026-01-02 | [#3905](https://github.com/LycheeOrg/Lychee/pull/3905), [#3921](https://github.com/LycheeOrg/Lychee/pull/3921): Event-driven precomputed album fields (counts, dates, covers). |
| 002 | Worker Mode Support | 2025-12-28 | [#3903](https://github.com/LycheeOrg/Lychee/pull/3903): Docker worker mode for queue processing. |
| 001 | Photo Star Rating | 2025-12-27 | [#3899](https://github.com/LycheeOrg/Lychee/pull/3899): Per-user 1 to 5 star photo ratings. |

## Backlog

| Feature ID | Name | Priority | Notes |
|------------|------|----------|-------|
| – | Parallel test processes | Medium | From Feature 120 (Q-120-04 A, owner 2026-11-29: "not yet: we are using the same database, this would possibly create inter dependencies"). `brianium/paratest` is already a dev dependency. Needs a database and an uploads directory per worker (`TEST_TOKEN`), and a decision on how the shared Feature_v2 fixtures (ADR-120-02) are built per worker. Take it up only if the Feature 120 targets are missed. |
| – | v3 album photos with tag/person filter | Medium | From Feature 109 (Q-109-03 A): `tag_ids`/`tag_logic`/`person_id` on the v3 album photo endpoints so `isPhotoSoaActive` can go and v8 album views lose their v2 photo paging. |
| – | v3 tag page | Medium | From Feature 109: v8 `/gallery/tag/:id` still reads `GET /api/v2/Tag` (`TagState.ts`). |
| – | v3 People and person photos | Medium | From Feature 109: v8 People page and merge-person picker read paginated `GET /api/v2/People`; person detail reads `GET /api/v2/Person/{id}/photos`. v3 `GET /api/v3/People` exists (face quick naming only). |
| – | v3 Spotlight and landing-picker search | Low | From Feature 109: `useSpotlightRemoteSearch.ts` and `LandingConfig.vue` still call v2 `GET /api/v2/Search`. |
| – | `medium` through the v3 asset API | Low | From Feature 109 (Q-109-06 A "for now"): the v3 Flow header uses `small2x`; v2 used `medium` (sharper for tall headers and the "show more" view on 2x screens). Needs `SizeVariantAssetType::MEDIUM`. |

## Feature Directory Structure

Features are organized under `docs/specs/4-architecture/features/<NNN>-<feature-name>/`:

```
features/
├── 001-feature-name/
│   ├── spec.md    # Feature specification
│   ├── plan.md    # Implementation plan
│   └── tasks.md   # Task checklist
└── 002-another-feature/
    ├── spec.md
    ├── plan.md
    └── tasks.md
```

## How to Use This Roadmap

1. **Start a new feature:**
   - Assign next available feature ID (format: `###`)
   - Create feature directory: `features/<NNN>-<feature-name>/`
   - Author `spec.md` using [templates/feature-spec-template.md](../templates/feature-spec-template.md)
   - Add row to Active Features table

2. **Track progress:**
   - Update Status column (Planning → In Progress → Testing → Complete)
   - Update timestamps regularly
   - Keep Progress/Notes to one short sentence plus PR links; details live in the feature's `plan.md`
   - Create `plan.md` and `tasks.md` once spec is approved

3. **Complete a feature:**
   - Move row from Active to Completed
   - Keep the feature directory: it holds the analysis-gate and drift-gate records cited by specs and ADRs
   - Update related knowledge map entries

4. **Add to backlog:**
   - Add row to Backlog table
   - No feature directory needed until promoted to Active

## Status Values

- **Planning** - Specification in progress
- **In Progress** - Active implementation
- **Testing** - Code complete, under verification
- **Blocked** - Waiting on dependencies or clarification
- **Complete** - Delivered and verified

## Priority Levels

- **P0** - Critical (security, data loss, blocking production)
- **P1** - High (major features, significant user impact)
- **P2** - Medium (enhancements, minor features)
- **P3** - Low (nice-to-have, future considerations)

---

*Last updated: 2026-12-06 (130 moved to Completed)*