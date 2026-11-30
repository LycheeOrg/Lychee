# Feature Plan 123 – Property Contracts

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Approved (analysis gate passed 2026-11-30)  
_Last updated:_ 2026-11-30

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

The request contracts and `AbstractAlbum` use PHP 8.4 interface properties (ADR-123-01). Success means:
- `app/Http/Requests/Traits/` holds only the 5 behaviour traits, `ResolvesSizeVariantAssetTrait` and `Authorize/`.
- No `Has*` request contract and no `AbstractAlbum` declares a getter for a value it exposes.
- `make phpstan` (level 4) and `php-cs-fixer` are clean, and every touched test class passes without assertion changes (NFR-123-01, NFR-123-02).

## Scope Alignment

- **In scope:** FR-123-01 to FR-123-11: 54 contracts, 115 request classes, 6 behaviour traits, 3 hand-written `basket()` getters plus 26 hand-written getters in 21 other requests (spec A.1), `HasTerms`, `AbstractAlbum` and its implementers, call sites in `app/` and `tests/`, docs.
- **Out of scope:** spec N1 to N5 (validation rules, `RequestAttribute`, other Eloquent attributes, PHPStan level, PHP 8.5+ syntax).

## Dependencies & Interfaces

- PHP 8.4 syntax (platform `8.4.24`); the local runtime is 8.6, so no 8.5+ construct (NFR-123-06).
- PHPStan 2.2.13 (`make phpstan`) analyses `app/` but not `tests/`. Test call sites are found by grep and by running the tests.
- Codemod: a one-off Python script in the session scratchpad (`codemod123.py <repo> <family> [--write]`), not committed (see Intent log). Without `--write` it prints a unified diff and the planned deletions. Rector (already in require-dev) is the fallback if a family needs type-aware rewriting that grep cannot scope.

## Assumptions & Risks

- **Assumptions:** no getter name collides with a method of `BaseApiRequest`, `FormRequest`, Laravel's or Symfony's `Request` (checked by reflection on 2026-11-30). So once the getter is gone, `$request->album()` can only mean the contract getter, and rewriting `$request-><getter>()` and `$this-><getter>()` inside `app/Http/Requests` textually is safe. Every other receiver is found by PHPStan (`method.notFound`) in `app/` and by the tests in `tests/`.
- **Risk: textual rewrite hits Eloquent.** `albums()`, `photos()`, `tags()`, `name()`, `album()` and `photo()` are also relations on models (NFR-123-04). Mitigation: the codemod rewrites only `$request->…()` and, inside `app/Http/Requests`, `$this->…()`. Other receivers are fixed by hand from the PHPStan report.
- **Risk: magic input reads change value (FR-123-09).** Audited: none of the 22 sites is affected (spec A.5).
- **Risk: `TypeError` on fresh Eloquent albums (FR-123-11).** Mitigation: T-123-03 pins the behaviour. Before the hooks, the 19 `new Album|TagAlbum|PersonAlbum()` sites in `app/` and `tests/` and every `->id`/`->title` read on a fresh model are reviewed. The album creation and maintenance test classes are run after the change.
- **Dead traits.** PHPStan does not report unused traits (checked 2026-11-30), so `RequestContractsTest` (c) is the guard. The 53 traits are deleted in the same increment as their family (paths approved, Q-123-03 A).
- **Risk: a request class extends another request that used the trait.** The codemod inlines the property in the class that has the `use` line, and subclasses inherit it.
- **Risk: test doubles (found 2026-11-30, probed in the session scratchpad).** Mockery 1.6.15 cannot mock an interface that declares properties: class generation ends in a fatal error ("contains 2 abstract methods … `$id::get`"). Mocks of concrete classes that declare the property (a request, `Album`) still work, plain or partial. PHPUnit 13.4.8 stubs such an interface and sets a property with `$stub->method(PropertyHook::get('title'))->willReturn(…)`. Two test files stub getters this feature removes, and the codemod does not rewrite `shouldReceive()`:
  - `tests/Unit/Http/Controllers/AuthControllerTest.php` (I7): 11 `Mockery::mock(LoginRequest::class)` stub `username()` and `password()`. The properties are `protected(set)`, so the test sets them with `ReflectionProperty::setValue()`, which bypasses asymmetric visibility (probed).
  - `tests/Unit/View/Components/MetaTest.php` (I10): 4 `Mockery::mock(AbstractAlbum::class)` become `createStub(AbstractAlbum::class)` with `PropertyHook::get()`, and the `get_photos` stubs are removed. The `Album` mocks stub `get_title()`; once `title` is a hook over `getAttribute()`, they stub `getAttribute('title')` or use a real `Album`.
  No dependency changes (NFR-123-03).
