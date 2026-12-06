# ADR-128-01: Birthdates and ages: edited by the person or an admin, shown under settings that spare them, computed on the server

- **Status:** Accepted
- **Date:** 2026-12-06
- **Related features/specs:** Feature 128 (docs/specs/4-architecture/features/128-person-birthdate-age/spec.md)
- **Related open questions:** Q-128-01, Q-128-02, Q-128-07

## Context

Feature 128 adds an optional birthdate (full date or year only) to each Person of AI Vision and shows ages computed from it. A birthdate is personal data, and it can be stored for people who have no account (children, relatives). The AI Vision permission model already has two levels for a Person (`AiVisionPolicy`): renaming, merging and deleting (`CAN_MANAGE_PERSON`, open to logged-in users in the `public` and `private` face modes, limited to the linked user for a linked person) and the privacy flag `is_searchable` (`CAN_CHANGE_PERSON_SEARCHABILITY`: the linked user and admins only). A non-searchable person stays visible to admins and the linked user.

The owner asked for two global settings (birthdate display, off by default; age display, on by default), "visible to users (not guests)", and two per-person switches (hide birthdate, hide age, off by default).

## Decision

- **Edit rights (Q-128-01 A):** the birthdate and both switches follow the `is_searchable` rule: only the person's linked user and admins may change them (`CAN_EDIT_PERSON_BIRTHDATE`). The linked user may do so wherever they may open their own person, so in every face mode but `restricted`, and a request that changes only these fields does not need the rename right (`CAN_MANAGE_PERSON`). An unlinked person's birthdate is admin only. Resources expose `can_edit_birthdate`.
- **Visibility (Q-128-02 B):** admins and the person's linked user always see the birthdate and the ages. Any other logged-in user sees the birthdate when `ai_vision_face_birthdate_display_enabled` is on and the person's `is_birthdate_hidden` is off, and the ages when `ai_vision_face_age_display_enabled` is on and `is_age_hidden` is off. Guests never see either, in every face permission mode. The two rules are independent.
- **Computation:** ages are computed on the server (`PersonAgeCalculator`) from the photo's taken date or from today, and only the age record is sent. Resources leave the birthdate out (`null`) for viewers the rule refuses, so the client never has a hidden birthdate to compute from.
- Both rules live in one service (`PersonalDataVisibility`, built by the container on the request's settings and licence) used by every resource that carries a birthdate or an age; callers pass only the viewer and the person.
- **Supporter Edition (Q-128-07 A):** the feature needs SE. Without it the helper refuses every viewer, admins and the linked user included, `can_edit_birthdate` is false, `UpdatePersonRequest` refuses a birthdate or a switch turned on (422, as the other SE-only fields), and both settings are SE settings (`level` 1). Clearing still passes; stored values are kept and show again once SE is active. The check is not in `CAN_EDIT_PERSON_BIRTHDATE`, because `AiVisionPolicy::before()` lets admins through.

## Consequences

### Positive
- A person controls their own birthdate; no other editor ever sees a hidden one.
- Same mental model as `is_searchable`, already explained in the UI.
- One helper decides what leaves the server; resources cannot drift apart.

### Negative
- In `public`/`private` face modes, users who may rename an unlinked person cannot give it a birthdate; only an admin can.
- An admin cannot hide ages from themselves with the global setting.
- Without SE, an admin cannot see the stored birthdates (only clear them through the API).
- A visible age on a dated photo tells the birth year to within one year, even when the birthdate is hidden; this is accepted (the switches are independent by request).

## Alternatives Considered

- Q-128-01 B: birthdate by anyone who may rename, switches by linked user and admins. More useful for families in `public`/`private` mode, but editors see hidden birthdates.
- Q-128-01 C: everything by anyone who may rename. Editors could un-hide what an admin hid.
- Q-128-02 A: global settings apply to admins too, per-person switches spare admins and the linked user. Lets an admin turn ages off for themselves, at the cost of two rules.
- Q-128-02 C: everything applies to everyone, values only in the edit form. The person never sees their own age on their photos.
- Client-side computation from a sent birthdate: rejected, it would leak hidden birthdates.

## Security / Privacy Impact

- No new secret. The birthdate is personal data: it leaves the server only for viewers the visibility rule allows, and never for guests.
- No new route; the existing `PATCH /Person/{id}` gains fields under a stricter check than renaming.

## Operational Impact

- No new query on the photo faces, person photos or people listings (values computed from rows already loaded; settings from the request's cached configs).

## Links

- Related spec sections: `docs/specs/4-architecture/features/128-person-birthdate-age/spec.md#functional-requirements` (FR-128-04 … FR-128-06)
- Related ADRs: none
- Related issues / PRs: –
