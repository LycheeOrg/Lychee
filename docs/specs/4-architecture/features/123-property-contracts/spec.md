# Feature 123 – Property Contracts

| Field | Value |
|-------|-------|
| Status | Approved (Q-123-01 A, Q-123-02 A, owner 2026-11-30; ADR-123-01) |
| Last updated | 2026-11-30 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #123 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

Lychee requires PHP 8.4 (`composer.json`: `"php": "^8.4"`, platform `8.4.24`), but the code uses none of PHP 8.4's property features yet. Request classes expose their validated values through 55 single-method contracts (`app/Contracts/Http/Requests/Has*.php`). They are implemented by 59 traits (`app/Http/Requests/Traits/*.php`), 53 of which only hold a `protected` property and a getter. The `AbstractAlbum` model contract has the same pattern (`get_id()`, `get_title()`, `get_thumb()`). PHP 8.4 lets an interface declare a get-only property (`public ?Album $album { get; }`), and a class can satisfy it with an asymmetric-visibility property (`public protected(set)`) or a property hook. This feature replaces the getters with such properties. HTTP behaviour does not change; the change is internal to the backend (requests, controllers, actions, album models).

## Goals

- G1: Request contracts declare get-only interface properties instead of getter methods.
- G2: The 53 pure-getter request traits are deleted; each request declares the properties it sets inline (Q-123-01 A, ADR-123-01).
- G3: `AbstractAlbum` exposes `id`, `title` and `thumb` as interface properties instead of `get_*()` methods (Q-123-02 A, ADR-123-01).
- G4: Dead contract code is removed: `HasTerms` (no implementer, no caller). `AbstractAlbum::get_photos()` stays (owner, 2026-11-30, Q-123-06): it is behaviour, not a plain getter.
- G5: No change to HTTP behaviour (routes, payloads, status codes, authorization).
- G6: Every plain value a request exposes is a property, whether or not a contract declares it (Q-123-04 A).

## Non-Goals

- N1: The behaviour traits stay as they are, apart from their getter: `HasBasketTrait::prepareBasket()`, `HasMapViewportTrait` (rules and resolution), `HasImportRootTrait`, `HasHeldGrantsTrait`, `ResolvesSizeVariantAssetTrait` and the `Traits/Authorize/*` traits.
- N2: No change to request validation rules, `processValidatedValues()` logic or the `RequestAttribute` constants.
- N3: Eloquent attributes other than the `AbstractAlbum` ones (`id`, `title`, `thumb`) keep using Laravel's magic accessors.
- N4: PHPStan stays at level 4 (raising it is separate work).
- N5: No PHP 8.5+ syntax: the local runtime is 8.6, but the platform target is 8.4.

## Functional Requirements

