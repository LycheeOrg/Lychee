# ADR-138-01: C2PA validation with c2patool, verdict of the upload

- **Status:** Accepted
- **Date:** 2026-12-22
- **Related features/specs:** Feature 138 (docs/specs/4-architecture/features/138-c2pa-validation/spec.md)
- **Related open questions:** Q-138-01, Q-138-02, Q-138-06, Q-138-09

## Context

Files can carry a C2PA manifest ("Content Credentials"): a signed record of their origin and edits, bound to the bytes of the file. Validating one means parsing JUMBF and CBOR, verifying a COSE signature and a certificate chain, checking the hash binding, and comparing the signer with a trust list. Lychee had none of this. Three constraints shape the decision:

- A verdict is a security statement: it must come from an implementation others rely on.
- The file is an upload, and a manifest can point to a URL (remote manifest, OCSP responder).
- Lychee itself rewrites originals (orientation fix, metadata embedding of Feature 059, auto-resize of Feature 126, Rotate), which breaks the binding, and it never serves the original to viewers without full-photo access (Feature 121).

## Decision

1. **Validator.** Lychee runs `c2patool` (contentauth/c2pa-rs, MIT / Apache-2.0), the reference command-line validator, once per file through `Process::run` with an array of arguments. Both Docker images ship it at a pinned version: the release archive checked by SHA-256 on amd64, a `--locked` source build on arm64, for which no binary is released. Installations without the binary validate nothing; Diagnostics says so.
2. **No network at validation.** A settings file shipped with Lychee turns off remote manifest and OCSP fetching, and trust lists are given as local paths. A manifest that is remote only is recorded as `remote`, not fetched.
3. **Trust lists.** Lychee ships the official C2PA trust list with its time-stamp list, and the interim list frozen on 2026-01-01. A weekly command refreshes the official lists from GitHub into `storage/app/c2pa/`, after checking that every certificate parses; a setting turns it off. The two tiers are told apart by a second run of the tool against the interim list, made only when the first run finds an intact manifest with an unrecognised signer.
4. **Storage.** One table, `photo_c2pa`, keyed by the size variant whose file was checked (amended 2026-12-23, Q-138-09 B: with Feature 134 a photo has several files over time, and each version keeps the verdict of its own; the photo shows the verdict of its current ORIGINAL, else of its current RAW): the state (`none`, `remote`, `invalid`, `valid`, `trusted`), the list that matched, the tool's JSON report (capped at 1 MiB), the tool version and the revision of the trust list used. A checked file always has a row; a file that could not be checked has a row with a failure. The row goes with its size variant. The summary shown to users is built from the report at read time.
5. **Verdict of the upload.** At import the file is validated as uploaded, before Lychee changes anything. The row records whether the check was made on the upload (`is_upload_check`) and whether Lychee has rewritten the checked file since (`is_file_modified`, set by the import's orientation fix and by the three rewriting paths). The state is never recomputed from a file Lychee rewrote.
6. **Never a gate.** Validation informs. It never refuses an upload, and any failure in it leaves the import untouched.

## Consequences

### Positive
- The verdict comes from the reference implementation and follows the specification as that implementation does.
- Every format Lychee accepts is covered, videos and PDFs included.
- The verdict lives on the server: viewers without access to the original, the listing flag and the backfill all use it.
- Nothing an uploaded file contains can make the server open a connection.
- A newer trust list applies to stored photos through a re-check, without touching files.

### Negative
- A 29 MB binary in each image, and a Rust build in the arm64 image build.
- Installations outside Docker must install the tool to get the feature.
- A second process per file for manifests whose signer is not on the official list.
- The outcome of a run is read partly from the tool's error text ("No claim found"); a release that rewords it turns those files into `unreadable` failures until Lychee follows.
- After Lychee rewrote a file, the downloaded original no longer verifies elsewhere; the claim "valid at upload" rests on Lychee's record.

## Alternatives Considered

- **Pure-PHP library `provemark/c2pa-verifier`:** works on every installation, but barely used ("thoroughly tested and has never been used"), fewer formats, and a security verdict on an unproven implementation.
- **Browser validation with `@contentauth/c2pa-web`:** official code, but it needs the bytes of the original, which most viewers never receive, and stores nothing.
- **ExifTool only:** no dependency, but it verifies nothing.
- **Official trust list only:** stricter, but content signed with interim-list certificates would read as unrecognised.
- **Leaving signed originals untouched, or signing what Lychee changes:** the first changes three shipped features, the second needs key and certificate management; both are left for later features.
- **Refusing invalid uploads:** manifests break for innocent reasons; rejected (Q-138-03 A).

## Security / Privacy Impact

- A native tool parses untrusted uploads. It is written in Rust, pinned, runs with a time limit and without network, and receives no value taken from a file on its command line.
- The tool's error text can quote a URL written in the file: it is logged cut at 500 characters and never shown to users.
- Text taken from a manifest (signer, issuer, generator) is attacker-controlled: it is shown as text, cut at 255 characters, never as a link or HTML.
- A manifest can name a person or a device. Who sees it is an instance setting whose default is the album owner.
- The listing flag `has_c2pa` tells every viewer of a photo that it carries credentials, whatever the level (as `has_lightroom_edits` of Feature 132); the content needs the right.
- The trust refresh makes one outbound request per list and per week to GitHub; a compromised list could make forged content read as trusted, which is why the lists come from the C2PA organisation's repository over HTTPS and why the refresh can be turned off.

## Operational Impact

- Each upload costs one run of the tool (17 to 26 ms measured on a JPEG), two for intact manifests with an unrecognised signer.
- Diagnostics warns when validation is on and the tool is missing.
- `lychee:validate_c2pa` checks older photos and re-checks after a trust list change; `lychee:c2pa_trust_refresh` is scheduled weekly.
- Bumping the tool means a new version and checksum in both Dockerfiles and a run of the real-binary tests.

## Links

- Related spec sections: `docs/specs/4-architecture/features/138-c2pa-validation/spec.md` (FR-138-01 … 07, FR-138-15, D1, D7 … D9, D14)
- Related ADRs: ADR-121-01 (originals not exposed), ADR-126-01 (post-upload resize), ADR-132-01 (precedent for data read from files at import), ADR-134-01 (versions of a photo's files), ADR-137-01 (file facts keyed by size variant)
- Related issues / PRs: —
