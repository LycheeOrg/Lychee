# C2PA trust lists

Snapshot taken on 2026-12-22. Lychee passes these files to `c2patool` when it validates Content Credentials (Feature 138, FR-138-06).

| File | Content | Source | Licence |
|------|---------|--------|---------|
| `official-anchors.pem` | The C2PA trust list (38 certificates) followed by the C2PA time-stamp authority trust list (26 certificates). | `trust-list/C2PA-TRUST-LIST.pem` and `trust-list/C2PA-TSA-TRUST-LIST.pem` of <https://github.com/c2pa-org/conformance-public> | CC-BY-4.0, C2PA |
| `legacy-anchors.pem` | Anchors of the interim trust list (27 certificates). | <https://contentcredentials.org/trust/anchors.pem>, as `c2patool init trust --legacy` fetches it | Apache-2.0, as published in <https://github.com/contentauth/verify-site> (`static/trust/`) |
| `legacy-allowed.sha256.txt` | SHA-256 hashes of the end-entity certificates the interim list allows (115). | <https://contentcredentials.org/trust/allowed.sha256.txt> | as above |
| `legacy-store.cfg` | Extended key usages the interim list accepts. | <https://contentcredentials.org/trust/store.cfg> | as above |

The interim list was frozen on 2026-01-01 and is never refreshed. The official lists are refreshed by `php artisan lychee:c2pa_trust_refresh`, which writes `storage/app/c2pa/official-anchors.pem`; this snapshot is used while that file does not exist.

To renew the snapshot: download the two official files, concatenate them in the order above (an empty line between them), and update the date and the counts here.