- **Pre-existing, out of scope:** `Album::replicate()` and `Album::attributesToArray()` already throw "Cannot instantiate enum App\Enum\AspectRatioType" (the `album_thumb_aspect_ratio` cast). Nothing in `app/` calls either on an album (`toArray()` is disabled by design), so `AbstractAlbumPropertiesTest` leaves them out (spec S-123-11). Listed under Follow-ups.
- **Smart albums already answer `->id`, `->title` and `->thumb`** through `MimicModel::__get()`. The S-123-09 smart-album case therefore pins today's value instead of failing first; the contract-shape test is the red guard for I10.

## Implementation Drift Gate

Run after T-123-12: check FR-123-01..11 against the code and tests (traceability table below), re-run `make phpstan`, `vendor/bin/php-cs-fixer fix --dry-run` and the test classes listed in tasks.md, and record the result in this section.

Completed 2026-11-30 by the agent (T-123-12); owner to acknowledge. Commits `1d49825e0` to `3517828a2` plus the T-123-12 docs commit.

- FR-123-01, FR-123-02: PASS. `RequestContractsTest` is green: every `Has*` contract declares public get-only properties and no method, except `HasVisitorId` (Q-123-05, exempted by name, and a stale entry would fail); every concrete request exposes its contract properties as `public` and `protected(set)`; `Traits/` holds exactly the 6 behaviour traits.
- FR-123-03: PASS. Names are the backing-field names; the one rename, `$order` → `$basket`, covers the 11 basket and checkout requests and `HasBasketTrait`.
- FR-123-04, FR-123-05: PASS. PHP loads the `HasAbstractAlbum` → `HasAlbum` hierarchy. `FinalizeRequest` and `CancelRequest` narrow `$basket` to `Order`, and `GetBasketRequest` keeps `?Order` (spec A.1 corrected). `@implements HasAlbums<Album>` holds under `make phpstan`.
- FR-123-06: PASS, as amended by Q-123-05. `$basket` and `$viewport` are properties, and `visitorId()` is unchanged.
- FR-123-07, FR-123-11: PASS, as amended by Q-123-06 D. `AbstractAlbumPropertiesTest` (8 tests) is green: values for the 3 Eloquent kinds and a smart album, `''` for an unsaved album and `FailedModelAssumptionException` for a saved one without a value, Eloquent behaviour unchanged, and the serialization round-trip. `get_photos()` stays.
- FR-123-08: PASS. A grep for the 59 removed getter names called on `$request`, and for `->get_id()`, `->get_title()`, `->get_thumb()`, in `app/` and `tests/` finds nothing. No alias was kept.
- FR-123-09: PASS. Audit in spec A.5, unchanged; the Feature tests of the touched controllers pass without assertion edits.
- FR-123-10: PASS. `HasTerms.php` deleted; the 54 approved paths are all gone and nothing else was deleted.
- NFR-123-01: PASS. The Feature_v2 and Feature_v3 classes run in each increment pass without assertion edits. Test changes were limited to test doubles (`AuthControllerTest`, `MetaTest`, `UnlockWithPasswordTest`).
- NFR-123-02: PASS. `make phpstan` clean at level 4; `vendor/bin/php-cs-fixer fix --dry-run` finds 0 of 3135 files; the feature diff adds no `@phpstan-ignore` and no baseline entry.
- NFR-123-03: PASS. `composer.json`, `composer.lock` and `phpstan.neon` are unchanged.
- NFR-123-04: PASS WITH NOTE. The rewrite was textual, not type-driven: the codemod (I3) rewrote only `$request-><getter>()` and, inside `app/Http/Requests`, `$this-><getter>()`. That never matches a model receiver, which is the concern NFR-123-04 states. PHPStan, the leftover grep and the test runs confirmed it. The `AbstractAlbum` rewrite matched `->get_id()`, `->get_title()` and `->get_thumb()`, names unique to `AbstractAlbum`. Rector was not needed.
- NFR-123-05: PASS. One increment per family (I4–I8), each green and committed separately.
- NFR-123-06: FAILED at first, now fixed. The feature diff has no PHP 8.5+ syntax, but T-123-11 put the album hooks in a trait, and PHP 8.4 cannot compose a trait's hooked property with the same interface property (fatal error when loading `Album`, `TagAlbum`, `PersonAlbum`). All local runs used PHP 8.6, so the gate missed it. It was found on 2026-11-30 while sizing Q-123-04 and fixed under Q-123-07: the hooks moved into `BaseAlbum` and the trait was deleted. Since then, every class under `app/Http/Requests`, `app/Models`, `app/SmartAlbums`, `app/Contracts` and `app/ModelFunctions` loads on `php8.4`, and the broad sweep runs with `php8.4 artisan test`.
- Known local-only failures, outside this feature: `ImportFromServerBrowseTest` (empty untracked `tests/Frontend`), and `PhotoZipUploadTest` and `SafeZipExtractorTest` (local PHP 8.6 runtime; pass with `php8.4`).
- Lesson: the local `php` is 8.6 and CI is 8.4. Run language-feature changes with `php8.4`.

