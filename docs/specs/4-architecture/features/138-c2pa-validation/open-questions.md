# Open Questions – Feature 138

Open questions for [Feature 138](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-138-01~~ | 138 | High | Which validator checks the manifest: `c2patool` on the server, shipped in the Docker images (A); the pure-PHP library `provemark/c2pa-verifier` (B); the visitor's browser with `@contentauth/c2pa-web` (C); ExifTool reading the manifest without verifying it (D) | Resolved (A; owner 2026-12-22, spec FR-138-01 … 03, NFR-138-04, ADR-138-01) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-02~~ | 138 | High | Which signers count as trusted and how the lists stay current: official C2PA list plus the frozen interim list, shipped as a snapshot and refreshed by a scheduled command (A); official list only, same refresh (B); shipped snapshot only, no refresh (C); no trust evaluation, integrity only (D) | Resolved (A; owner 2026-12-22, spec FR-138-06, FR-138-07, D8, D9, D14, ADR-138-01) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-03~~ | 138 | High | What Lychee does with the verdict: record and show it, never refuse an upload (A); A plus a setting that refuses uploads whose manifest is invalid (B); B plus a setting that accepts only files with valid credentials (C) | Resolved (A; owner 2026-12-22, spec FR-138-04, NFR-138-01, N2) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-04~~ | 138 | High | Edition and frontend: validate and store on every edition, show on SE, v8 only (A); same, shown on Pro (B); shown on every edition, v8 only (C); every edition, v7 and v8 (D) | Resolved (C; owner 2026-12-22, spec FR-138-08, FR-138-09, N5, N9) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-05~~ | 138 | High | Who sees the Content Credentials of a photo: instance setting with the levels guest, authenticated, owner, admin, default `owner` (A); the same setting, default `guest` (B); everyone who can see the photo, no setting (C) | Resolved (A; owner 2026-12-22, spec FR-138-08 … 10) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-06~~ | 138 | High | Originals that Lychee rewrites (orientation fix, metadata embedding, auto-resize, rotate) stop verifying: keep the verdict of the upload and flag the file as modified by Lychee (A); A and leave originals with valid credentials untouched (B); Lychee signs what it changes (C) | Resolved (A; owner 2026-12-22, spec FR-138-05, FR-138-15, D2, ADR-138-01) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-07~~ | 138 | Medium | How much of the manifest is shown: a badge plus a summary panel, the raw report stored (A); a badge only (B); a full explorer with the ingredient tree and thumbnails (C) | Resolved (A; owner 2026-12-22, spec FR-138-11 … 14, D7, NFR-138-07) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-08~~ | 138 | Medium | Photos already in the library: checked from the Maintenance page and an artisan command (A); new uploads only (B); checked the first time a photo is opened (C) | Resolved (A; owner 2026-12-22, spec FR-138-16, FR-138-18) | 2026-12-22 | 2026-12-22 |
| ~~Q-138-09~~ | 138 | High | Photo versions (Feature 134, merged 2026-12-23; N8): the verdict is keyed by the photo, so a new version keeps the verdict of the replaced file. Refresh it like the other image data: forgotten on every switch, a version upload validated like a new photo, a restore queues the job (A); one verdict per version, keyed by the original or RAW size variant like `photo_version_checksums` (B); forgotten on every switch, left to the Maintenance backfill (C) | Resolved (B; owner 2026-12-23, spec D16, D17, FR-138-04, 05, 11, 12, 16, 18, 19, DO-138-01, ADR-138-01 amended) | 2026-12-23 | 2026-12-23 |

## Question Details

### ~~Q-138-01~~ — Which validator checks the manifest

**Outcome (owner 2026-12-22): A.** `c2patool` on the server, shipped in both Docker images; the answer is also the approval of the dependency (FR-138-01 … 03, ADR-138-01).

**Context.** Validating a C2PA manifest means parsing its JUMBF and CBOR structures, verifying the COSE signature and the certificate chain, checking the hash that binds the manifest to the bytes of the file, and comparing the signer with a trust list. Lychee has none of this: php-exif does not read JUMBF, and ExifTool (shipped in the images, 13.68) reads the manifest but verifies nothing. External tools are called with `Process::run` and array arguments (`App\Metadata\Writer`, `TagCopier`) and detected like `has_exiftool`. The Docker images are built for `linux/amd64` and `linux/arm64`. Every option adds a dependency, which AGENTS.md subjects to the owner's approval: the answer to this question is that approval.

**Option A (recommended): `c2patool` on the server.**
- Idea: the reference command-line validator of the Content Authenticity Initiative (c2pa-rs, MIT / Apache-2.0), shipped in both Docker images and run once per file. It reports the three states of the specification (`Invalid`, `Valid`, `Trusted`) with the status codes behind them.
- Spec impact: a Docker stage per image (the released Linux binary exists for x86_64 only, checked by SHA-256; arm64 is compiled from source in a Rust stage); `c2patool_path` and `has_c2patool` as for ExifTool; a Diagnostics line; an installation without the binary records nothing.
- Pros: ✅ the reference implementation, kept in step with the specification (2.x); ✅ covers what Lychee accepts: JPEG, PNG, WebP, AVIF, HEIC/HEIF, TIFF, DNG, JXL, GIF, MP4/MOV, PDF, ARW and NEF; ✅ the verdict is stored on the server, so tiles, API and guests without access to the original can use it; ✅ same pattern as ExifTool.
- Cons: ❌ a new binary in the images (size and arm64 build time to measure); ❌ installations outside Docker must install it themselves; ❌ one process per upload; ❌ a native tool parsing untrusted uploads (Rust, but still more attack surface; it must run without network, see D1 of the spec).

**Option B: pure-PHP library `provemark/c2pa-verifier`.**
- Idea: a Composer package (MIT, PHP ≥ 8.3, `ext-openssl`, `ext-mbstring`) that verifies JPEG, PNG, WebP and ISO BMFF files in PHP.
- Spec impact: one `composer.json` entry; no Docker change; a validation service calling the library.
- Pros: ✅ works on every installation, shared hosting included; ✅ no binary, no process.
- Cons: ❌ one maintainer, 1 GitHub star, about 7,300 installs, and its own description says it is "thoroughly tested and has never been used"; ❌ a security verdict would rest on an unproven implementation of the cryptography; ❌ no TIFF, DNG, JXL or PDF; ❌ nobody but that maintainer follows the specification changes.

**Option C: the visitor's browser, `@contentauth/c2pa-web`.**
- Idea: the official WebAssembly SDK validates the original when the photo view opens.
- Spec impact: an npm dependency and its WASM file in the v8 bundle; nothing stored on the server.
- Pros: ✅ official code; ✅ no server or Docker change.
- Cons: ❌ it needs the bytes of the original: viewers without full-photo access never receive it (Feature 121), and the others download the whole original for a badge; ❌ nothing is stored, so no badge on tiles, no API, no backfill; ❌ the trust lists must be shipped to the browser.

**Option D: ExifTool reads the manifest, nothing is verified.**
- Idea: show "carries Content Credentials" with the signer and tool the manifest claims.
- Spec impact: an `Extractor` field; no new dependency.
- Pros: ✅ no dependency; ✅ small.
- Cons: ❌ not validation: a forged or edited file shows the same as a genuine one, which misleads on a provenance feature.

### ~~Q-138-02~~ — Which signers count as trusted, and how the lists stay current

**Outcome (owner 2026-12-22): A.** Official list plus frozen interim list, shipped snapshot, weekly refresh with a setting to turn it off (FR-138-06, FR-138-07, D8, ADR-138-01).

**Context.** A manifest can be cryptographically intact and still signed by anyone with a self-made certificate. The specification therefore separates `Valid` (intact) from `Trusted` (intact and signed by a certificate that chains to a trust list). Two lists exist. The official C2PA trust list holds the certificate authorities certified by the conformance programme (started in mid-2025), with a second list for time-stamp authorities; both are PEM files published in the `c2pa-org/conformance-public` repository on GitHub. The interim list, used before that programme, was frozen on 2026-01-01: no new entries, existing certificates stay valid for legacy content, and validators "may consult both the frozen ITL and the C2PA trust list". c2patool downloads the lists at every run unless it is given local files.

**Option A (recommended): official list plus frozen interim list, shipped snapshot, scheduled refresh.**
- Idea: Lychee ships a snapshot of the official list, the time-stamp list and the frozen interim list. Validation only reads these local files. A weekly scheduled command downloads the two official lists from GitHub, checks that they parse as certificates and replaces the local copies; a setting turns the refresh off. The display tells the two tiers apart: "trusted" for the official list, "trusted (legacy list)" for the interim one.
- Spec impact: three PEM files in the repository; a scheduled artisan command and its setting; the verdict records which list matched and which list revision was used.
- Pros: ✅ recognises content signed before and after 2026; ✅ no network at validation (no delay per upload, works offline); ✅ new signers recognised without a Lychee release.
- Cons: ❌ one outbound request to GitHub per week unless turned off; ❌ a stored verdict reflects the list of the day it was checked, so a re-check is needed to apply a newer list; ❌ two tiers to explain.

**Option B: official list only, same refresh.**
- Idea: as A without the interim list.
- Spec impact: as A, two PEM files, one tier.
- Pros: ✅ the strict reading of the current specification; ✅ one tier.
- Cons: ❌ content signed with certificates of the interim list shows as "intact, signer not recognised", which is likely a large share of the signed photos existing today.

**Option C: shipped snapshot only, no refresh.**
- Idea: the lists change only with a Lychee release.
- Spec impact: as A without the command and its setting.
- Pros: ✅ no outbound traffic at all.
- Cons: ❌ a newly certified signer is not recognised until the next upgrade; ❌ a certificate authority removed from the list stays trusted until then.

**Option D: no trust evaluation.**
- Idea: integrity only: "intact" or "broken".
- Spec impact: no lists, no refresh, two states instead of three.
- Pros: ✅ the simplest; ✅ nothing to keep current.
- Cons: ❌ a self-signed manifest claiming to come from a camera shows as intact; ❌ drops half of what C2PA offers.

### ~~Q-138-03~~ — What Lychee does with the verdict

**Outcome (owner 2026-12-22): A.** Record and show, never refuse (FR-138-04, NFR-138-01).

**Context.** "Validation" can inform (record and show) or enforce (refuse uploads). Most photos carry no manifest. A manifest also breaks for innocent reasons: any tool that rewrites the file after signing (a metadata editor, an export plug-in) leaves a hash mismatch. Uploads have outcomes today (Feature 116: processing, completed, duplicate, skipped, failed), and settings are instance-wide.

**Option A (recommended): record and show, never refuse.**
- Idea: every upload is accepted as today; the verdict is stored and displayed.
- Spec impact: validation never fails an import (errors caught and logged, as FR-132-02).
- Pros: ✅ no upload regression; ✅ a broken manifest is shown as information, which is what it usually is.
- Cons: ❌ no gatekeeping for a gallery that wants only authenticated content.

**Option B: A plus a setting that refuses uploads with an invalid manifest.**
- Idea: `c2pa_reject_invalid`, off by default. Files without a manifest are still accepted.
- Spec impact: a new refusal path through web upload, import from server, `lychee:sync` and the upload status query.
- Pros: ✅ stops tampered files presented as signed.
- Cons: ❌ refuses files broken by an innocent edit; ❌ a new failure path on every import route.

**Option C: B plus a setting that accepts only files with valid credentials.**
- Idea: for newsroom-style instances: no manifest, no upload.
- Spec impact: as B, plus the choice between "valid" and "trusted" as the bar.
- Pros: ✅ a strong guarantee for the whole gallery.
- Cons: ❌ unusable for most libraries; ❌ in practice it calls for a per-album or per-user scope, against the instance-wide setting convention.

### ~~Q-138-04~~ — Edition and frontend

**Outcome (owner 2026-12-22): C.** Every edition, v8 only: no edition gate (FR-138-08, FR-138-09).

**Context.** Recent metadata features store their data on every edition and show it on SE in v8 only (Feature 132), or are Pro (129 culling, 133 comments). v7 has received no new panels lately. Display gating uses `support:se` / `support:pro` on routes and `ConfigIntegrity::SE_FIELDS` / `PRO_FIELDS` on settings.

**Option A (recommended): validate and store on every edition, show on SE, v8 only.**
- Idea: as Feature 132: the verdict is recorded for every upload whatever the edition, so an instance that becomes SE already has its data; badge, panel and endpoint need SE.
- Spec impact: `support:se` on the read endpoint, SE settings, v8 components, no v7 change.
- Pros: ✅ the Feature 132 precedent; ✅ no backfill when an instance upgrades.
- Cons: ❌ free instances run a validation they never show (one process per upload), unless a setting turns it off.

**Option B: same storage, shown on Pro, v8 only.**
- Idea: display behind `support:pro`.
- Spec impact: as A with the Pro gate.
- Pros: ✅ fits the professional-photographer positioning.
- Cons: ❌ a smaller audience for a feature whose value is public trust.

**Option C: every edition, v8 only.**
- Idea: no edition gate.
- Spec impact: as A without the gate.
- Pros: ✅ provenance for every Lychee gallery.
- Cons: ❌ no incentive towards SE or Pro.

**Option D: every edition, v7 and v8.**
- Idea: C plus the v7 photo details.
- Spec impact: v7 components and API v2 resources as well.
- Pros: ✅ reaches instances still on v7.
- Cons: ❌ the UI work twice, on a frontend that is being replaced.

### ~~Q-138-05~~ — Who sees the Content Credentials of a photo

**Outcome (owner 2026-12-22): A.** Setting `c2pa_visibility` with the levels guest, authenticated, owner, admin, default `owner` (FR-138-08 … 10).

**Context.** A manifest can name the signer (a person or an organisation), the camera or software, the edits made, the use of generative AI, and identity assertions (verified name, social accounts). Lychee gates comparable data with an instance-wide level: `lightroom_visibility` takes `guest`, `authenticated`, `owner` or `admin`, default `owner` (FR-132-07). The verdict concerns the original; a viewer without full-photo access sees a re-encoded variant of it.

**Option A (recommended): a level setting, default `owner`.**
- Idea: `c2pa_visibility` with the four levels of `lightroom_visibility` and the same owner rule; the administrator opens it to visitors with one change.
- Spec impact: an `AlbumPolicy` ability and its flag in the album rights, as FR-132-07 and FR-132-09.
- Pros: ✅ nothing new is shown to visitors after an upgrade until the administrator decides; ✅ the Feature 132 precedent.
- Cons: ❌ the feature is invisible to visitors until someone changes the setting, while visitors are the audience of Content Credentials.

**Option B: the same setting, default `guest`.**
- Idea: visitors see the credentials of every photo they can see, unless the administrator restricts it.
- Spec impact: as A.
- Pros: ✅ the feature does what Content Credentials are for from the first day.
- Cons: ❌ after an upgrade and a backfill, signer names and tools appear to visitors without a decision by the administrator.

**Option C: everyone who can see the photo, no setting.**
- Idea: credentials are public by nature.
- Spec impact: no ability, no setting.
- Pros: ✅ the simplest.
- Cons: ❌ no way to hide them on an instance that does not want signer names shown.

### ~~Q-138-06~~ — Originals that Lychee rewrites

**Outcome (owner 2026-12-22): A.** The verdict of the upload is kept and the file flagged once Lychee rewrote it (FR-138-05, FR-138-15, ADR-138-01).

**Context.** A manifest is bound to the exact bytes of the file. Lychee rewrites the stored original in four cases: the orientation fix at import (`auto_fix_orientation`, on by default) re-encodes it, and the untouched upload is put back only while `keep_original_untouched` is on (the default); metadata embedding (Feature 059, `embed_metadata_in_files_enabled`, off by default); auto-resize (Feature 126, opt-in); the manual Rotate. After any of them the stored file no longer verifies, or has lost its manifest, and that file is what a visitor downloads. Size variants are always re-encoded and never carry a valid manifest; the watermark only touches variants.

**Option A (recommended): the verdict of the upload, plus a flag when Lychee changed the file.**
- Idea: validate the file as uploaded, before any change, and keep that verdict. When Lychee rewrites the original, record it; the display then reads "Valid at upload. Lychee has since modified the stored file (resized, rotated or metadata written): the download no longer carries verifiable credentials."
- Spec impact: validation placed before the first rewriting step of the import; a `modified_by_lychee` marker set by the four rewriting paths.
- Pros: ✅ truthful about both moments; ✅ no behaviour change in features 059 and 126 or in Rotate.
- Cons: ❌ the downloaded original does not verify in another tool; ❌ the claim then rests on Lychee's word.

**Option B: A, and Lychee leaves originals with valid credentials untouched.**
- Idea: metadata embedding and auto-resize skip such photos (as sold originals are never resized, ADR-126-03); the orientation fix keeps their upload whatever `keep_original_untouched` says; the manual Rotate warns first.
- Spec impact: an exemption in three shipped features and a warning in Rotate.
- Pros: ✅ the download verifies anywhere; ✅ provenance from camera to visitor.
- Cons: ❌ changes three shipped features; ❌ "why was this photo not resized" needs explaining; ❌ larger scope.

**Option C: Lychee signs what it changes.**
- Idea: Lychee adds its own manifest, with the previous one as ingredient, using a certificate the administrator provides.
- Spec impact: key and certificate management, the signing path of the validator, new settings.
- Pros: ✅ what the specification intends for a tool that edits.
- Cons: ❌ a certificate the trust lists accept comes from the conformance programme; ❌ private key handling on the server; ❌ a feature of its own in size.

### ~~Q-138-07~~ — How much of the manifest is shown

**Outcome (owner 2026-12-22): A.** Badge plus summary panel, raw report stored (FR-138-11 … 14, D7).

**Context.** The validator returns the whole manifest store as JSON: the active manifest, its signer (issuer, name, signing time), the claim generator (camera or software), and assertions: actions (created, edited, with a digital source type such as camera capture or generative AI), ingredients (the files it was made from, each with its own manifest), thumbnails, identity. An ingredient thumbnail can show the picture before a crop.

**Option A (recommended): a badge plus a summary panel, the raw report stored.**
- Idea: a badge in the photo view with the state, and a panel with: the state and its reason, the signer and issuer, the signing time, what produced the file, the digital source type (camera, generative AI, composite), the list of actions and the number of ingredients. The full JSON report is stored, capped in size, so a later version can show more without validating again.
- Spec impact: a table with the state, a few summary columns and the report; one read endpoint; one v8 panel.
- Pros: ✅ answers who signed, with what, and whether AI was involved; ✅ modest UI.
- Cons: ❌ no ingredient tree.

**Option B: a badge only.**
- Idea: the state and the signer's name.
- Spec impact: the state and one column.
- Pros: ✅ minimal.
- Cons: ❌ says nothing about how the picture was made, which is what most viewers look for.

**Option C: a full explorer.**
- Idea: the ingredient tree with thumbnails and the validation of each manifest, like the Verify site of Content Credentials.
- Spec impact: thumbnail extraction and storage, a recursive view.
- Pros: ✅ complete.
- Cons: ❌ large UI; ❌ ingredient thumbnails can reveal what a crop removed; ❌ more storage.

### ~~Q-138-08~~ — Photos already in the library

**Outcome (owner 2026-12-22): A.** Maintenance card and `lychee:validate_c2pa`, which also re-checks after a trust list change (FR-138-16, FR-138-18).

**Context.** Feature 132 fills its data for older photos from a v8 Maintenance card and `lychee:extract_xmp_data`, in batches of `maintenance_processing_limit`, reading a temporary local copy for files on S3. A file Lychee already rewrote cannot be judged as it was uploaded (Q-138-06); `photos.original_checksum` differing from `photos.checksum` reveals some of these files.

**Option A (recommended): Maintenance card and artisan command.**
- Idea: as Feature 132: a count of unchecked photos, a "Check photos" button, and `lychee:validate_c2pa`, which can also check again the photos already checked once the trust lists changed. A stored file known to have been rewritten by Lychee is reported as modified, not as invalid.
- Spec impact: a maintenance endpoint pair, a job, a command, a v8 card.
- Pros: ✅ existing libraries get their verdicts; ✅ the same command applies a newer trust list.
- Cons: ❌ one process per photo across the library, plus a download per photo on S3.

**Option B: new uploads only.**
- Idea: no backfill.
- Spec impact: none beyond the import.
- Pros: ✅ the smallest.
- Cons: ❌ signed photos already in the library never get a verdict unless uploaded again.

**Option C: checked the first time a photo is opened.**
- Idea: opening a photo without a verdict queues its validation.
- Spec impact: a write triggered from a read path.
- Pros: ✅ no bulk run.
- Cons: ❌ load that follows the visitors; ❌ a library that is never fully checked.

### ~~Q-138-09~~ — The verdict once a photo has versions

**Outcome (owner 2026-12-23): B.** One verdict per file: `photo_c2pa` is keyed by the checked size variant, the migration edited in place (the branch is unreleased); the photo's verdict is that of its current ORIGINAL, else of its current RAW (spec D16, D17, FR-138-04, 05, 11, 12, 16, 18, 19, DO-138-01; ADR-138-01 decision 4 amended).

**Context.** Spec N8 deferred "verdicts per photo version" until Feature 134 landed; master brought it in on 2026-12-23 (PR #5145, ADR-134-01, with Features 136 and 137). `photo_c2pa` has one row per photo (DO-138-01). Two actions make another file current, both under the photo's file lock and both ending in `AfterSwitch`, which forgets faces, NSFW findings and palette (`ForgetImageData`) and re-reads the Lightroom edit: a version upload (`Create::handleVersion`) and a restore (`RestoreVersion`). Deleting a version only removes older ones. As merged, `ValidateC2pa` and `StoreC2paVerdict` run only in `Create::importStandalone` (new photos, the still of a live photo included): after a version upload or a restore, the photo shows the verdict, `has_c2pa` included, of a file that is no longer its current one. Each version keeps its own hashes in `photo_version_checksums` (Feature 136), so the backfill job can still tell a file Lychee rewrote (FR-138-16).

**Option A (recommended): refresh the verdict like the other image data.**
- Idea: `ForgetImageData` also deletes the `photo_c2pa` row on every switch. The version pipeline runs `ValidateC2pa` before `PlacePhoto` (the uploaded bytes, as for a new photo) and stores the verdict after the switch, under the lock. A restore queues `ValidateC2paJob` for the now-current file, outside the lock; until it has run the photo shows no Content Credentials.
- Spec impact: FR-138-04 covers version uploads, a new FR for the switch, N8 removed; `StoreC2paVerdict` accepts the version DTO (or a shared helper); no schema change.
- Pros: ✅ the verdict always describes the current file; ✅ follows what Feature 134 already does with faces, NSFW and palette; ✅ no migration change.
- Cons: ❌ a restore runs c2patool again, and its verdict appears only after the job; ❌ older versions have no verdict of their own.

**Option B: one verdict per version.**
- Idea: `photo_c2pa` keyed by the checked size variant (RAW, else ORIGINAL) instead of the photo, as `photo_version_checksums` is; readers join through the current version. A switch carries no data and re-runs nothing.
- Spec impact: DO-138-01 rewritten (migration edited in place, the branch is unreleased), every reader (`has_c2pa` in listings, details, `C2paController`, backfill candidates, `MarkC2paFileModified`, delete), the version guard test (ADR-134-01) applies to the new joins.
- Pros: ✅ a restore shows its verdict at once; ✅ the versions drawer could show a verdict per version later.
- Cons: ❌ largest change, every C2PA query touched; ❌ more joins on listing paths.

**Option C: forget on switch, backfill later.**
- Idea: as A, but a version upload is not validated and a restore queues nothing; the Maintenance card and `lychee:validate_c2pa` pick the photo up.
- Spec impact: one line in `ForgetImageData`, FR text.
- Pros: ✅ smallest.
- Cons: ❌ a signed version upload shows no Content Credentials until an admin runs the backfill; ❌ the recorded verdict is no longer the upload check (`is_upload_check` false) even for files Lychee never touched.
