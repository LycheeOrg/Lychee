# Open Questions – Feature 136

Open questions for [Feature 136](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-136-01~~ | 136 | High | What "attached to the original/raw size variant" gives a photo that has a RAW variant: one row under the `ORIGINAL`, none under the RAW, hashes meaning what they mean today (A); the same plus a row under the RAW with the RAW file's own hash, read by duplicate detection (B); the pair under the RAW when there is one, under the `ORIGINAL` otherwise (C) | Resolved (B; owner 2026-12-21, spec FR-136-01, FR-136-03, FR-136-06, N4) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-02~~ | 136 | Medium | What the API returns for a photo whose current original has no row (no original at all, broken data): `null`, the fields becoming nullable (A); an empty string, types unchanged (B) | Resolved (B; owner 2026-12-21, spec FR-136-08) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-03~~ | 136 | Medium | When a RAW upload is compared by its own hash: after its conversion, as the draft does (A: conversion still paid for a duplicate); before it, the conversion skipped on a match (B) | Resolved (B; owner 2026-12-21, spec FR-136-06, S-136-12) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-04~~ | 136 | Medium | Hashes on the two map endpoints, which load only the small variants so the photo cannot read its original's row: `''` there, documented (A); one batched query for the hashes, independent of the loaded variants (B); the original loaded too (C); no hash in the photo responses at all, nothing in the frontend reads them (D) | Resolved (D; owner 2026-12-23, spec FR-136-08, ADR-137-01 decision 6) | 2026-12-21 | 2026-12-23 |

## Question Details

### ~~Q-136-01~~ — What a RAW variant gets

**Context.** The owner asked for the checksums "attached to the original/raw size variant". For a convertible RAW upload (`DSC1.NEF`), `DetectAndStoreRaw` converts it to a JPEG before anything is hashed: the JPEG becomes the `ORIGINAL`, the NEF the `RAW` variant. `original_checksum` is therefore the hash of the converted JPEG, `checksum` that of the stored JPEG, and the NEF's own hash is stored nowhere: the same NEF uploaded again is a duplicate only if the conversion gives the same bytes. A RAW at version `0` can also serve several versions (Feature 134, Q-134-01).

**Option A (recommended): one row per `ORIGINAL`, nothing under the RAW.**
- Idea: the table's key stays the version's original, as today; the hashes keep their meaning.
- Spec impact: FR-136-01 as drafted.
- Pros: a pure move, behaviour unchanged; one row per version; the RAW shared by several versions raises no question.
- Cons: a RAW file is still not recognised by its own hash.

**Option B: A, plus a row under the RAW variant with the RAW file's hash.**
- Idea: the RAW row holds the hash of the file as uploaded (both columns equal). `FindDuplicate` hashes the upload before conversion too.
- Spec impact: FR-136-01, 03, 04, 06; a new requirement on the order of the init pipes (conversion happens before duplicate detection today); no backfill for existing RAW variants unless their files are hashed by a command.
- Pros: the same RAW uploaded again is a duplicate whatever the converter does, and before the conversion is paid.
- Cons: new behaviour, not a move; existing RAW variants have no row until hashed; one or two more increments.

**Option C: the pair under the RAW when the photo has one, under the `ORIGINAL` otherwise.**
- Idea: the row follows "the file the user sent".
- Spec impact: FR-136-01 … 06 rewritten around "RAW else original".
- Pros: none over A that B does not give.
- Cons: `checksum` describes the stored JPEG, not the RAW; a RAW kept at version `0` across versions would carry the hashes of several JPEGs; every reader needs the "RAW else original" rule.

Owner selected B on 2026-12-21. Normative outcome: spec FR-136-01 (a row under the RAW variant, both columns the RAW file's hash), FR-136-03, FR-136-06 (duplicate detection reads it), N4 (existing RAW variants are not hashed). The agent then wrote N5 (the RAW's hash compared after the conversion) into the spec as if it followed from this answer. It does not: option B above lists "before the conversion is paid" as a pro. Reopened as Q-136-03.

### ~~Q-136-02~~ — A photo whose current original has no row

**Context.** `photos.checksum` and `original_checksum` are `NOT NULL` today, and the API types are `string`. After the move the value comes from the row of the current original. At rest every photo has one: the upload pipeline creates the `ORIGINAL` row with the photo, a failed upload deletes the photo, and `PhotoFactory` gives every photo its seven variants unless a test asks for none (`without_size_variants()`). The row is missing only for a moment: during an upload, between saving the photo and creating its original, and inside `Rotate`, between deleting the variants and recreating them (not one transaction). A listing read in that moment must return something. (The first version of this context, 2026-12-21, wrongly said most factory photos have no original; the owner asked why a photo would have none.)

**Option A: `null`.**
- Idea: `PhotoResource::$checksum`, `$original_checksum` and the V3 `checksums`, `original_checksums` become nullable; `lychee.d.ts` regenerated; `adaptPhotoTile.ts` defaults to `null`.
- Pros: says what is true; no invented value.
- Cons: a type change in the API contract and the generated types.

**Option B (recommended, since the case is only transient): empty string.**
- Idea: types unchanged, `''` when the row is missing.
- Pros: no contract change for a case no client should ever see.
- Cons: a value that is not a hash where a hash is expected, for the length of that moment.

Owner selected B on 2026-12-21, on the corrected context. Normative outcome: spec FR-136-08 (the fields keep their `string` type and read `''` only while an upload or a rotation is writing the original). The draft code already does this.

### ~~Q-136-03~~ — When a RAW upload is compared by its own hash

**Context.** Option B of Q-136-01 promised that the same RAW uploaded again is a duplicate "before the conversion is paid". The init pipes run in this order: `DetectAndStoreRaw` (converts the RAW to a JPEG with ImageMagick and swaps the source file), `AssertSupportedMedia`, `FetchLastModifiedTime`, `MayLoadFileMetadata`, `FindDuplicate`. The draft code left the order alone and made `FindDuplicate` compare both hashes, so the conversion (seconds per file, the dominant cost of a RAW upload) still runs for a duplicate. The agent wrote this into the spec as N5 without asking (owner 2026-12-21: "??").

**Option A: after the conversion (the draft).**
- Idea: no change of order; `FindDuplicate` compares the converted file's hash and the RAW's.
- Pros: nothing else moves; the duplicate path sees the same files as today (the JPEG as source, its metadata for `--resync_metadata`).
- Cons: re-importing a folder of RAW files converts every one of them only to skip it; half of what option B was chosen for.

**Option B (recommended): before the conversion.**
- Idea: `DetectAndStoreRaw` hashes the RAW first and looks it up; on a match it sets the duplicate and does not convert; `FindDuplicate` does nothing when a duplicate is already set. When the RAW's hash matches nothing, everything is as in A (the conversion's hash is still compared).
- Spec impact: N5 removed; FR-136-06 gains the order; one scenario (a duplicate RAW is not converted). To settle in the plan: on a match the source file is still the RAW, so `AssertSupportedMedia` must not reject it, and an import with `--resync_metadata` reads the metadata from the RAW file instead of its conversion (or converts in that one case).
- Pros: what option B of Q-136-01 said; re-imports of RAW folders become cheap.
- Cons: the duplicate path meets a RAW source file, which it never did: two small cases to handle and test.