## Increment Map

1. **I1 – Docs and analysis gate** (T-123-01)
   - _Goal:_ spec approved, ADR-123-01, plan, tasks, gate recorded.
   - _Exit:_ analysis gate PASS (below).
2. **I2 – Guard tests, failing first** (T-123-02, T-123-03)
   - _Goal:_ executable definition of done.
   - _Steps:_ `tests/Unit/Http/Requests/RequestContractsTest` (extends `AbstractTestCase`, reflection only): (a) every `Has*` contract declares at least one property and no method; (b) for every request implementing a contract, each contract property is public and either `protected(set)` or hooked; (c) `app/Http/Requests/Traits/*.php` holds only the 5 behaviour traits and `ResolvesSizeVariantAssetTrait`. `tests/Unit/Models/AbstractAlbumPropertiesTest`: S-123-09 (values equal the former getters on `Album`, `TagAlbum`, `PersonAlbum`, a smart album), S-123-10 (`TypeError` on a fresh `Album`), S-123-11 (`fill`, `toArray`, `getDirty`, `replicate` unchanged).
   - _Commands:_ `php artisan test --filter=RequestContractsTest`, `php artisan test --filter=AbstractAlbumPropertiesTest` (both red).
3. **I3 – Codemod** (T-123-04)
   - _Goal:_ a scratchpad script that, for a list of contracts: rewrites each contract method as an interface property (`@return` → `@var`); replaces each `use <Contract>Trait;` line (and its `@use …<T>` docblock) in request classes with the trait's property declarations turned `public protected(set)`, with the template substituted; removes the trait import; rewrites `$request-><getter>()` in `app/` and `tests/` and `$this-><getter>()` in `app/Http/Requests` to the property; deletes the trait files.
   - _Exit:_ dry run on I4's family shows the expected diff.
4. **I4 – Album family** (T-123-05): `HasAbstractAlbum`, `HasBaseAlbum`, `HasAlbum`, `HasTagAlbum`, `HasPersonAlbum`, `HasAlbums`, `HasAlbumIds`, `HasParentAlbum`, `HasFromAlbum`, `HasTimelineAlbum`, `HasAlbumSortingCriterion`.
5. **I5 – Photo family** (T-123-06): `HasPhoto`, `HasPhotos`, `HasPhotoIds`, `HasPhotoSortingCriterion`, `HasPhotoLayout`, `HasTimelinePhoto`, `HasSizeVariant`, `HasTakenAt`, `HasUploadDate`, `HasFromId`, plus `HasAspectRatioTrait` (no contract).
6. **I6 – Album settings family** (T-123-07): `HasTitle`, `HasDescription`, `HasCopyright`, `HasLicense`, `HasHeaderFocus`, `HasTitleCustomization`, `HasDateScrubber`, `HasPublishedAt`, `HasIsPinned`, `HasCompactBoolean`.
7. **I7 – Users and access family** (T-123-08): `HasUser`, `HasUsername`, `HasPassword`, `HasEmail`, `HasRole`, `HasQuotaKB`, `HasUserIds`, `HasUserGroup`, `HasUserGroupIds`, `HasOwnerId`, `HasAccessPermission`, `HasAccessPermissionResource`, `HasNote`.
8. **I8 – Tags, search, faces, configs family** (T-123-09): `HasName`, `HasTag`, `HasTags`, `HasSearchTokens`, `HasIsAnd`, `HasEditableConfigs`, `HasFace`, `HasPerson`.
   - _Steps for I4–I8:_ run the codemod for the family; fix the PHPStan `method.notFound` leftovers by hand; `php-cs-fixer`; run the test classes of the controllers whose call sites changed.
   - _Commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, `php artisan test --filter=RequestContractsTest` and the per-family classes listed in tasks.md.
