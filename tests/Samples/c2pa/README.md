# C2PA fixtures

Made on 2026-12-22 with `c2patool` 0.27.23 for Feature 138. No network is needed: the manifest names no time-stamp authority and the settings turn remote fetching off.

| File | What it is | Expected |
|------|------------|----------|
| `signed.jpg` | `../xmp-rejected.jpg` signed with the development certificate built into `c2patool`, manifest `manifest.json`, no thumbnail. | `Valid`, `signingCredential.untrusted`; `Trusted` with `test-anchors.pem` |
| `tampered.jpg` | `signed.jpg` with one byte of image data flipped (500 bytes before the end). | `Invalid`, `assertion.dataHash.mismatch` |
| `remote.jpg` | `../xmp-rejected.jpg` with a reference to a remote manifest at `http://127.0.0.1:9/manifest.c2pa` and no embedded manifest. | exit 1, "must fetch remote manifests" |
| `test-anchors.pem` | `sample/trust_anchors.pem` of the `c2patool` release: the chain of its development certificate (c2pa-rs, MIT / Apache-2.0). Test use only. | |
| `manifest.json` | The manifest definition used for signing. | |
| `reports/*.json` | Reports `c2patool` printed for these files (`valid`, `trusted`, `invalid`), for the same photo signed as AI-generated (`ai`), and for the sample of the release, which has a signing time (`timestamped`). `hostile.json` is written by hand: markup, oversized and wrongly typed values. | |
| `reports/*.txt` | Standard error of the tool for a file without a manifest, a remote-only manifest and an unparsable file. | |

## Commands

```sh
cat > sign.toml <<'TOML'
version = 1
[verify]
remote_manifest_fetch = false
ocsp_fetch = false
[builder.thumbnail]
enabled = false
TOML
c2patool --settings sign.toml ../xmp-rejected.jpg -m manifest.json -o signed.jpg
# exits 1 after writing the file: the tool cannot read the remote manifest back
c2patool --settings sign.toml ../xmp-rejected.jpg -m manifest.json -r http://127.0.0.1:9/manifest.c2pa -s -o remote.jpg
python3 -c "d=bytearray(open('signed.jpg','rb').read()); d[len(d)-500]^=0xFF; open('tampered.jpg','wb').write(d)"

S=../../../resources/c2pa/settings.toml
c2patool --settings $S signed.jpg                                       > reports/valid.json
c2patool --settings $S signed.jpg trust --trust_anchors test-anchors.pem > reports/trusted.json
c2patool --settings $S tampered.jpg                                     > reports/invalid.json
```