Consumers here are the controllers, actions and tests that read request values or album properties.

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-123-01 | Each request contract under `app/Contracts/Http/Requests/` declares get-only interface properties (`public T $name { get; }`) instead of getter methods. One exception: `HasVisitorId` keeps `visitorId()` (FR-123-06, Q-123-05). | `$request->album` returns the value set in `processValidatedValues()`. | PHP refuses to load a request that implements the contract without a compatible public property. | Reading a typed property that was never set throws `Error` ("must not be accessed before initialization"), as the getter does today. | None. | Owner request 2026-11-30. |
| FR-123-02 | Requests store these values in `public protected(set)` properties, declared inline in the request class that sets them (Q-123-01 A). A request inherits them from its parent request when the parent sets them. The behaviour traits of FR-123-06 keep declaring the property they set. A request that writes a getter with a contract getter's name itself (Appendix A.1, 26 getters in 21 requests, most not implementing the contract) loses the getter too, and its own property becomes `public protected(set)`, so one name never means a method on one request and a property on another. | Requests and their traits assign them; any other class can read them. | PHP and PHPStan (`assign.propertyProtectedSet`) reject a write from outside the request class hierarchy. | Outside write throws `Error`: "Cannot modify protected(set) property". | None. | PHP 8.4 asymmetric visibility. |
| FR-123-03 | Property names are the current backing-field names, all snake_case: `albumIds()` → `$album_ids`, `photoSortingCriterion()` → `$photo_sorting_criterion`, `ownerId()` → `$owner_id`, `isDateScrubberEnabledProvided()` → `$is_date_scrubber_enabled_provided`, `user2()` → `$user2`. One rename: `basket()` (backing field `$order`) → `$basket`. | One name per value across the request, its contract and its call sites. | PHPStan reports any call site still using a removed getter. | — | None. | Coding conventions (snake_case variables). |
| FR-123-04 | The album contract hierarchy narrows the `album` type covariantly: `HasAbstractAlbum` (`?AbstractAlbum`) → `HasBaseAlbum` (`?BaseAlbum`) → `HasAlbum` (`?Album`), `HasTagAlbum` (`?TagAlbum`), `HasPersonAlbum` (`?PersonAlbum`). A request can declare a narrower type than its contract (for example non-null `Album` where validation makes the album required). | Code typed against `HasAbstractAlbum` reads an `?AbstractAlbum`; code typed against the request reads the narrower type. | PHP rejects a widening; PHPStan checks the narrowed type at each assignment. | — | None. | Probe A.3. |
| FR-123-05 | Generic contracts keep their template: `HasAlbums<T>` / `HasPhotos` declare `/** @var Collection<int,T> */ public Collection $albums { get; }`. Requests state the binding with `@implements HasAlbums<Album>`. | PHPStan infers `Collection<int,Album>` from the contract, the request and its trait. | — | — | None. | Probe A.4. |
| FR-123-06 | Behaviour traits replace only their getter. `HasBasketTrait` exposes `$basket` and `HasMapViewportTrait` exposes `$viewport`. `HasVisitorIdTrait` and its `HasVisitorId` contract keep the `visitorId()` method unchanged (Q-123-05): `ZipController`, `VueController` and `AlbumHeadController` use the trait too, and the method hashes the current `request()`. `AlbumController` drops its unused `use HasVisitorIdTrait`. | Each value is the same as the one the current getter returns. | — | — | None. | N1. |
| FR-123-07 | `AbstractAlbum` declares `public string $id { get; }`, `public string $title { get; }` and `public ?Thumb $thumb { get; }` instead of `get_id()`, `get_title()` and `get_thumb()` (Q-123-02 A). Eloquent albums (`Album`, `TagAlbum`, `PersonAlbum`) get them from their abstract parent `BaseAlbum` as virtual hooks (declared in the class, not a trait: PHP 8.4 cannot compose a trait's hooked property with the interface's, Q-123-07): `id` and `title` read through `getAttribute()` and write through `setAttribute()`, and the get-only `thumb` reads through `getAttribute('thumb')` (a relation on `Album`, an accessor on `TagAlbum` and `PersonAlbum`). The `id` and `title` getters check for a missing value (FR-123-11). `BaseAlbum` overrides `__sleep()` so that serialisation never runs the hooks (Q-123-06 D). `BaseSmartAlbum` declares `id` and `title` as `public protected(set)`, and `thumb` as a backed `public protected(set) ?Thumb` with a get hook that caches the result of `computeThumb()` (the former `getThumbAttribute()`); `forUser()` still resets the cache. `get_photos()` stays on the interface, in `BaseAlbum` and in `BaseSmartAlbum` (Q-123-06). | `$album->id`, `$album->title` and `$album->thumb` return the values `get_id()`, `get_title()` and `get_thumb()` return today, for every album kind. | PHP refuses to load an album class without these properties. | See FR-123-11. | None. | Owner request 2026-11-30, ADR-123-01. |
| FR-123-08 | Every call site of a removed getter reads the property instead: 336 calls on `$request` in `app/` and `tests/`, 17 `$this->…()` calls inside requests, plus the `AbstractAlbum` getters (Q-123-02). No getter is kept as an alias. | `grep` finds no call to a removed getter name on a request or album. | PHPStan level 4 reports any call that was missed. | — | None. | AGENTS.md backward-compat stance (no shims). |
| FR-123-09 | Making a property public changes what `$request->name` returns outside the class: today, for a `protected` property, Laravel's `__get()` returns the raw input. The 22 bare property reads on `$request` in 7 controllers were audited (Appendix A.5): all read a `public` property the request already declares, so each keeps the value it reads today. | Each site reads the same value as before. | Audit in Appendix A.5. | — | None. | Analysis 2026-11-30 (Appendix A.5). |
| FR-123-10 | `App\Contracts\Http\Requests\HasTerms` is deleted (no implementer, no caller). | — | — | — | None. | G4. |
| FR-123-11 | (Q-123-06 D) An Eloquent album that is not saved yet has no id and may have no title, and Laravel reads `id` on such albums itself: `BelongsTo` builds its constraint from it while a fresh album resolves `base_class`. The `id` and `title` getters therefore return `''` while the album is not saved (`!$this->exists`). On a saved album a missing value throws `FailedModelAssumptionException`. No hook is widened to `?string` (that costs 42 level-8 PHPStan errors). | Saved albums always read their stored value. | A saved album without `id` or `title` throws `FailedModelAssumptionException`. | — | None. | Q-123-02 A, Q-123-06 D. |
| FR-123-12 | (Q-123-04 A) A request method that only returns one of the request's own properties (`public function x(): T { return $this->y; }`), with no contract declaring it, is removed, and `$y` becomes `public protected(set)` under its backing-field name (FR-123-03): `mayUpload()` → `$may_upload`, `senderName()` → `$name`, `uploadedFile()` → `$file`. Callers read `$request->y`. Methods that compute something stay methods (`FrameRequest::subAlbumRoot()`). 90 getters, 74 names, 54 requests (Appendix A.7). `CleaningRequest::path()` overrides Laravel's `Request::path()`: its removal gives that request Laravel's method back, so its 4 callers in `Admin\Maintenance\Cleaning` are rewritten by hand, never by a global replace. | `RequestContractsTest` finds no trivial getter in a request class. | PHPStan reports any call left on a removed method. | — | None. | Q-123-04 A. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-123-01 | No HTTP behaviour change. | Internal refactor. | The Feature_v2 and Feature_v3 test classes for every touched request pass without edits to their assertions. | Existing test suites. | G5. |
| NFR-123-02 | Static analysis and formatting stay clean. | Quality gate. | `make phpstan` at level 4 with no new ignores or baseline entries; `vendor/bin/php-cs-fixer fix` changes nothing more. PHPStan 2.2.13 and php-cs-fixer 3.95.32 already parse interface properties, hooks and asymmetric visibility (Appendix A). | — | AGENTS.md quality gate. |
| NFR-123-03 | No new dependency. | Dependency policy. | `composer.json` unchanged. `rector/rector` (^2.0, already in require-dev) may be used for the call-site rewrite. | — | AGENTS.md. |
| NFR-123-04 | Call sites are rewritten by type, never by text. `albums()`, `photos()`, `tags()`, `name()`, `album()` and `photo()` are also Eloquent relation or attribute names, so a textual replace would break models. | Correctness. | Rector rule scoped to receivers typed as a request class, or a manual edit per file. | Rector. | Analysis 2026-11-30. |
| NFR-123-05 | Delivery in increments of about 90 minutes or less, one contract family per increment, each one green (PHPStan, php-cs-fixer, touched test classes). | AGENTS.md. | tasks.md. | — | AGENTS.md. |
| NFR-123-06 | PHP 8.4 syntax only. | Platform `8.4.24`. | No PHP 8.5+ construct (pipe operator, `clone with`, `#[\NoDiscard]`…). | — | composer.json. |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-123-01 | A request that implements `HasAlbum` exposes `$request->album` (`?Album`) after validation; a controller reads it without a method call. |
| S-123-02 | A write to `$request->album` from a controller throws `Error`; PHPStan reports `assign.propertyProtectedSet`. |
| S-123-03 | Code typed against `HasAbstractAlbum` reads an `?AbstractAlbum` from a request whose class declares `?Album` (covariance across the contract hierarchy). |
| S-123-04 | A request narrows `?Album` to `Album` (required album); PHP loads the class and PHPStan accepts it. |
| S-123-05 | Reading a typed property with no default that was never set throws `Error`, as the getter does today. |
| S-123-06 | `HasAlbums<Album>`: PHPStan infers `Collection<int,Album>` for `$request->albums`. |
| S-123-07 | (Q-123-05) `visitorId()` is unchanged on `PhotoMetricsRequest` and on the controllers that use `HasVisitorIdTrait`: the xxh64 hash of the current request's IP and user agent. |
| S-123-08 | The 22 bare `$request->x` reads in controllers return the same value as before the change. |
| S-123-09 | (Q-123-02 A) `$album->id`, `->title` and `->thumb` return the same values as `get_id()`, `get_title()` and `get_thumb()` today, for `Album`, `TagAlbum`, `PersonAlbum` and each smart album. |
| S-123-10 | (Q-123-06 D) On an Eloquent album that is not saved yet, `id` and `title` read `''` (also through `isset()` and `??`) where the magic getter returned `null`; the read does not write the attribute. On a saved album without them, the read throws `FailedModelAssumptionException`. |
| S-123-11 | (Q-123-02 A, Q-123-06 D) Hooked properties on Eloquent albums keep `fill()`, dirty tracking, `newFromBuilder()`, `save()`, `serialize()`, `ArrayAccess` and the raw attribute store unchanged (probe A.6). `serialize()` never runs the hooks: `Model::__sleep()` reads every property through `get_object_vars()`, which would run the `thumb` hook (a relation query) and the `id` and `title` hooks, also on the blank album a `BelongsToMany` pivot keeps. `BaseAlbum::__sleep()` builds the same list from the backing store. `toArray()` is disabled on albums by design, and `replicate()` and `attributesToArray()` already throw on `Album` before this feature (the `album_thumb_aspect_ratio` enum cast, no caller in `app/`), so they are not part of the guarantee. |
| S-123-12 | (Q-123-04 A) No request class declares a method whose body is `return $this-><property>;`. `$request->may_upload`, `$request->path` and the other 72 names read the value that the getter returned. |