9. **I9 – Behaviour traits and dead contract** (T-123-10): `HasBasket` → `$basket` (trait plus `FinalizeRequest` and `CancelRequest` with non-null `Order`, and `GetBasketRequest` with `?Order`); `HasVisitorIdTrait` and `HasVisitorId` keep `visitorId()` (Q-123-05), so `RequestContractsTest` exempts `HasVisitorId` by name and `AlbumController` drops its unused `use`; `HasMapViewportTrait` → `public protected(set) MapViewport $viewport`; delete `HasTerms`. After this, `RequestContractsTest` is green.
10. **I10 – `AbstractAlbum` properties** (T-123-11): review the fresh-model reads; hooks in `BaseAlbum` (first in the `HasAbstractAlbumProperties` trait, moved and the trait deleted for PHP 8.4, Q-123-07) with the unsaved-album check on `id` and `title` and a hook-free `__sleep()` (Q-123-06 D), dropping the `@property` lines for `id`, `title` and `thumb`; `get_photos()` stays (Q-123-06); `BaseSmartAlbum` with `protected(set)` `id` and `title`, the `thumb` hook and `computeThumb()`, `forUser()` reset; interface; rewrite the 64 `get_id()`, `get_title()` and `get_thumb()` calls (`get_*` names are unique to `AbstractAlbum`, so a textual rewrite is safe; PHPStan confirms it). After this, `AbstractAlbumPropertiesTest` is green.
12. **I12 – Request getters no contract declares** (T-123-13, T-123-14, Q-123-04 A): extend `RequestContractsTest` with a check (d) that no request class declares a trivial getter (red); run the codemod in a per-class name mode over the 90 getters of spec A.7, skipping `path` (hand edit in `Cleaning`); fix the `shouldReceive()` stubs on request mocks by hand; re-run the drift gate. Commands as I4–I8, with `php8.4 artisan test`.
11. **I11 – Docs and drift gate** (T-123-12): coding conventions, knowledge map, `app/SmartAlbums/README.md`, roadmap, drift gate.

## Files to delete (Q-123-03, approved)

Owner approved all 54 paths on 2026-11-30 (Q-123-03 A). The 53 pure-getter traits are deleted family by family in I4–I8, each increment deleting the traits it replaces:

  - `app/Http/Requests/Traits/HasAbstractAlbumTrait.php`
  - `app/Http/Requests/Traits/HasAccessPermissionResourceTrait.php`
  - `app/Http/Requests/Traits/HasAccessPermissionTrait.php`
  - `app/Http/Requests/Traits/HasAlbumIdsTrait.php`
  - `app/Http/Requests/Traits/HasAlbumSortingCriterionTrait.php`
  - `app/Http/Requests/Traits/HasAlbumsTrait.php`
  - `app/Http/Requests/Traits/HasAlbumTrait.php`
  - `app/Http/Requests/Traits/HasAspectRatioTrait.php`
  - `app/Http/Requests/Traits/HasBaseAlbumTrait.php`
  - `app/Http/Requests/Traits/HasCompactBooleanTrait.php`
  - `app/Http/Requests/Traits/HasCopyrightTrait.php`
  - `app/Http/Requests/Traits/HasDateScrubberTrait.php`
  - `app/Http/Requests/Traits/HasDescriptionTrait.php`
  - `app/Http/Requests/Traits/HasEditableConfigsTrait.php`
  - `app/Http/Requests/Traits/HasEmailTrait.php`
  - `app/Http/Requests/Traits/HasFaceTrait.php`
  - `app/Http/Requests/Traits/HasFromAlbumTrait.php`
  - `app/Http/Requests/Traits/HasFromIdTrait.php`
  - `app/Http/Requests/Traits/HasHeaderFocusTrait.php`
  - `app/Http/Requests/Traits/HasIsAndTrait.php`
  - `app/Http/Requests/Traits/HasIsPinnedTrait.php`
  - `app/Http/Requests/Traits/HasLicenseTrait.php`
  - `app/Http/Requests/Traits/HasNameTrait.php`
  - `app/Http/Requests/Traits/HasNoteTrait.php`
  - `app/Http/Requests/Traits/HasOwnerIdTrait.php`
  - `app/Http/Requests/Traits/HasParentAlbumTrait.php`
  - `app/Http/Requests/Traits/HasPasswordTrait.php`
  - `app/Http/Requests/Traits/HasPersonAlbumTrait.php`
  - `app/Http/Requests/Traits/HasPersonTrait.php`
  - `app/Http/Requests/Traits/HasPhotoIdsTrait.php`
  - `app/Http/Requests/Traits/HasPhotoLayoutTrait.php`
  - `app/Http/Requests/Traits/HasPhotoSortingCriterionTrait.php`
  - `app/Http/Requests/Traits/HasPhotosTrait.php`
  - `app/Http/Requests/Traits/HasPhotoTrait.php`
  - `app/Http/Requests/Traits/HasPublishedAtTrait.php`
  - `app/Http/Requests/Traits/HasQuotaKBTrait.php`
  - `app/Http/Requests/Traits/HasRoleTrait.php`
  - `app/Http/Requests/Traits/HasSearchTokensTrait.php`
  - `app/Http/Requests/Traits/HasSizeVariantTrait.php`
  - `app/Http/Requests/Traits/HasTagAlbumTrait.php`
  - `app/Http/Requests/Traits/HasTagsTrait.php`
  - `app/Http/Requests/Traits/HasTagTrait.php`
  - `app/Http/Requests/Traits/HasTakenAtDateTrait.php`
  - `app/Http/Requests/Traits/HasTimelineAlbumTrait.php`
  - `app/Http/Requests/Traits/HasTimelinePhotoTrait.php`
  - `app/Http/Requests/Traits/HasTitleCustomizationTrait.php`
  - `app/Http/Requests/Traits/HasTitleTrait.php`
  - `app/Http/Requests/Traits/HasUploadDateTrait.php`
  - `app/Http/Requests/Traits/HasUserGroupIdsTrait.php`
  - `app/Http/Requests/Traits/HasUserGroupTrait.php`
  - `app/Http/Requests/Traits/HasUserIdsTrait.php`
  - `app/Http/Requests/Traits/HasUsernameTrait.php`
  - `app/Http/Requests/Traits/HasUserTrait.php`

