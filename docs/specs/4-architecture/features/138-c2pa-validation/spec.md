# Feature 138 – C2PA Validation

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-24 (review of PR #5169) |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #138 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

Cameras, phones, editing software and image generators can sign a file with a C2PA manifest ("Content Credentials"): a signed record, embedded in the file, of who or what produced it and how it was edited, bound to the bytes of the file by a hash. Lychee ignored these manifests. This feature validates the manifest of each uploaded file with `c2patool`, stores the verdict, and shows it in the v8 photo view to the users an instance setting names ([ADR-138-01](../../../6-decisions/ADR-138-01-c2pa-validation-with-c2patool.md)).

All clarifications (Q-138-01 … 09) are resolved; their history is in [open-questions.md](open-questions.md).

Layers: both Dockerfiles (a `c2patool` stage); trust lists shipped under `resources/c2pa/`; a validation service (`App\Metadata\C2pa`); the photo create pipeline and its new-version pipeline (Feature 134); a migration (new table `photo_c2pa`, one row per checked file) and settings; the three places that rewrite an original (`EmbedMetadataJob`, `ResizeOriginal`, `Rotate`); `AlbumPolicy` and the album rights resource; one API v3 read endpoint and the v3 details tier; a v2 maintenance endpoint; two artisan commands and a schedule entry; Diagnostics; the v8 photo view, details drawer and Maintenance page. v7, API v2 photo resources and the MCP tools are unchanged.

## Owner requirements (2026-12-22)

- R1: "We would like to add C2PA validation of photos."
- R2: `c2patool` on the server, shipped in the Docker images (Q-138-01 A).
- R3: signers are trusted through the official C2PA list and the frozen interim list, shipped as a snapshot and refreshed by a scheduled command (Q-138-02 A).
- R4: the verdict is recorded and shown; an upload is never refused (Q-138-03 A).
- R5: every edition, v8 only (Q-138-04 C).
- R6: who sees the credentials is an instance setting with the levels guest, authenticated, owner, admin, default `owner` (Q-138-05 A).
- R7: the verdict is that of the upload; a file Lychee rewrites afterwards is flagged as modified by Lychee (Q-138-06 A).
- R8: a badge and a summary panel; the raw report is stored (Q-138-07 A).
- R9: photos already in the library are checked from the Maintenance page and an artisan command (Q-138-08 A).
- R10: once photos have versions (Feature 134), each version keeps the verdict of its own file (Q-138-09 B, 2026-12-23).

## Goals

- G1: every file uploaded while validation is on and `c2patool` is present gets a verdict, taken on the file as uploaded.
- G2: a viewer the setting allows learns whether a photo carries Content Credentials, whether they hold, who signed them and how the file was made.
- G3: validation costs an upload nothing but time: it never fails an import and never reaches the network because of what a file contains.
- G4: an administrator checks the photos imported before, and checks again after a trust list changed.

## Non-Goals

- N1: signing files or adding manifests (Q-138-06 C).
- N2: manifests on size variants; refusing uploads (Q-138-03 B, C).
- N3: remote manifests and soft bindings (watermark or fingerprint lookups): only a manifest embedded in the file is validated.
- N4: search tokens, album filters or a smart album by validation state; a badge on album tiles.
- N5: v7 UI, API v2 photo resources, MCP tools.
- N6: the ingredient tree and ingredient thumbnails (Q-138-07 C).
- N7: leaving signed originals untouched (Q-138-06 B): features 059 and 126 and Rotate behave as before.
- N8: showing the verdict of an older version: it is kept with its file (D16) but the versions drawer of Feature 134 shows none.
- N9: an edition gate or an SE preview.

## Spike results (2026-12-22, `c2patool` 0.27.23, Linux x86_64)

Measured on the released binary (SHA-256 `7b8a09f85eeb4c8fe96ce00ffb6985209ebbb05fc39d6c13224a8b33547ba2a4`):

- The binary is 29 MB and links only against glibc. A validation takes 17 to 26 ms for a JPEG.
- A file with a manifest: exit code 0, a JSON report on standard output with `validation_state` (`Invalid`, `Valid`, `Trusted`), `validation_results.activeManifest` (`success`, `informational`, `failure`, each a list of `{code, url, explanation}`), `active_manifest` and `manifests`. A manifest carries `claim_generator_info`, `signature_info` (`issuer`, `common_name`, `time`, `alg`), `assertions` and `ingredients`.
- A file whose signer is on no list: `Valid`, with `signingCredential.untrusted` among the failures.
- A file altered after signing: exit code 0, `Invalid`, `assertion.dataHash.mismatch`.
- A file without a manifest: exit code 1, `Error: No claim found` on standard error.
- A file the tool cannot parse: exit code 1, `Error: Unsupported file type`.
- A file whose manifest is remote only: with default settings the tool requests the URL written in the file (seen on a local listener); with `remote_manifest_fetch = false` it makes no request and exits 1 with `Error: must fetch remote manifests from url …`.
- Trust is given per run: `c2patool <file> trust --trust_anchors <pem> [--allowed_list <file>] [--trust_config <cfg>]`, each a local path. Without it nothing is trusted. `ocsp_fetch` is off by default.
- The tool loads trust files named `c2pa-trust-list*.pem` lying next to its settings file by itself; Lychee's files carry other names so only what it passes is used.
- The official trust list has 38 certificates, the time-stamp list 26, the frozen interim list 27 anchors plus 115 allowed end-entity hashes.
- The public C2PA test files are CC-BY-SA-4.0 and signed with a test certificate; they are not used as fixtures (FX-138-01).
- Built from the crate (`cargo install c2patool --version 0.27.23 --locked`, Rust 1.100.1): the build compiles OpenSSL and so needs `make` and `perl`; 94 seconds on a 20-thread machine; the stripped binary is 29 MB and links only against glibc, like the released one.

Not measured: a file signed by a certificate of the official or interim list (none at hand). The operator checks one by hand (plan, exit criteria).

## Design decisions (lightweight, noted here per AGENTS.md)

- D1: validation makes no network request. Lychee's settings file for the tool sets `remote_manifest_fetch = false` and `ocsp_fetch = false`; trust lists are local paths. A file whose manifest is remote only gets the state `remote`.
- D2: the file validated at import is the one the user uploaded, before Lychee converts or rewrites anything: the RAW file for a RAW upload that Lychee converts, else the source file. The backfill reads the RAW size variant when there is one, else the ORIGINAL (as FR-132-12).
- D3: every media type Lychee accepts is given to the validator, videos and PDFs included; what the tool cannot parse is recorded as the failure `unsupported`.
- D4: a photo that was checked has a row in `photo_c2pa`, also when its file has no manifest (`state = none`); "not checked yet" is the absence of a row. A file that could not be checked has a row with `failure` set and `state` `NULL`, and can be tried again.
- D5: the user-facing name is "Content Credentials"; code, settings and tables use `c2pa`.
- D6: the validator runs with a 60 second limit per run. Whatever goes wrong, the import completes.
- D7: the report is stored as the tool returns it, capped at 1 MiB (larger reports are not stored; the state is). The summary is built from it at read time (`C2paReport`), so a later version shows more without validating again.
- D8: the two trust tiers are told apart by running the tool twice: first with the official anchors (C2PA trust list plus time-stamp list in one file); only when that run answers `Valid` with `signingCredential.untrusted`, a second time with the interim anchors, allowed list and EKU configuration. `Trusted` on the first run is `trust_list = official`, on the second `legacy`.
- D9: `trust_revision` is the first 16 hexadecimal characters of the SHA-256 of the official anchors file in use. The re-check takes the rows whose revision differs.
- D10: "the validator is available" means `c2pa_enabled` is on and `c2patool` was found (`has_c2patool`, detected once like `has_exiftool`, or `c2patool_path`). While it is not, imports store nothing and the photos stay unchecked.
- D11: a duplicate upload stores nothing: its bytes are those of the photo already there.
- D12: the settings live in the category `Image Processing`, after the XMP settings.
- D13: the validator is called with `Process::run` and an array of arguments, as `Writer` and `TagCopier`. Standard error is logged at most 500 characters long and never shown to users: it can quote a URL written in the file.
- D14: the refreshed official anchors are written to `storage/app/c2pa/official-anchors.pem`; the shipped snapshot under `resources/c2pa/trust/` is used while that file does not exist. The interim list is frozen and never refreshed.
- D15: `c2pa_enabled` off stops validation, the right, the endpoint and the flag for everyone, admins included (as `lightroom_enabled`, D8 of Feature 132, but here storage stops too: without the validator there is nothing to store).
- D16: a verdict belongs to a file, not to a photo (Q-138-09 B): `photo_c2pa` is keyed by the size variant whose file was checked, as `photo_version_checksums` is (ADR-137-01). At import and for a new version that is the RAW for a RAW upload Lychee converts, else the ORIGINAL (D2); in the backfill the current RAW when there is one, else the current ORIGINAL. The row follows its variant through version switches (ADR-134-01): a restore shows the verdict of the restored file at once and validates nothing. It goes with its variant: deleting a version, discarding a pending set, purging the photo.
- D17: the verdict of a photo is the row of its current ORIGINAL, else of its current RAW. Both have one when an image was uploaded as a new version while the RAW of an earlier upload stayed current (ADR-134-01): the ORIGINAL is that image. Every photo-level reader goes through `C2paVerdictOfPhoto`: the read endpoint, the listing flag, the announcement of a backfilled verdict, Rotate.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-138-01 | `c2patool` ships in both Docker images. | `Dockerfile` and `Dockerfile-legacy` gain a `c2patool` stage at a pinned version: on amd64 the release archive, checked by SHA-256; on arm64 `cargo install c2patool --version <same> --locked` in a digest-pinned Rust image (`rust:1.100.1-slim-trixie`, with `make` and `perl`: the crate builds its own OpenSSL), the binary then stripped. BuildKit builds only the stage of the target architecture (`c2patool-${TARGETARCH}`). The binary is copied to `/usr/local/bin/c2patool` and `c2patool --version` runs at build time. | — | A checksum mismatch or a failed build fails the image build. | — | R2. |
| FR-138-02 | Lychee finds the validator. | `ConfigManager::hasC2patool()` mirrors `hasExiftool()`: `has_c2patool` (`0\|1\|2`, default `2` = not tested yet) is resolved once with `command -v c2patool`; `c2patool_path` (string, default empty = resolve through `PATH`) overrides the binary. | — | Not found: `has_c2patool = 0`, nothing is validated (D10). | Diagnostics, FR-138-17. | R2. |
| FR-138-03 | `C2paValidator::validate(path)` returns a verdict. | Runs the tool per D8 with `--settings resources/c2pa/settings.toml` (D1) and maps: report with `Trusted` → `trusted` + list; `Valid` → `valid`; `Invalid` → `invalid`; exit 1 with "No claim found" → `none`; exit 1 with "remote manifest" → `remote`. The verdict carries the state, the list, the report (D7), the tool version and the trust revision (D9). The revision is that of the list the run used: when a refresh puts another file in place during the run, even one of the same content, the run is made once more; replaced again, the revision is left `NULL` and a re-check takes the row. | Text matching is case-insensitive. | Exit 1 with "Unsupported file type" → failure `unsupported`; a run over 60 s → `timeout`; anything else (other exit code, output that is not JSON, unknown `validation_state`, a tool PHP cannot start because `proc_open` is disabled) → `unreadable`. A failure carries no state. | TE-138-01. | R2, R3; D1, D8. |
| FR-138-04 | Validation at import and at a new version. | While the validator is available (D10), `Standalone\ValidateC2pa` runs right before `Standalone\PlacePhoto` on the uploaded file (D2) and keeps the verdict on the DTO; `Standalone\StoreC2paVerdict` runs right after `Standalone\ReplaceOriginalWithBackup`, once the checked variant has its row (D16) and its final bytes, and upserts its verdict with `is_upload_check = true`. Both sit in the list every new photo goes through (`Create::importStandalone`, the still of a live photo included) and in the new-version pipeline of Feature 134 (`Create::createVersionUnderLock`), where the row belongs to the pending variant and becomes the photo's when the version is switched in. A new photo was announced by `Shared\SetParent` before its variants existed: when its verdict carries a manifest, `StoreC2paVerdict` announces it again (`PhotoSaved`, FR-138-12); a new version is announced after the switch (`Version\AnnounceVersion`). | Validator not available: both pipes do nothing. Duplicate path: untouched (D11). | Any exception in either pipe is caught and logged; the photo or the version is kept (NFR-138-01). A version that fails takes its pending rows, the verdict included. | TE-138-01. | R4, R10; Q-138-03 A; Q-138-09 B. |
| FR-138-05 | The row says when Lychee rewrote the checked file. | `is_file_modified` is set at import when the orientation fix re-encoded the original and `keep_original_untouched` is off (never for a RAW upload: the RAW file is kept as it is). Afterwards `MarkC2paFileModified` sets it on the row of the variant whose file was rewritten (D16): `EmbedMetadataJob` (the RAW and the ORIGINAL it writes into, before it refreshes their statistics) and `ResizeOriginal` (the ORIGINAL). `Rotate` re-creates every size variant, the RAW gone with them: the photo's verdict (D17), and that of each duplicate it rewrites, moves to the re-created ORIGINAL, flagged. The state and the time of the check are kept. | A variant without a row: nothing to mark. | A failed mark is logged; the rewrite is not undone. | — | R7; Q-138-06 A; Q-138-09 B. |
| FR-138-06 | Trust lists. | `resources/c2pa/trust/` ships `official-anchors.pem` (C2PA trust list followed by the time-stamp list), `legacy-anchors.pem`, `legacy-allowed.sha256.txt`, `legacy-store.cfg` and a `README.md` naming sources, snapshot date and licences. `TrustStore` gives the validator the refreshed official file when it exists (D14), else the shipped one, and the revision (D9). | — | A refreshed file that is missing or empty: the shipped snapshot is used. | — | R3; Q-138-02 A. |
| FR-138-07 | `php artisan lychee:c2pa_trust_refresh` refreshes the official lists. | Downloads the two PEM files from the URLs in `config/c2pa.php` (the `c2pa-org/conformance-public` repository; overridable by environment), checks each holds at least one certificate, that none is cut (no PEM marker outside the complete ones) and that every certificate parses (`openssl_x509_read`), and replaces `storage/app/c2pa/official-anchors.pem` atomically. Prints the certificate counts and the new revision. Scheduled weekly while `c2pa_enabled` and `c2pa_trust_refresh_enabled` are on. | A download above 2 MiB, an empty list, an incomplete or an unparsable certificate: nothing is replaced, exit code 1. | Network error or non-200 answer: nothing is replaced, exit code 1, the error is logged. | TE-138-02. | R3; Q-138-02 A. |
| FR-138-08 | Settings. | Every edition (level 0), category `Image Processing` (D12): `c2pa_enabled` (`0\|1`, default `1`); `c2pa_visibility` (`guest\|authenticated\|owner\|admin`, default `owner`); `c2pa_trust_refresh_enabled` (`0\|1`, default `1`); the last two carry `required_keys = c2pa_enabled`. `c2patool_path` and `has_c2patool` sit with `exiftool_path` and `has_exiftool`. `c2pa_visibility` is in `SettingsController::V8_CONFIGS` (the display is v8 only). Changing `c2pa_enabled` flushes the photo listing and search caches, as `lightroom_enabled` does. `c2pa_trust_refresh_enabled` off stops the downloads: the lists downloaded last stay in use (D14). | `type_range` validated by `Configs::sanity()`. | — | — | R5, R6; Q-138-04 C; Q-138-05 A. |
| FR-138-09 | Who may see the credentials in album X (`AlbumPolicy::CAN_SEE_C2PA`). | `c2pa_enabled` on, the user may access X (`CAN_ACCESS`; admins need no album), and the level of `c2pa_visibility` (enum `App\Enum\C2paAccess`) passes: `guest` anyone; `authenticated` logged-in users; `owner` the owner of X (in an album without an owner, the owner of the photo, as FR-132-07); `admin` admins. Admins pass every level while `c2pa_enabled` is on (D15). No edition is required. | An unknown stored value reads as `owner`. | — | — | R5, R6. |
| FR-138-10 | Album rights carry the ability. | `AlbumRightsResource` gains `can_see_c2pa`, for every album kind; v8's hand-built rights in `adaptAlbumChildTile.ts` and `adaptCategoryTile.ts` gain it as `false`. `InitConfig` gains `c2pa_visibility` so v8 applies the level per photo in albums without an owner (as Q-132-18 A). | — | — | — | R6. |
| FR-138-11 | `GET /api/v3/Albums/{album_id}/{photo_id}/c2pa` returns the credentials. | 200 `C2paResponse { verdict: C2paResource \| null }`, from the photo's verdict (D17); `null` when it has none or it is a failure. `C2paResource` (DO-138-04) is built from the row and its report (D7). | `album_id` per `AlbumIDRule`, `photo_id` per `RandomIDRule`; ids only, the album loaded lean. For admins it is not loaded: neither that it exists nor that it holds the photo is checked; for everyone else the photo must be in the listing of the album this user gets (`IsPhotoListed`: not one waiting for moderation, nor a reject hidden from them); v8 only (`features.v8`). | 401/403 when FR-138-09 fails; for everyone but admins also when the photo is not in the album, and 404 for an unknown album. | — | R8. |
| FR-138-12 | v8 knows which photos carry credentials. | `PhotoDetailResource` gains `has_c2pa` (`bool[]`, aligned with `ids`, always sent; all `false` while `c2pa_enabled` is off): true when the photo's verdict (D17) has the state `invalid`, `valid` or `trusted`, read in one query per page joining the rows of the current ORIGINAL and RAW variants (`CurrentVersionScope::only()`). `mergePhotoDetail()` copies it into `PhotoResource.has_c2pa` (PHP `PhotoResource` gains `bool $has_c2pa = false`, never computed by v2). Search details share it. A verdict stored after the photo was listed (backfill, re-check) dispatches `PhotoSaved` when the flag changes. | — | — | — | R8. |
| FR-138-13 | v8 badge. | In the photo view, a photo with `has_c2pa` and a viewer who may see it (FR-138-09, and the per-photo level in albums without an owner) gets a "CR" badge in the header; v8 fetches FR-138-11 for it (cached per photo) and colours the badge by state (UI-138-01). Clicking it opens a popover with the summary panel of FR-138-14, so the credentials can be read where the details drawer is turned off; a summary taller than the space left scrolls. Where no album is open (timeline, search) admins get the badge too. v8 asks through the photo's `album_id`: the open album, or in a search an album that holds the photo and the viewer may open. | No badge without the right or the flag. | A failed request: neutral badge, the panel shows the error line. | — | R8; Q-138-07 A. |
| FR-138-14 | v8 summary panel. | One panel (`C2paPanel.vue`), shown under the badge and as a "Content Credentials" section of the details drawer (`PhotoDetails.vue`, loaded when the drawer opens; both share one cached request), for such photos: the state with its sentence; signer and issuer; signing time; what produced the file; source type, with "Generated with AI" spelled out when `is_ai_generated`; the actions, named when Lychee knows them, else as their label; the number of ingredients; for invalid credentials the failure codes, those of the ingredients after those of the file itself; the time of the check; the notices of FR-138-15 (UI-138-02). | Fields the report lacks are left out. | Error line on a failed request (no toast). | — | R8; Q-138-07 A. |
| FR-138-15 | The panel is truthful about what was checked. | `is_file_modified` on a `valid` or `trusted` row: "Lychee has since modified the stored file: the download no longer carries verifiable credentials." A row with `is_upload_check = false`: "Checked on the stored file, after upload." `invalid` with `is_upload_check = false`: "Lychee cannot tell whether the file was changed before or after it was uploaded." | — | — | — | R7, R9. |
| FR-138-16 | Backfill. | `GET /api/v2/Maintenance::c2pa` returns `{ unchecked, failed, is_available }`: photos out of the trash whose current ORIGINAL and RAW have no row, counted by the one variant the job checks (the RAW when there is one, else the ORIGINAL, D16); rows with a failure on a current variant of a photo out of the trash; D10. `POST` dispatches `ValidateC2paJob` for up to `maintenance_processing_limit` unchecked variants, `POST /Maintenance::c2paRetry` for failed ones, least recently tried first. The job takes a size variant; one that is no longer current when it runs, or whose photo is in the trash, is skipped. It validates the stored file (a temporary local copy for non-local disks) and writes the row with `is_upload_check = false` and, for an ORIGINAL, `is_file_modified` when its two hashes differ (as stored, as received: Feature 136). It only fills: a row without failure written meanwhile is kept. A file Lychee rewrites while it is checked (`StoredFileState`: another path, or another inode, size or time) gets `is_file_modified`; a re-check then stores nothing. When the photo's flag (FR-138-12) changes, it dispatches `PhotoSaved`. While the validator is not available the two `POST` routes queue nothing. The v8 Maintenance page shows a card with both counts, "Check photos" and "Retry failed" (UI-138-03), hidden when both counts are 0 or the validator is not available. | Admin only (`MaintenanceRequest`). | A file that is gone → failure `missing_file`; one that cannot be read → `unreadable`; the job never throws. | TE-138-01. | R9; Q-138-08 A. |
| FR-138-17 | Diagnostics. | A warning when `c2pa_enabled` is on and `c2patool` is not found ("Content Credentials are not validated"); an info line with the tool's version when it is. Both ways out it names (install the tool, or set `c2patool_path`) end with setting `has_c2patool` back to 2. Nothing is said while the settings do not exist yet (pending migrations). The warning names the page the tool is downloaded from: `c2patool_releases_url` in `config/c2pa.php`, by default the c2pa-rs releases page, overridable by the environment variable `C2PATOOL_RELEASES_URL` (a mirror on a network that cannot reach GitHub). The address is only shown: Lychee requests nothing from it. Logged-in admins only, as `ExiftoolVersionCheck`. | — | The version cannot be read: warning. | — | R2. |
| FR-138-18 | `php artisan lychee:validate_c2pa {batches=1} {--retry} {--recheck}`. | As `lychee:extract_xmp_data` (FR-132-20): checks the unchecked photos, or with `--retry` the failed ones; with a `sync` queue it works itself in `batches` batches of `maintenance_processing_limit`, with any other driver it queues one job per candidate. `--recheck` takes instead the rows of current variants with state `valid` or `trusted`, `is_file_modified = false` and a `trust_revision` other than the current one, and validates them again, replacing state, list, report and revision. A re-check that fails keeps the row and its time; with a `sync` queue a batch in which no file could be checked again does not count, so such files never hold back the others. Ends with what it did and the counts left. | `batches` below 1, or `--retry` with `--recheck`: error, exit code 1. Validator not available: says so, exit code 1. | Never stops on a photo. | — | R9; Q-138-02 A; Q-138-08 A. |
| FR-138-19 | Deleting a photo deletes its rows. | The purge deletes the rows of every size variant of the photo, every version and sold variants included, before the variants (`PhotosToBeDeletedDTO::deleteRowsOfChunk()`). `photo_c2pa.size_variant_id` references `size_variants.id` with `ON DELETE CASCADE`, so deleting a version (FR-134-17) or a pending set deletes its rows too. The trash keeps them. | — | — | — | D16. |
| FR-138-20 | Stored data survives a change of setting. | Turning `c2pa_enabled` off keeps every row; the right is false, the endpoint answers 403 and the flag is false until it is back. | — | — | — | D15. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-138-01 | Validation never fails or blocks an import. | Upload reliability. | Tests: an import whose validator throws, times out, is missing or answers garbage completes, and the photo exists. | Pipes of FR-138-04. | R4; D6. |
| NFR-138-02 | No outbound request is made because of the content of an uploaded file. | Server-side request forgery. | The settings file disables remote manifest and OCSP fetching; a test asserts both keys and that every validation passes `--settings`; the spike measured it on a file pointing to a local listener. | `resources/c2pa/settings.toml`. | D1. |
| NFR-138-03 | Arguments reach the validator as an array, never through a shell; no value from a file reaches the command line. | Command injection (as NFR-059-01). | `Process::run([...])`; a test asserts the command is an array whose only variable parts are the file path and the trust paths. | — | D13. |
| NFR-138-04 | The validator is pinned: version and SHA-256 (amd64 archive), version and `--locked` in a digest-pinned Rust image (arm64). | Supply chain; AGENTS.md dependency rule. | Dockerfile review; hadolint passes. | FR-138-01. | R2. |
| NFR-138-05 | The listing cost is one indexed query per page, and none while `c2pa_enabled` is off. | Feature 103 album load. | `QueryPhotoDetails` test counts queries. | FR-138-12. | — |
| NFR-138-06 | New strings exist in every shipped locale and are translated in each of them. | `LangTest`. | `LangTest`, `ConfigTranslationKeysTest` green. | — | — |
| NFR-138-07 | Text taken from a manifest (signer, issuer, generator, actions) is shown as text, never as HTML or as a link, and cut at 255 characters. | A manifest is attacker-controlled input. | `C2paReport` test with markup and oversized values; Vue interpolation only. | FR-138-14. | — |

## UI / Interaction Mock-ups

```
UI-138-01  Photo view header (v8)             badge by state
+--------------------------------------+      [CR ✓]  green   trusted (official list)
|  ‹   IMG_2041             [CR ✓] ⋯   |      [CR ✓]  teal    trusted (legacy list)
+--------------------------------------+      [CR ~]  amber   valid, signer not recognised
   click → opens the summary (UI-138-02)      [CR ✗]  red     invalid
                                              (none)          no credentials, remote, unchecked

UI-138-02  Summary panel: under the badge, and as a section of the details drawer (v8)
+--------------------------------------------+
| Content Credentials                        |
|                                            |
|  ✓ Trusted                                 |
|    The credentials are intact and signed   |
|    by a signer on the C2PA trust list.     |
|                                            |
|    Signed by    Example Camera Co.         |
|    Issued by    Example CA                 |
|    Signed on    2026-11-03 14:12           |
|    Produced by  Example X1 2.0             |
|    Source       Camera capture             |
|    Actions      Created, Cropped           |
|    Ingredients  0                          |
|    Checked on   2026-12-22 10:00           |
|                                            |
|  ⚠ Lychee has since modified the stored    |
|    file: the download no longer carries    |
|    verifiable credentials.                 |
|  ⓘ Checked on the stored file, after       |
|    upload.                                 |
+--------------------------------------------+
   other state sentences:
   ~ Valid      "The credentials are intact, but the signer is on no trust list."
   ✗ Invalid    "The credentials do not match this file." + first failure codes
   error        "Content Credentials could not be loaded."

UI-138-03  Maintenance card (v8)
+--------------------------------------------+
| Content Credentials                        |
|  Photos not checked yet:      1 204        |
|  Photos that could not be read:   3        |
|  Validates the C2PA manifest of photos     |
|  imported before, in batches.              |
|  [ Check photos ]   [ Retry failed ]       |
+--------------------------------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-138-01 | Upload of a file without a manifest: row `none`, `has_c2pa` false, no badge. |
| S-138-02 | Upload of a file signed by a certificate on the official list: `trusted`, `official`. |
| S-138-03 | Upload of a file signed by a certificate on the interim list only: first run `Valid` untrusted, second run `Trusted`: `trusted`, `legacy`. |
| S-138-04 | Upload of a file with an intact manifest whose signer is on no list: `valid`, two runs. |
| S-138-05 | Upload of a file altered after signing: `invalid`, one run. |
| S-138-06 | Upload of a file whose manifest is remote only: `remote`, no request made. |
| S-138-07 | Validator missing, `c2pa_enabled` off: no row, the import completes. |
| S-138-08 | Validator throws, times out or answers garbage at import: the import completes; row with failure `timeout` or `unreadable`, or no row when the pipe itself failed. |
| S-138-09 | Unsupported file type: failure `unsupported`. |
| S-138-10 | Orientation fix with `keep_original_untouched` off: `is_file_modified` true at import; on: false. RAW upload: false. |
| S-138-11 | Metadata embedding and auto-resize on a checked photo: the row of the rewritten variant gets `is_file_modified` true, state kept; a photo whose verdict is on its RAW is marked by embedding into the RAW file only. Rotate: the photo's verdict, and a duplicate's, move to the re-created ORIGINAL, flagged, state kept. |
| S-138-12 | Read endpoint: levels guest, authenticated, owner, admin; album owner; photo owner in a smart album; admin without album; photo not in the album → 403; `c2pa_enabled` off → 403 for admins too; unknown album → 404; no row or failure row → `verdict: null`. |
| S-138-13 | Summary: signer, issuer, time, generator, source type, AI flag, actions, ingredient count, failure codes; markup and oversized values neutralised. |
| S-138-14 | Details tier: `has_c2pa` true for invalid, valid, trusted; false for none, remote, failure, no row; all false while off; one query per page. |
| S-138-15 | Backfill: counts, dispatch limit, retry order; the RAW checked when the photo has one; job on a signed, unsigned, missing and unreadable file; `is_file_modified` from the ORIGINAL's hashes; a row written meanwhile is kept; a variant no longer current is skipped; `PhotoSaved` when the flag changes. |
| S-138-16 | Command: unchecked, `--retry`, `--recheck` (only unmodified valid or trusted rows of another revision), invalid arguments, validator not available. |
| S-138-17 | Trust refresh: success replaces the file and changes the revision; HTTP error, empty list, unparsable certificate and oversized body leave it untouched and exit 1. |
| S-138-18 | Purge deletes the rows of every version; trash and restore keep them. |
| S-138-19 | Rights resource and `InitConfig` carry the ability and the level; non-admins without the level get `can_see_c2pa = false`. |
| S-138-20 | v8: badge states, hidden without right or flag, drawer section fields and notices, error line, maintenance card visibility and buttons. |
| S-138-21 | Diagnostics: warning when on and missing, naming the configured releases page; info with version when present; nothing when off. |
| S-138-22 | New version of a signed file: its row is on the new ORIGINAL (the RAW for a RAW upload) and the photo's after the switch, `has_c2pa` true; the previous version keeps its row. Unsigned version: `none`, `has_c2pa` false. A validator that throws: the version is created without a row. |
| S-138-23 | Restore of an older version: its verdict is the photo's at once and the tool does not run; the newer version, current again, shows its own. |
| S-138-24 | A version upload that fails leaves no row; deleting an older version deletes its row and keeps the current one. |
| S-138-25 | An image uploaded as a new version while the RAW stays current: the photo shows the image's verdict (D17), and the backfill counts the photo as checked. |

## Test Strategy

- **Unit (`tests/Unit`):** `C2paReport` (S-138-13) from recorded reports; `C2paAccess::allows()`.
- **Validator (`tests/ImageProcessing` or `tests/Unit` with `Process::fake`):** `C2paValidator` for S-138-01 … 09 from recorded outputs of the spike, asserting the commands (NFR-138-02, NFR-138-03); `TrustStore`.
- **Real binary:** two test classes run the real `c2patool` and are skipped where the binary is absent, as the ExifTool tests are: `C2patoolRealBinaryTest` on FX-138-01 … 04, and `ImportC2paRealBinaryTest`, which uploads the signed fixture through the whole pipeline and checks the stored file again. The CI test workflow installs the pinned binary on the ImageProcessing jobs, where those classes live, so they run there (`.github/actions/install-c2patool`).
- **Import (`tests/ImageProcessing`):** uploads through the pipeline with a faked process (S-138-01, 05, 07, 08, 10).
- **Versions (`tests/ImageProcessing`):** `C2paVersionsTest`, new versions, restore and delete through the v2 routes of Feature 134 with a faked process (S-138-22 … 25).
- **REST API v3 (`tests/Feature_v3/C2pa`):** read endpoint (S-138-12), details flag (S-138-14).
- **REST API v2 (`tests/Feature_v2`):** rights (S-138-19), maintenance (S-138-15), modification marks (S-138-11), purge (S-138-18), Diagnostics (S-138-21).
- **Artisan commands:** `lychee:validate_c2pa` (S-138-16), `lychee:c2pa_trust_refresh` with `Http::fake` (S-138-17).
- **Frontend (v8, Vitest):** badge, drawer section, maintenance card, `c2paLevelAllows` (S-138-20).
- **Docs/Contracts:** `php artisan typescript:transform` output applied by hand to `lychee.d.ts` (as NFR-101-02).
- No test for the migration (owner rule): it is run up and down on the SQLite test database.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-138-01 | Table `photo_c2pa`, one row per checked file (D16): `size_variant_id` unsigned big integer PK, FK `size_variants.id` cascade; `state` varchar(10) NULL (`none`, `remote`, `invalid`, `valid`, `trusted`), indexed; `trust_list` varchar(10) NULL (`official`, `legacy`); `is_upload_check` bool; `is_file_modified` bool default false; `report` JSON NULL; `failure` varchar(20) NULL (`missing_file`, `unreadable`, `unsupported`, `timeout`); `validator_version` varchar(20) NULL; `trust_revision` char(16) NULL; `created_at`, `updated_at`. Model `App\Models\PhotoC2pa` (`size_variant()`); `SizeVariant::c2pa()`. | migration, models |
| DO-138-02 | Enums `App\Enum\C2paState`, `C2paTrustList`, `C2paFailure`, `C2paAccess` (`allows(is_logged_in, is_owner, is_admin)`), `C2paCheckMode` (`unchecked`, `failed`, `recheck`: what a check of stored photos takes). | enum |
| DO-138-03 | `App\Metadata\C2pa\C2paVerdict` (state, trust list, report, failure, validator version, trust revision); `C2paValidator`; `C2patool` (process runner) and `C2patoolRun`; `TrustStore`; `TrustListRefresher`; `C2paReport` (summary from a report). Actions `SaveC2paVerdict`, `MarkC2paFileModified`, `C2paBackfillCandidates`, `C2paVerdictOfPhoto` (D17); job `ValidateC2paJob` (a size variant and a `C2paCheckMode`). | metadata, actions, jobs |
| DO-138-04 | `C2paResource`: `state`, `trust_list`, `is_upload_check`, `is_file_modified`, `checked_at`, `signer`, `issuer`, `signed_at`, `generator`, `source_type`, `is_ai_generated`, `actions` (string[]), `ingredients_count`, `failure_codes` (string[]). `C2paResponse { verdict }`. `C2paMaintenanceResource { unchecked, failed, is_available }`. | resources, TS types |
| DO-138-05 | Settings `c2pa_enabled`, `c2pa_visibility`, `c2pa_trust_refresh_enabled`, `c2patool_path`, `has_c2patool`; `config/c2pa.php` (list URLs, releases page of the tool, timeouts), each address overridable by environment. | configs |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-138-01 | REST GET /api/v3/Albums/{album_id}/{photo_id}/c2pa | Credentials of a photo of the album. | `GetC2paRequest`, `C2paController::show`, `C2paResponse` |
| API-138-02 | REST GET /api/v2/Maintenance::c2pa | Counts for the backfill card. | `MaintenanceRequest`, `C2paMaintenanceResource` |
| API-138-03 | REST POST /api/v2/Maintenance::c2pa | Queues a batch of unchecked photos. | 204 |
| API-138-04 | REST POST /api/v2/Maintenance::c2paRetry | Queues a batch of failed photos. | 204 |
| API-138-05 | v3 details tier | `has_c2pa` on `PhotoDetailResource`. | FR-138-12 |

### CLI Commands / Flags
| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-138-01 | `php artisan lychee:validate_c2pa {batches=1} {--retry} {--recheck}` | FR-138-18. |
| CLI-138-02 | `php artisan lychee:c2pa_trust_refresh` | FR-138-07; scheduled weekly. |

### Telemetry Events
| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-138-01 | Log warning "Content Credentials could not be validated" (not for `unsupported`, which is expected for media the tool does not know) | `photo_id` (when known), `step` (`validate`, `store`, `read`, `mark_modified`), `failure`, `exit_code`, `stderr` cut at 500 characters, `exception` class and message. No file path of the upload, no report content. |
| TE-138-02 | Log warning "C2PA trust lists could not be refreshed" | `url`, `reason`. |

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-138-01 | `tests/Samples/c2pa/signed.jpg` | `tests/Samples/mongolia.jpeg` signed with the development certificate built into `c2patool` (no time-stamp authority, so no network when it is made): valid, signer on no list. |
| FX-138-02 | `tests/Samples/c2pa/tampered.jpg` | FX-138-01 with one byte of image data changed: invalid. |
| FX-138-03 | `tests/Samples/c2pa/remote.jpg` | The same photo with a remote-only manifest reference to `http://127.0.0.1:9/`: remote. |
| FX-138-04 | `tests/Samples/c2pa/test-anchors.pem` | The root of the development certificate chain, used as trust anchors by the real-binary test: trusted. |
| FX-138-05 | `tests/Samples/c2pa/reports/*.json`, `*.txt` | Outputs recorded in the spike (trusted, valid, invalid, AI-generated, oversized and markup values; the three error texts), fed to `Process::fake`. |
| FX-138-06 | `tests/Samples/c2pa/README.md` | How the fixtures were made, with the commands. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-138-01 | Badge | `has_c2pa`, right held → badge coloured by the fetched state; click opens a popover with the summary panel. |
| UI-138-02 | Summary panel | Same condition → under the badge and in the details drawer: state sentence, fields and notices; error line on a failed request. |
| UI-138-03 | Maintenance card | Admin, validator available, a count above 0 → card with both counts and buttons. |

## Telemetry & Observability

TE-138-01 and TE-138-02 only; no metrics. Diagnostics (FR-138-17) tells an administrator why nothing is validated.

## Documentation Deliverables

Roadmap row; knowledge map entry (validation service, pipes, read path, backfill, trust refresh); ADR-138-01 and its index line; `resources/c2pa/trust/README.md`; `tests/Samples/c2pa/README.md`; a note in the installation documentation of the repository naming `c2patool` as optional for installations outside Docker.

## Fixtures & Sample Data

See FX-138-01 … 06.

## Spec DSL

```
domain_objects:
  - id: DO-138-01
    name: photo_c2pa
    fields:
      - {name: size_variant_id, type: "unsigned bigint", constraints: "PK, FK size_variants.id cascade"}
      - {name: state, type: varchar(10), constraints: "none|remote|invalid|valid|trusted, nullable, indexed"}
      - {name: trust_list, type: varchar(10), constraints: "official|legacy, nullable"}
      - {name: is_upload_check, type: boolean}
      - {name: is_file_modified, type: boolean, constraints: "default false"}
      - {name: report, type: json, constraints: "nullable, <= 1 MiB"}
      - {name: failure, type: varchar(20), constraints: "missing_file|unreadable|unsupported|timeout, nullable"}
      - {name: validator_version, type: varchar(20), constraints: nullable}
      - {name: trust_revision, type: char(16), constraints: nullable}
  - id: DO-138-05
    name: settings
    fields:
      - {name: c2pa_enabled, type: bool, constraints: "default 1"}
      - {name: c2pa_visibility, type: enum, constraints: "guest|authenticated|owner|admin, default owner"}
      - {name: c2pa_trust_refresh_enabled, type: bool, constraints: "default 1"}
      - {name: c2patool_path, type: string, constraints: "default empty"}
      - {name: has_c2patool, type: ternary, constraints: "0|1|2, default 2"}
routes:
  - {id: API-138-01, method: GET, path: "/api/v3/Albums/{album_id}/{photo_id}/c2pa"}
  - {id: API-138-02, method: GET, path: "/api/v2/Maintenance::c2pa"}
  - {id: API-138-03, method: POST, path: "/api/v2/Maintenance::c2pa"}
  - {id: API-138-04, method: POST, path: "/api/v2/Maintenance::c2paRetry"}
cli_commands:
  - {id: CLI-138-01, command: "php artisan lychee:validate_c2pa {batches=1} {--retry} {--recheck}"}
  - {id: CLI-138-02, command: "php artisan lychee:c2pa_trust_refresh"}
telemetry_events:
  - {id: TE-138-01, event: "log: Content Credentials could not be validated"}
  - {id: TE-138-02, event: "log: C2PA trust lists could not be refreshed"}
fixtures:
  - {id: FX-138-01, path: tests/Samples/c2pa/signed.jpg}
  - {id: FX-138-02, path: tests/Samples/c2pa/tampered.jpg}
  - {id: FX-138-03, path: tests/Samples/c2pa/remote.jpg}
  - {id: FX-138-04, path: tests/Samples/c2pa/test-anchors.pem}
  - {id: FX-138-05, path: tests/Samples/c2pa/reports/}
ui_states:
  - {id: UI-138-01, description: "Content Credentials badge in the photo header"}
  - {id: UI-138-02, description: "Content Credentials section of the details drawer"}
  - {id: UI-138-03, description: "Maintenance card for the backfill"}
```

## Appendix

### Validator candidates compared (2026-12-22)

| Candidate | Kind | Licence | Verifies signature and hash | Formats | Notes |
|-----------|------|---------|-----------------------------|---------|-------|
| `c2patool` (contentauth/c2pa-rs) | Command-line binary | MIT / Apache-2.0 | Yes, reference implementation | JPEG, PNG, WebP, AVIF, HEIC/HEIF, TIFF, DNG, JXL, GIF, MP4/MOV, PDF, ARW and NEF (read) | Chosen (Q-138-01 A). Linux release binary for x86_64 only. |
| `provemark/c2pa-verifier` | Composer library, pure PHP | MIT | Yes, by its own account | JPEG, PNG, WebP, ISO BMFF | 1 GitHub star, about 7,300 installs; describes itself as "thoroughly tested and has never been used". |
| `ericmann/ext-c2pa` | PHP extension (Rust) | GPL-2.0-or-later | Yes | As c2pa-rs | About 400 installs; GPL, where Lychee is MIT. |
| `@contentauth/c2pa-web` | Browser SDK (WebAssembly) | MIT / Apache-2.0 | Yes | As c2pa-rs | Needs the bytes of the original in the browser. |
| ExifTool | Already shipped | — | No, reads only | Most | Cannot tell a forged manifest from a genuine one. |

### Trust list sources

| File | Source | Licence |
|------|--------|---------|
| `official-anchors.pem` | `C2PA-TRUST-LIST.pem` then `C2PA-TSA-TRUST-LIST.pem`, `c2pa-org/conformance-public`, `trust-list/` | CC-BY-4.0 |
| `legacy-anchors.pem`, `legacy-allowed.sha256.txt`, `legacy-store.cfg` | the interim list as `c2patool init trust --legacy` fetches it from `contentcredentials.org/trust/` (also in `contentauth/verify-site`, `static/trust/`), frozen 2026-01-01 | Apache-2.0 (verify-site) |

### Digital source types read as AI

`is_ai_generated` is true when the `c2pa.created` action (or, failing that, any action) carries a `digitalSourceType` ending in `trainedAlgorithmicMedia` or `compositeWithTrainedAlgorithmicMedia`. Not `algorithmicMedia`: [IPTC](https://cv.iptc.org/newscodes/digitalsourcetype/algorithmicMedia) defines it as made by an algorithm without sampled training data. `source_type` is the last path segment of that value.