## Test Strategy

- **Models / Actions:** new Unit test `tests/Unit/Models/AbstractAlbumPropertiesTest` (Q-123-02 A) covering S-123-09, S-123-10 and S-123-11 on `Album`, `TagAlbum` and a smart album, written before the hooks.
- **Requests:** new Unit test `tests/Unit/Http/Requests/RequestContractsTest` (extends `AbstractTestCase`). It uses reflection over `app/Contracts/Http/Requests/` to check that every `Has*` contract declares properties and no methods, and that every request implementing one exposes a public property with a compatible type and `protected(set)`. It fails before the change and passes after it. It covers S-123-01 to S-123-05.
- **REST API (v2/v3):** the existing Feature_v2 and Feature_v3 classes for every touched request are run per increment (NFR-123-01); S-123-07 and S-123-08 are covered by the existing Shop, Tag, Face, Renamer, AlbumTracks and statistics tests, and the audit adds a test only where none exists.
- **Artisan commands:** none.
- **Frontend (v7/v8):** none.
- **Docs/Contracts:** no API resource or TypeScript change.

## Interface & Contract Catalogue

### Domain Objects

| ID | Description | Modules |
|----|-------------|---------|
| DO-123-01 | Request contracts `App\Contracts\Http\Requests\Has*` (54 kept; `HasTerms` deleted), now interface properties. | Requests, controllers |
| DO-123-02 | `App\Contracts\Models\AbstractAlbum`: `id`, `title`, `thumb` as interface properties (Q-123-02 A); `photos()`, `public_permissions()` and `get_photos()` stay methods (Q-123-06). | Models, smart albums, actions, resources |
| DO-123-03 | `App\Models\Extensions\BaseAlbum`: virtual hooks `id`, `title` (get/set) and `thumb` (get), `get_photos()`, a hook-free `__sleep()`. The former `App\ModelFunctions\HasAbstractAlbumProperties` trait is deleted (Q-123-07). | Models |