Plus `app/Contracts/Http/Requests/HasTerms.php` in I9. All 54 deleted by 2026-11-30 (I4–I9).

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-123-01 | I2, I4 / T-123-02, T-123-05 | `RequestContractsTest` (b); album tests |
| S-123-02 | I2 / T-123-02 | `RequestContractsTest` (b) checks `protected(set)`; PHPStan `assign.propertyProtectedSet` |
| S-123-03 | I4 / T-123-05 | PHP loads the `HasAbstractAlbum` → `HasAlbum` hierarchy; `make phpstan` |
| S-123-04 | I9 / T-123-10 | `FinalizeRequest` and `CancelRequest` declare non-null `Order $basket` against `?Order` |
| S-123-05 | I4–I8 | Properties keep their former defaults; no default added |
| S-123-06 | I4 / T-123-05 | `@implements HasAlbums<Album>`; `make phpstan` |
| S-123-07 | I9 / T-123-10 | Unchanged code (Q-123-05); metrics and zip tests |
| S-123-08 | I1 / spec A.5 | Audit: no change needed |
| S-123-09 | I2, I10 / T-123-03, T-123-11 | `AbstractAlbumPropertiesTest` |
| S-123-10 | I2, I10 / T-123-03, T-123-11 | `AbstractAlbumPropertiesTest` |
| S-123-11 | I2, I10 / T-123-03, T-123-11 | `AbstractAlbumPropertiesTest` |

## Analysis Gate

Completed 2026-11-30 by the agent; owner to acknowledge.

1. Specification completeness: PASS. Goals, FR-123-01..11 and NFR-123-01..06 are filled in; Q-123-01 and Q-123-02 are folded into G2, G3, FR-123-02, FR-123-07 and FR-123-11; no UI, so no mock-up.
2. Open questions: PASS. Q-123-01 and Q-123-02 are resolved and ADR-123-01 is Accepted. Q-123-03 (approval of the deletion paths) resolved A on 2026-11-30.
3. Plan alignment: PASS. Plan links spec and tasks; success criteria restate G1–G5 and NFR-123-01/02.
4. Tasks coverage: PASS. Every FR maps to a task (traceability below); tests (T-123-02, T-123-03) come before the code; increments are family-sized.
5. Working agreements: PASS. No dependency added (NFR-123-03); no shim (FR-123-08); deletions approved (Q-123-03 A); ADRs reviewed: ADR-123-01 only (no older ADR references this area).
6. Tooling readiness: PASS. Commands are listed in tasks.md.

