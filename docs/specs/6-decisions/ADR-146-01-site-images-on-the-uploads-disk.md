# ADR-146-01: Site images in `site/` on the uploads disk, referenced by a `site:` marker in the setting

- **Status:** Accepted
- **Date:** 2026-12-27 (Decision 3 and 4 changed 2026-12-31)
- **Related features/specs:** Feature 146 (docs/specs/4-architecture/features/146-site-images/spec.md)
- **Related open questions:** Q-146-01, Q-146-02

## Context

Discussion #5198 asks for an upload button next to the settings that need an image: the watermarks (light and dark), the site logo, the landing logo and header logo, the landing backgrounds and the social media card. Today each holds a photo ID or a URL, so the image is a photo in some album or a file hosted elsewhere. The discussion asks for the files to live outside the photo library, on the same disk as the uploads, so S3 works too.

Constraints found in the code:
- The uploads disk is `images` (`public/uploads/` by default) or `s3` when `use-s3` is active. Album tracks (`tracks/`) and face crops (`faces/`) already store non-photo files there.
- `lychee:ghostbuster` deletes every file on that disk that no row names; `isInUse()` knows `tracks/`, `faces/` and watermarked copies (Feature 141).
- `public/dist/` (the `dist` disk of `user.css`) is not a volume in the official `docker-compose.yaml`.
- The settings are plain `string` configs; `Meta` already tells photo IDs from URLs, the other readers pass the value through or use the background mode config.

Affected modules: a new service and config type, the settings API (one upload route, `setConfigs`, `ConfigResource`), five readers (`InitConfig`, `LandingPageResource`, `Meta`, `Watermarker`, `WatermarkerEnabledCheck`), `Ghostbuster`, three v8 editors.

## Decision

1. Uploaded files are stored as `site/<name>` on the active upload disk (`s3` with `use-s3`, else `images`). `<name>` is 24 random URL-safe characters plus `png`, `jpg` or `webp` from the detected type.
2. A setting points to an uploaded file with the value `site:<name>`. A value is a marker only if it matches `/\Asite:[A-Za-z0-9_-]{24}\.(png|jpg|webp)\z/`. Photo IDs and URLs stay valid as they are; no data migration.
3. One service, `App\Services\SiteImages`, is the only code that turns a marker into a URL (disk URL, or `UrlGenerator::getAwsUrl()` on S3) or a file, and the only code that deletes one. Every reader passes the value through it. The settings that take an image have their own config type, `site_image` (`App\Enum\ConfigType::SITE_IMAGE`, set on the eight keys by a migration); only they may hold a marker. Their values stay strings: a photo ID, a URL or a marker.
4. `Ghostbuster::isInUse()` treats a file under `site/` as in use when a `site_image` config holds its marker (one query on `configs`; with deletion on, an orphan is checked again under the row lock before it is deleted).

_Changed 2026-12-31 after maintainer review:_ the keys were first listed in an enum (`App\Enum\SiteImageKey`) on plain `string` configs; the config type replaces that list (Q-146-02 C, for the type only, the marker stays).

## Consequences

### Positive
- Works on the local disk and on S3, and in the official Docker setup, with no new configuration.
- Existing settings keep working; no data migration.
- One place to review for path safety: no value outside the pattern reaches the disk.
- Upload backups cover the files.

### Negative
- The marker is a string convention instead of a table; each reader must call the service.
- A migration changes `type_range` of eight keys. The landing backgrounds have the type although they hold a photo or album ID in some modes.
- Rolling back to a release without this feature needs care: an older Ghostbuster removes `site/` files as orphans, and clearing the settings deletes them. So the upgrade notes say to copy `site/` from the uploads disk first, then clear the site image settings, then roll back (plan, T-146-17). Without SE (for example after the licence ran out) the watermark keys cannot be changed, in the UI or through the API (`ConfigKeyRequireSupportRule`); their markers can stay, since the older Watermarker skips an unknown photo ID and the copy of `site/` keeps the files.
- The marker does not name the disk: switching `use-s3` on after uploading breaks the links until the images are uploaded again.
- Ghostbuster must know one more folder.

## Alternatives Considered

- Q-146-01 B, `public/dist/`: no Ghostbuster change, but lost on container updates in Docker, local only, not in upload backups.
- Q-146-01 C, a new disk `site-images`: apart from photos, but one more disk to configure, mount, back up and set up for S3.
- Q-146-02 B, a `site_images` table: stores the disk per file, but a table and a query per read for at most eight files.
- A key list in code on plain `string` configs (first decision, replaced 2026-12-31): no migration, but a second list beside the settings table.

## Security / Privacy Impact

- Only users who may edit settings can upload. The type is checked on the content, the extension comes from the detected type, the name is random; the web server serves the file with an image type, and on S3 the object gets `ContentType` set to the detected type. No SVG (Q-146-03), so no script is served from the uploads folder.
- Markers typed by hand are checked on write (`Configs::sanity()`), and the service checks the pattern again before any disk access, so no value reaches a path outside `site/`.
- Site images are public on purpose (logos on the login page); they never use secure image links.

## Operational Impact

- Files sit in `uploads/site/` (or the bucket's `site/` prefix) next to the photos and are backed up with them.
- Ghostbuster gains one `configs` query per file under `site/`, and two more (lock and check again) per orphan it deletes.
- A replaced image is deleted on save; a failed delete is logged as a warning and left for Ghostbuster.

## Links

- Related spec sections: `docs/specs/4-architecture/features/146-site-images/spec.md` (FR-146-02 … FR-146-06, FR-146-11, FR-146-12, NFR-146-01 … NFR-146-03)
- Related ADRs: ADR-140-01 (per-photo watermark tone)
- Related issues / PRs: discussion #5198, #5184 (Feature 141, Ghostbuster orphans)