### API Routes / Services

None changed.

### CLI Commands / Flags

None.

### Telemetry Events

None.

### Fixtures & Sample Data

None.

### UI States

None (no UI impact).

## Telemetry & Observability

No change.

## Documentation Deliverables

- `docs/specs/3-reference/coding-conventions.md`: a rule that request values are inline `public protected(set)` properties declared by `Has*` interface properties, and the hook pattern for the `AbstractAlbum` properties on Eloquent albums.
- `app/SmartAlbums/README.md`: `getThumbAttribute()` becomes `computeThumb()` behind the `thumb` hook.
- `docs/specs/4-architecture/knowledge-map.md`: update the mentions of `HasAbstractAlbumTrait`, the `HasDateScrubber` contract and trait, and `HasHeldGrantsTrait`.
- ADR-123-01: interface properties for request and album contracts (first PHP 8.4 property hooks on Eloquent models).
- Roadmap row 123.

## Fixtures & Sample Data

None.

## Spec DSL

```
domain_objects:
  - id: DO-123-01
    name: App\Contracts\Http\Requests\Has*
    shape: "public <type> $<snake_name> { get; }"
    implemented_by: "public protected(set) <type> $<snake_name>"
  - id: DO-123-02
    name: App\Contracts\Models\AbstractAlbum
    properties: [id: string, title: string, thumb: "?Thumb"]
    status: approved (Q-123-02 A)
routes: []
cli_commands: []
telemetry_events: []
fixtures: []
ui_states: []
```