| FR | Tasks |
|----|-------|
| FR-123-01 | T-123-02, T-123-05..09 |
| FR-123-02 | T-123-02, T-123-05..09 |
| FR-123-03 | T-123-04..10 |
| FR-123-04 | T-123-05 |
| FR-123-05 | T-123-05, T-123-06 |
| FR-123-06 | T-123-10 |
| FR-123-07 | T-123-03, T-123-11 |
| FR-123-08 | T-123-04..11 |
| FR-123-09 | T-123-01 (audit, spec A.5) |
| FR-123-10 | T-123-10 |
| FR-123-11 | T-123-03, T-123-11 |

## Exit Criteria

- All tasks ticked; `RequestContractsTest` (including check (d), FR-123-12) and `AbstractAlbumPropertiesTest` green.
- `vendor/bin/php-cs-fixer fix`, `make phpstan` clean; every per-family test class green.
- Coding conventions, knowledge map, SmartAlbums README and roadmap updated; drift gate recorded.

## Follow-ups / Backlog

- Narrow request property types where validation guarantees them (FR-123-04 allows it; this feature keeps the former types except S-123-04).
- Raising PHPStan above level 4 would make the nullable `?Album` reads visible; separate feature.
- Request getters that no contract declares: Q-123-04 (open).
- Other getter-only shapes outside requests (survey 2026-11-30): `App\Contracts\PhotoCreate\PhotoDTO` (`getPhoto()`, `getTags()` over 4 DTOs, 25 call sites), `SizeVariants` (9 getters `getOriginal()`…`getPlaceholder()` over private properties, about 70 call sites in `app/` and 14 in `tests/`, plus Mockery stubs in `MetaTest`), and small DTOs (`BacktraceRecord`, `ImportDTO`, `ImportEventReport`, the Shop gateway responses, `Metadata/Versions/*`, `AbstractSizeVariantNamingStrategy::getExtension()`/`setExtension()`). Not candidates: `uniqueId()` on jobs and `SlugRule::message()` (Laravel requires methods), `Contracts/Laminas` (mirrors a library), the `MediaFile` file classes (most of their methods compute).
- `Album::replicate()` and `Album::attributesToArray()` throw on the `album_thumb_aspect_ratio` enum cast (found 2026-11-30 while writing T-123-03; predates this feature, no caller in `app/`).

## Intent log

- 2026-11-30: owner asked to use PHP 8.4 property contracts for the request traits and for `AbstractAlbum::get_id()`/`get_title()`/`get_thumb()`. Inventory and probes (spec Appendix A) were run with throwaway scripts in the session scratchpad (`probe.php`, `eloquent.php`, `smart.php`) plus a temporary `app/ZzProbe.php` analysed by PHPStan and removed right after. Owner answered Q-123-01 A and Q-123-02 A.
- 2026-11-30 (session resumed with "continue"): T-123-02 and T-123-03 written and run red (`php artisan test --filter=RequestContractsTest`, `--filter=AbstractAlbumPropertiesTest`, scoped `php-cs-fixer`). Throwaway probes in the session scratchpad (`mockery_probe*.php`, `refl_probe.php`, `refl2.php`, `phpunit_probe/`) established the test-double risk above and the reflection API the guard test relies on (`isProtectedSet()`, `isVirtual()`, `hasHook()`; interface `{ get; }` properties are abstract, virtual, get-hooked and not listed by `getMethods()`).
- 2026-11-30 ("Implement the next increments"): owner chose one local commit per increment, no push. Each family runs as `codemod123.py <repo> <family>` (dry run, diff reviewed), then `--write`, then `php-cs-fixer` scoped to the changed files (`--config=.php-cs-fixer.php --path-mode=intersection`), `make phpstan`, a grep for leftover `->getter()` calls, and the test namespaces listed in each task's Notes, run one after the other by a scratchpad runner (`runtests.sh`).
- 2026-11-30 (T-123-10, T-123-11): the owner kept `visitorId()` (Q-123-05). T-123-11's first test run found that Laravel reads the album hooks on albums that are not saved (Q-123-06). The owner then asked about bypassing Eloquent creation, raw inserts, nullable types (measured with PHPStan: level 4 clean, level 8 +42 errors) and a check in the getter. The check was prototyped and chosen (D), together with a hook-free `__sleep()`, which the `thumb` hook makes necessary anyway, and `get_photos()` stays. Probes in the scratchpad (`TraceProbeTest`, `GraphProbeTest`, `SerProbeTest`, `pstan/probe.php`) were copied into `tests/Unit` only to run and removed right after.