Owner selected B on 2026-12-21. Normative outcome: spec FR-136-06 (order), S-136-12; N5 removed. Settled in the spec without a further question: an import with `--resync_metadata` converts first as before; the supported-media check on a RAW already found as a duplicate is covered by T-136-13.

### ~~Q-136-04~~ — Hashes on the map endpoints

**Context.** `Photo::$checksum` and `$original_checksum` read the row of the current original through the loaded `size_variants`. `App\Actions\Album\PositionData` and `App\Actions\Albums\PositionData` (the map of an album, the map of the gallery) load only the variants from `SMALL2X` to `THUMB`, to stay light with thousands of photos. Their `PhotoResource` therefore returns `checksum: ''` and `original_checksum: ''` for photos that do have hashes; before Feature 136 the two fields came from the `photos` row. No frontend reads the hashes on the map. They are the only two places that build a `PhotoResource` from partly loaded variants. FR-136-08 says `''` happens only during an upload or a rotation, which is not true there. Raised by the PR #5163 review.

**Option D (recommended since 2026-12-23; the owner's suggestion, added on the review of PR #5145, which raised the map again): no hash in the photo responses.**
- Idea: `PhotoResource` loses `checksum` and `original_checksum`, the V3 details (`PhotoDetailResource`) lose `checksums` and `original_checksums`. The duplicates `checksum` stays: the duplicate finder shows it. `Photo::$checksum` and `$original_checksum` stay on the model, for the server (duplicate detection, the duplicate finder, rotation, resize).
- Pros: nothing in v7 or v8 reads the four fields (v8 only copies the V3 arrays into the photo object it builds, `adaptPhotoTile.ts`), and the MCP server does not send them; an endpoint cannot be wrong about a field it does not send, so the map needs no exception; the question of `''` (Q-136-02) is left to the duplicates. It also opens a later step, not part of this option: the hash rows are loaded with every load of `size_variants` (`HasManySizeVariants::withChecksums()`, NFR-136-01) so that a photo can report them; with no response reading them, only the server's own readers need them.
- Cons: a change of the API: a client outside this repository that reads a photo's hash gets none; FR-136-08 is rewritten; the tests of the V3 details (`PhotoDetailsV3Test`, `SearchV3ParityTest`, `QuerySearchPhotoDetailsTest`) and of `adaptPhotoTile` change, and the TypeScript types are generated again.

**Option A (recommended until 2026-12-23): `''` on the map, written down.**
- Idea: FR-136-08 gains the exception: the map responses carry no hashes.
- Pros: nothing to build; the map stays as light as it is; nothing reads the value.
- Cons: two fields that are empty on one pair of endpoints and filled everywhere else; an API client reading hashes from the map gets none.

**Option B: one batched query.**
- Idea: a relation from the photo to its current original's row (has-one-through), eager-loaded by the two map loaders; the photo reads it when its original is not loaded.
- Pros: the fields are right everywhere; one query per map request, no variant hydrated.
- Cons: a second way to reach the same row; one more query on the heaviest listing for a value nobody shows.

**Option C: load the original too.**
- Idea: the two loaders add `ORIGINAL` to the variants they load.
- Pros: no new code path.
- Cons: the map payload gains an `original` entry per photo (a URL for full-photo viewers) and one more model per photo, against the comment in those loaders; the largest change in behaviour of the three.

Owner asked on 2026-12-23 whether the hashes need to reach the frontend at all ("can't we skip those ?"), then selected D ("go for it yes"). Normative outcome: spec FR-136-08 (no hash in `PhotoResource` or in the V3 details; the duplicates `checksum` stays), NFR-136-01 and S-136-04, S-136-10 reworded; ADR-137-01 decision 6 amended. Not part of D: the rows are still loaded with every load of `size_variants` (plan, Follow-ups).