## Appendix

### A.1 Inventory (2026-11-30, `master` at `edb532389`)

- `app/Contracts/Http/Requests/`: 55 `Has*` contracts plus `RequestAttribute` (constants). `HasTerms` has no implementer and no caller.
- None of the contracts is used as a type anywhere in `app/` or `tests/`: controllers type-hint the concrete request class. The contracts only state which values a request exposes.
- `app/Http/Requests/Traits/`: 59 traits (plus `Authorize/`). 53 contain only properties and their getters (50 with one property, 3 with two: `HasDateScrubberTrait`, `HasPublishedAtTrait`, `HasTitleCustomizationTrait`). 6 carry behaviour: `HasBasketTrait`, `HasHeldGrantsTrait`, `HasImportRootTrait`, `HasMapViewportTrait`, `HasVisitorIdTrait`, `ResolvesSizeVariantAssetTrait`.
- 228 `use Has*Trait;` lines in 115 of the 251 request classes.
- Requests that already expose inline `public` properties: `DeleteTagRequest::$tags`, `GetOrderRequest::$order`, `MarkAsPaidOrderRequest::$order`, `MarkAsDeliveredOrderRequest::$order`.
- Requests that implement a contract with a hand-written getter: `FinalizeRequest`, `CancelRequest` (`HasBasket`, backed by a non-null `protected Order $order`) and `GetBasketRequest` (`HasBasket`, backed by `protected ?Order $order = null`: a guest may have no basket). Corrected 2026-11-30 during T-123-10: earlier drafts listed `GetBasketRequest` as non-null.
- Correction from the codemod dry run (2026-11-30): 21 more requests write 26 getters named like a contract getter themselves, each a plain `return $this-><property>;` over their own `private` or `protected` property. Most do not implement the contract: `GetAlbumBucketsRequest::album()`, `BulkScanRequest::album()`, `ScanPhotosRequest::album()`/`photoIds()`, `SetAsCoverRequest::album()`, `FullTreeUpdateRequest::albums()`, `GetSearchV3Request::albumSortingCriterion()`/`photoSortingCriterion()`, `GetSearchV3DetailsRequest::photoIds()`, `GetPhotoAssetRequest::sizeVariant()`, `GetFacePhotoAssetRequest::sizeVariant()`, `photoIds()` on `GetPhotoUrlsRequest`, `GetUploadStatusRequest`, `GetPhotoRatiosRequest`, `GetPhotoDetailsRequest`, `ApproveModerationRequest`, `DeleteModerationRequest` and `DeleteNsfwFindingsByPhotosRequest`, `UploadPhotoRequest::title()`/`description()`, `StorePersonRequest::name()`, `UpdatePersonRequest::name()`, `LoginOptionsRequest::username()`, `UpdateProfileRequest::username()`/`email()`. FR-123-02 covers them.
- No request property name collides with a property of `FormRequest`, `Illuminate\Http\Request` or Symfony's `Request` (checked by reflection).
- `AbstractAlbum` getters: `get_id()` 52 calls, `get_title()` 10, `get_thumb()` 2, `get_photos()` 0 in `app/` (1 in `RatingSmartAlbumsTest`). Implemented by `HasAbstractAlbumProperties` (used by `Album`, `TagAlbum` and `PersonAlbum`) and by `BaseSmartAlbum` (`protected string $id`, `$title`, `?Thumb $thumb`).

### A.2 Probe: interface properties on `FormRequest` (PHP 8.6 runtime, 8.4 syntax)

