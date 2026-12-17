# ADR-133-01: Who Reads and Who Writes Album Comments

- **Status:** Accepted
- **Date:** 2026-12-15
- **Related features/specs:** Feature 133 (docs/specs/4-architecture/features/133-album-comments/spec.md)
- **Related open questions:** Q-133-02, Q-133-03, Q-133-05, Q-133-06, Q-133-09

## Context

Feature 133 adds comments to regular albums (Pro, v8 only). Comments carry the name of their author, and Lychee does not show user names to guests today. Album access already distinguishes guests and logged-in users (`AlbumPolicy::CAN_ACCESS`), and album shares carry per-permission grants (`grants_edit`, `grants_cull`, …). The owner required that writing needs an account, with guests allowed only behind an instance setting, off by default (R2), and that each album turns comments on or off (R4). The question was whether reading follows a separate rule, and whether writing needs a share permission on top of the switches.

Affected modules: `AlbumPolicy`, `AlbumRightsResource`, the comment requests and resources (API v2 and v3), the v8 comment panel.

## Decision

Two switches decide **which albums** take comments; access and login decide **who**:

1. An album takes comments when it is a regular album, the instance has Pro, `comments_enabled` is on, and the album's `is_comments_enabled` is On, or Default (`NULL`) while `comments_default` is on (Q-133-05 A, amended by Q-133-12 B on 2026-12-17).
2. **Read** (`AlbumPolicy::CAN_READ_COMMENTS`): a logged-in user who may access the album; a guest who may access it only while `comments_guest_enabled` is on and the album lets guests in: its `is_guest_comments_enabled` is On, or Default (`NULL`) while `comments_guest_default` is on (Q-133-02 A, amended by Q-133-13 A on 2026-12-17).
3. **Write** (`AlbumPolicy::CAN_COMMENT`): the same people. No share permission is involved (Q-133-03 A). Guests give a name and are throttled per IP (Q-133-09 A).
4. **Edit**: the logged-in author only. **Delete**: the logged-in author, or an admin; album owners have no extra right; guests cannot edit or delete (Q-133-06).
5. Admins pass every read and write check where the album takes comments (`BasePolicy::before`), but never edit other people's comments.

## Consequences

### Positive
- Account names are never shown to the public unless an admin turns guest comments on.
- No migration of `access_permissions`, no column in the sharing dialog, no new grant default.
- One rule for reading and writing: whoever sees the panel may also write in it.

### Negative
- An album owner cannot let one viewer comment and not another: the only control is the album switch.
- Guests of a public album do not see an existing discussion while guest comments are off for the instance or for the album.
- Album owners need an admin to remove someone else's comment from their album.

## Alternatives Considered

- Reading open to everyone who can open the album (Q-133-02 B): simplest, but makes the display names of commenting users public. Rejected.
- A `comments_visibility` setting (Q-133-02 C): flexible, but one more setting and an `editor` level that contradicts letting viewers write. Rejected.
- A `grants_comment` share permission (Q-133-03 B): per-person control, but logged-in viewers of a public album without a share could never write, and it adds migration and sharing UI. Rejected.
- An audience value on the album switch (Q-133-03 C): invited-only discussions without a permission, but a three-value control for a rare need. Rejected.

## Security / Privacy Impact

- `CommentResource::author_name` is the display name, falling back to the username for logged-in readers only (NFR-133-06); no comment data reaches a reader who fails `CAN_READ_COMMENTS`.
- Guests are an attack surface only when an admin turns them on (`comments_guest_enabled`, which also stops every album set to On for guests); their posts are throttled, their names and content are stored as text and never rendered as HTML; no IP address is stored.

## Operational Impact

- No new background work. Turning `comments_enabled` off hides every comment at once without deleting data.

## Links

- Related spec sections: `docs/specs/4-architecture/features/133-album-comments/spec.md` FR-133-05, FR-133-07, FR-133-10, FR-133-11, FR-133-13, NFR-133-06
- Related ADRs: ADR-129-02 (album share grants)