A trait that declares `public protected(set) ?Child $album = null` satisfies `interface HasChild extends HasAbs { public ?Child $album { get; } }`. Before the property is set, `$request->album` returns `null` (Laravel's `__get()` would have returned the raw `album` input), while `input('album')` still returns the input. An outside write throws "Cannot modify protected(set) property". An uninitialised non-null property throws "must not be accessed before initialization". A virtual `visitor_id` get hook on the request works.

### A.3 Probe: covariance

`interface HasChild extends HasAbs` narrowing `?Base` to `?Child` loads. A class declaring a non-null `Child $album` against `?Child { get; }` loads. PHPStan (project config) reports no error on either.

### A.4 Probe: generics

With `@template T of AbstractAlbum` on the interface and `/** @var Collection<int,T> */ public Collection $albums { get; }`, PHPStan infers `Collection<int,Album>` through the contract (`@param HasAlbumsP<Album>`), through a trait (`@use …<Album>`) and through an inline property. It also reports an assignment of `Collection<int,int>`.

### A.5 Bare `$request->x` reads in controllers (audit, 2026-11-30)

22 reads in 7 controllers (`AlbumTracksController`, `TagController`, `RenamerController`, `FaceController`, `Shop/BasketController`, `Shop/CheckoutController`, `Shop/OrderController`); none in `tests/`. Each one reads a `public` property that the request declares itself (`RenameAlbumTrackRequest::$name`, `DeleteTagRequest::$tags`, `Create/UpdateRenamerRuleRequest::$order`, `BatchFaceRequest::$photo_ids`, `AddPhotoToBasketRequest::$photo` and `$size_variant`, `AddAlbumToBasketRequest::$album` and `$size_variant`, `AddPrintItemRequest::$photo`, `AddPixelItemRequest::$photo`, `CreateSessionRequest::$email`, `OfflineRequest::$email`, `GetOrderRequest::$order`, `MarkAsPaidOrderRequest::$order`, `MarkAsDeliveredOrderRequest::$order`). None reads a trait property through `__get()`, so FR-123-09 needs no code change.

### A.6 Probe: hooked properties on an Eloquent model

`public string $id { get => $this->getAttribute('id'); set(string $v) { $this->setAttribute('id', $v); } }` (same for `title`), with `thumb` read through `getRelationValue()`. `fill()`, `toArray()`, `getDirty()`, `getKey()`, `newFromBuilder()`, `replicate()`, `serialize()` and `offsetGet()` behave as before. Other attributes still go through `__get()`. A write to a get-only hook throws "Cannot write to get-only virtual property". On a fresh model, reading `id` throws `TypeError` (return value must be of type string, null returned). The probe used a plain model. On the album models, T-123-11 found three Laravel paths that read the hooks on albums that are not saved, or during serialisation (Q-123-06): `BelongsTo` constraints while a fresh album resolves `base_class`, `Model::__sleep()` (via `get_object_vars()`, including the `thumb` relation), and Mockery mocks of the abstract `BaseAlbum`. FR-123-07 and FR-123-11 record the fixes.

### A.7 Request getters no contract declares (Q-123-04, 2026-11-30)

Inventory by `GETTER_RE` (the codemod's trivial-getter pattern) over `app/Http/Requests`: 90 getters, 74 names, 54 request classes, none in the remaining behaviour traits. No name maps to two different properties. 117 `$request->x()` calls in `app/` and `tests/`, none on `$this` inside requests. Calls on other receivers (148) are on non-request objects or unrelated methods with the same name; PHPStan reports any that targets a request. 27 getters already share their property's name (`page()` → `$page`); the others differ (`mayUpload()` → `$may_upload`, `senderName()` → `$name`, `getCss()` → `$css`).

- Framework method: `CleaningRequest::path()` overrides `Illuminate\Http\Request::path()`. The rewrite skips `path` and edits `Admin\Maintenance\Cleaning` by hand. `Helpers.php` calls Laravel's `path()` on a plain `Request` and keeps it.
- `SetAlbumTrackRequest::$file` is already `public`, so the conversion tightens it to `protected(set)`. `AlbumController::setTrack()` already reads `$request->file`, and `uploadedFile()` has no caller.
- No getter is declared by an interface or overrides a parent request. No property is `readonly` or declared outside its request class.
- Bare reads (FR-123-09): none of the bare `$request->x` reads of these 74 names targets one of the 54 classes. They all hit requests that already declare the property `public` (spec A.5). So no read changes from Laravel's `__get()` input lookup to the property.

