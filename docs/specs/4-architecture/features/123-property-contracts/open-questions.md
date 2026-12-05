# Open Questions – Feature 123

Open questions for [Feature 123](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-123-01~~ | 123 | High | Where request values live once contracts declare properties: inline `public protected(set)` property per request, 53 traits deleted (A); one-property traits kept (B); contracts and traits both deleted (C) | Resolved (A, owner 2026-11-30, spec G2, FR-123-02, ADR-123-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-123-02~~ | 123 | High | `AbstractAlbum` `get_id()`/`get_title()`/`get_thumb()`: interface properties with hooks on Eloquent albums (A); `@property-read` on the interface, PHPStan only (B); keep the methods, drop only `get_photos()` (C) | Resolved (A, owner 2026-11-30, spec G3, FR-123-07, FR-123-11, ADR-123-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-123-03~~ | 123 | Medium | Approve deleting the 53 pure-getter traits and `HasTerms.php` at the exact paths listed in plan.md "Files to delete": approve all (A); approve, but delete only at the end in one increment (B); keep the files for now (C) | Resolved (A, owner 2026-11-30, plan "Files to delete") | 2026-11-30 | 2026-11-30 |
| ~~Q-123-04~~ | 123 | Medium | Request getters that no contract declares (90 trivial getters, 74 names, 54 requests, 117 call sites): convert them in Feature 123 as an extra increment (A); separate feature after 123 (B); keep them as methods (C) | Resolved (A, owner 2026-11-30, spec G6, FR-123-12, S-123-12, A.7) | 2026-11-30 | 2026-11-30 |
| ~~Q-123-05~~ | 123 | Medium | `HasVisitorIdTrait` is also used by 3 controllers (plus an unused `use` in `AlbumController`), so the spec's hook on the request's own `ip()` cannot serve them: one hook on the current request (`request()`) for requests and controllers (A); hook on `$this` in requests, controllers compute the id through a shared static helper (B); hook on `$this` in requests, controllers keep a `visitorId()` method (C) | Resolved (owner 2026-11-30: none of the options; `HasVisitorIdTrait` and `HasVisitorId` keep `visitorId()`, spec FR-123-01, FR-123-06, S-123-07, ADR-123-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-123-06~~ | 123 | High | The `id`/`title` hooks on Eloquent albums throw where Laravel reads an unset album: `BelongsTo` building `base_class()` on a fresh album, and `Model::__sleep()` (its `get_object_vars()` runs the hooks) on the blank album a `BelongsToMany` pivot keeps. A check in the getter (`''` while unsaved, throw when saved) plus a hook-free `__sleep()` (D, recommended); a constraint-free `base_class()` for fresh albums plus the hook-free `__sleep()` (A); `@property-read` on the interface, which PHPStan ignores (B, not viable); keep `get_id()`/`get_title()`/`get_thumb()` (C). `get_photos()` stays in every option | Resolved (D, owner 2026-11-30, spec G4, FR-123-07, FR-123-11, S-123-10, S-123-11, ADR-123-01) | 2026-11-30 | 2026-11-30 |
| ~~Q-123-07~~ | 123 | Medium | `HasAbstractAlbumProperties` breaks on PHP 8.4 (CI): a trait's hooked property cannot compose with the same interface property. Its members moved into `BaseAlbum`. Approve deleting `app/ModelFunctions/HasAbstractAlbumProperties.php`, now unused, which PHPStan reports (A); keep the trait for the methods only, with `BaseAlbum` using it (B) | Resolved (A, owner 2026-11-30, spec FR-123-07, DO-123-03, ADR-123-01) | 2026-11-30 | 2026-11-30 |

## Question Details

### ~~Q-123-01~~ — Where request values live once contracts declare properties

**Context.** 53 of the 59 traits in `app/Http/Requests/Traits/` contain only a `protected` property and its getter. With PHP 8.4 the contract can declare the property itself (`public ?Album $album { get; }`), so the getter is no longer needed. What remains is the property declaration. The 55 contracts are never used as a type anywhere in `app/` or `tests/` (controllers type-hint the concrete request), so today they only state which values a request exposes. Four requests already declare inline `public` properties (`DeleteTagRequest::$tags`, `GetOrderRequest::$order`, `MarkAsPaidOrderRequest::$order`, `MarkAsDeliveredOrderRequest::$order`). 228 `use Has*Trait;` lines in 115 request classes are affected.

**Option A (recommended): contracts become interface properties; the 53 pure-getter traits are deleted; each request declares `public protected(set) <type> $<name>` inline.**
- Pros: no indirection; the property is visible in the request that sets it. A request can narrow the type where validation guarantees it (`Album $album` instead of `?Album`, `Order $basket` in `FinalizeRequest`), and PHP checks the narrowing against the contract. Deletes 53 files. Follows the existing inline pattern.
- Cons: the type, and for collections the `@var Collection<int,Album>` docblock, is repeated in each request (about 228 declarations instead of 53). This is partly offset because generic traits already need `@use HasAlbumsTrait<Album>` in each request.

**Option B: keep the 53 traits, each reduced to one property declaration (`public protected(set) ?Album $album = null;`).**
- Pros: smallest diff in the request classes (the `use` lines stay); type and docblock written once.
- Cons: 53 single-line traits remain as indirection; no per-request narrowing (a class cannot redeclare a property a trait already declared with another type).

**Option C: delete both the contracts and the traits; each request declares its own public property.**
- Pros: removes the most code (54 contracts and 53 traits). Nothing uses the contracts as types today.
- Cons: nothing enforces a consistent name and type across requests (for example `album` always `?AbstractAlbum` or narrower). Generic code typed on a contract (a middleware or a test helper) would no longer be possible. Goes against the intent stated on 2026-11-30 ("define the contracts with property getters").

Owner selected A on 2026-11-30. Normative outcome: spec G2, FR-123-02, ADR-123-01.

### ~~Q-123-02~~ — `AbstractAlbum`: `get_id()`, `get_title()`, `get_thumb()`

**Context.** `AbstractAlbum` is implemented by the Eloquent albums (`Album`, `TagAlbum`, `PersonAlbum`, through `HasAbstractAlbumProperties`) and by `BaseSmartAlbum`. The getters exist because the interface cannot rely on Eloquent's magic `__get()`. PHP 8.4 lets the interface declare `public string $id { get; }`. Eloquent models can then satisfy it only with a declared property, which means a hook that calls `getAttribute()`, because a plain property would shadow the attribute. Calls: `get_id()` 52, `get_title()` 10, `get_thumb()` 2 in `app/`. `get_photos()` has no caller in `app/` (1 in `RatingSmartAlbumsTest`).

**Option A (recommended): interface properties `id`, `title`, `thumb`.** `HasAbstractAlbumProperties` declares `public string $id { get => $this->getAttribute('id'); set(string $v) { $this->setAttribute('id', $v); } }`, the same for `title`, and a get-only `?Thumb $thumb` that calls `getAttribute('thumb')` (a relation on `Album`, an accessor on `TagAlbum`). `BaseSmartAlbum` uses `public protected(set)` for `id` and `title` and a get hook that caches its lazy `thumb`. `get_photos()` leaves the interface; `BaseSmartAlbum` keeps the method for its test.
- Pros: the engine enforces the contract; `$album->id` reads the same for every album kind; 64 calls simplified. The probe (spec Appendix A.6) shows `fill()`, `toArray()`, dirty tracking, `replicate()`, `newFromBuilder()`, `serialize()` and `ArrayAccess` unchanged.
- Cons: the first property hooks on Eloquent models in the codebase, a new pattern to document (ADR-123-01). The hook's native type is enforced, so reading `id` or `title` on an album where they were never set (including `isset()` and `??`) throws `TypeError` instead of returning `null`. Such reads must be found before the hooks land (S-123-10).

**Option B: `@property-read string $id`, `$title`, `?Thumb $thumb` on the interface; `BaseSmartAlbum` exposes them as `public protected(set)`; Eloquent models unchanged.**
- Pros: no runtime change on Eloquent models; `$album->id` works for every album kind.
- Cons: enforced by PHPStan only, not by PHP. Whether PHPStan honours `@property-read` declared on an interface still has to be verified. Does not use the PHP 8.4 feature this work is meant to adopt.

**Option C: keep `get_id()`, `get_title()`, `get_thumb()`; remove only the unused `get_photos()`.**
- Pros: no risk.
- Cons: the inconsistency the owner pointed out remains (`get_id()` on albums, properties on requests).

Owner selected A on 2026-11-30. Normative outcome: spec G3, FR-123-07, FR-123-11, ADR-123-01.

### ~~Q-123-03~~ — Approve the file deletions

**Context.** AGENTS.md forbids deleting files unless the owner approves the exact paths in the session. Q-123-01 A deletes the 53 pure-getter traits, and FR-123-10 deletes `app/Contracts/Http/Requests/HasTerms.php`. The exact paths are listed in [plan.md](plan.md#files-to-delete-q-123-03-pending-owner-approval). PHPStan does not report traits that no class uses (checked 2026-11-30), so leftover traits would not break the build; `RequestContractsTest` (c) is what fails while they remain.

**Option A (recommended): approve all 54 paths; each family increment deletes its own traits.**
- Pros: each increment leaves no dead file behind, and each commit removes what it replaces.
- Cons: none beyond the deletion itself (the files are tracked in git).

**Option B: approve, but delete everything in one final increment.**
- Pros: one deletion commit to review.
- Cons: about 50 dead trait files sit in the tree between increments; `RequestContractsTest` stays red one increment longer.

**Option C: keep the files for now.**
- Pros: nothing deleted.
- Cons: blocks G2; `RequestContractsTest` (c) cannot pass.

Owner selected A on 2026-11-30: all 54 paths approved; each family increment (I4–I8) deletes its own traits, and I9 deletes `HasTerms.php`. Recorded in [plan.md](plan.md#files-to-delete-q-123-03-approved).

### ~~Q-123-04~~ — Request getters that no contract declares

**Context.** Found on 2026-11-30 while sizing follow-ups. Besides the contract getters (FR-123-02, including the 26 hand-written ones of spec A.1), requests hold 90 trivial getters (`public function x(): T { return $this->y; }`) under 74 names that no contract declares, in 54 request classes. Examples: `mayUpload()`, `mayShare()`, `mayEdit()`, `uploadTrustLevel()` and `serverPath()` on `AddUserRequest` and `SetUserSettingsRequest`, `senderName()`/`senderEmail()`/`senderMessage()` on `StoreContactMessageRequest`, `photoId()`, `userId()`, `page()`, `force()`. They have 117 `$request->x()` call sites in `app/` and `tests/`, and about 20 `shouldReceive()` stubs in 4 test files (`AuthControllerTest`, `SecurePathControllerTest`, `DeleteFaceEmbeddingsJobTest`, `PaypalGatewayTest`), some of them on non-request mocks. None of the 74 property names collides with a property of `FormRequest` or `BaseApiRequest` (checked by reflection). When Feature 123 is done as specified, contract values are properties and these values are still getters.

**Option A (recommended): convert them in Feature 123, as an extra increment after I8 (before I9).**
- Pros: one convention for every value a request exposes. The codemod already converts hand-written getters; it only needs the name map built per class instead of per contract. `RequestContractsTest` can then also check that no request keeps a trivial getter.
- Cons: about one more increment (60–90 minutes) and 54 more files in the feature's pull request; the stubs need a look by hand.

**Option B: a separate feature after Feature 123 is merged.**
- Pros: Feature 123's pull request stays limited to the contracts.
- Cons: the two conventions coexist until then, and the same request files are edited twice.

**Option C: keep them as methods.**
- Pros: no further change.
- Cons: the mixed convention stays: `$request->album` next to `$request->mayUpload()`.

Owner selected A on 2026-11-30. Normative outcome: spec G6, FR-123-12, S-123-12, Appendix A.7; plan I12; tasks T-123-13 and T-123-14.

### ~~Q-123-05~~ — `visitor_id` for the controllers that use `HasVisitorIdTrait`

**Context.** Found on 2026-11-30 while preparing T-123-10. FR-123-06 turns `HasVisitorIdTrait::visitorId()` into `public string $visitor_id { get => … }`, "a get hook that hashes the request's own `ip()` and `userAgent()`". The trait is used by one request (`PhotoMetricsRequest`, `HasVisitorId`) and also by three controllers: `ZipController` (4 calls), `VueController` (2) and `AlbumHeadController` (1). `AlbumController` uses it with no call. That is why the trait reads `request()` and not `$this`: a controller has no `ip()`. The id is `hash('xxh64', ip . user agent)`, cached in a `?string` property; the metrics events (`AlbumDownload`, `PhotoDownload`, `PhotoShared`, `AlbumShared`, `AlbumVisit`, `PhotoVisit`, `PhotoFavourite`) store it.

**Option A (recommended): one get hook on the current request, shared by requests and controllers.** The trait declares `public string $visitor_id { get => hash('xxh64', request()->ip() . request()->userAgent()); }` (virtual, no cache). The request reads `$request->visitor_id`, the controllers `$this->visitor_id`. `AlbumController` drops its unused `use`. FR-123-06 says "the current request" instead of "the request's own".
- Pros: one definition of the id. Same values as today: a form request is built from the current request, so `request()` and `$this` give the same IP and user agent. Smallest change.
- Cons: the three controllers gain a public virtual property. A trait in `Http/Requests/Traits` stays in use by controllers, as it is today.

**Option B: the hook reads `$this` in requests. Controllers compute the id through a static helper that the hook also calls (for example `VisitorId::of(Request $request): string`).**
- Pros: matches FR-123-06 as written. Controllers no longer use a request trait.
- Cons: one more class. 7 controller call sites change to `VisitorId::of(request())` or `VisitorId::of($request)`.

**Option C: the hook reads `$this` in requests. Controllers keep a `visitorId()` method from a controller-side trait.**
- Pros: no public property on controllers.
- Cons: two names and two copies of the hash expression for one value. They can drift apart, and metrics would then count one visitor twice.

Owner answered on 2026-11-30: "This one stays as a trait and not a property hook." None of the options: `HasVisitorIdTrait` keeps `visitorId()` and the `HasVisitorId` contract keeps the method, the one contract `RequestContractsTest` exempts by name. Normative outcome: spec FR-123-01, FR-123-06, S-123-07, ADR-123-01 decision 2.

### ~~Q-123-06~~ — Eloquent internals that read an unset `id` through the hook

**Context.** Found on 2026-11-30 while implementing T-123-11. ADR-123-01 rests on probe A.6, which used a plain model. Two Laravel paths read `id` on an album where it is not set, and the hook's `string` type then throws a `TypeError` where the magic getter returned `null`:

1. Creating an album. `fill()` and `setAttribute()` in `ForwardsToParentImplementation` build the `base_class` relation of a fresh album to get its related class. Constructing `belongsTo(BaseAlbumImpl::class, 'id', 'id')` adds constraints, and `BelongsTo::getForeignKeyFrom()` reads `$album->id`. Every `new Album()` followed by an attribute write fails, including `Create::create()` and every album factory.
2. Serialising a photo with its albums loaded. A `BelongsToMany` pivot keeps a blank `new Album()` as `pivotRelated`. `Model::__sleep()` calls `get_object_vars()`, which runs every get hook, before Laravel drops the hooked properties from the list. The shared test fixtures `serialize()` such photos, so almost every Feature test fails. `serialize(new Album())` fails the same way. Production code does not `serialize()` models today: queued jobs go through `SerializesModels`, and the caches hold DTOs.

No other read was found: PHPStan is clean, and the broad test run is pending.

Owner remark (2026-11-30): `get_photos()` stays on the interface, in `HasAbstractAlbumProperties` and in `BaseSmartAlbum`, whichever option is chosen. It is behaviour (smart albums paginate), not a plain getter. Removing `get_id()`, `get_title()` and `get_thumb()` needs either an interface property (A, hooks on Eloquent albums, because PHP does not accept `__get()` as an implementation) or the methods (C).

Further findings (2026-11-30, while the owner asked about nullable types and a check in the getter):
- `Model::__sleep()` also runs the `thumb` hook through `get_object_vars()`. On an `Album`, that lazy-loads the thumb relation with a query on every serialisation, and the query fails on a blank album. So a hook-free `__sleep()` is needed whatever `id` and `title` do.
- Nullable `?string $id` and `$title` on the interface and the hooks: PHPStan level 4 stays clean, level 8 reports 42 more errors in 30 files (`argument.type`, `assign.propertyType`, `return.type`: `$album->id` and `->title` passed where `string` is expected).

**Option D (owner suggestion, recommended): a check in the getter, plus the hook-free `__sleep()`.** The `id` and `title` hooks return `''` for an album that is not saved yet (`!$this->exists`), and throw `FailedModelAssumptionException` for a saved album without a value. `ForwardsToParentImplementation` is unchanged. `UnlockWithPasswordTest` mocks `Album` instead of the abstract `BaseAlbum`, because Mockery cannot mock an abstract class whose interface declares properties.
- Pros: the type stays `string` everywhere. It covers any framework read of `id` on an unsaved album, not only the `base_class` one. Prototype green on the targeted classes (77 tests), PHPStan clean.
- Cons: an unsaved album reads `''` instead of throwing (S-123-10 changes), so a read before `save()` goes unnoticed, as it did with the magic getter's `null`. The `__sleep()` override still mirrors Laravel internals.

**Option A: keep the hooks and fix the two paths.**
- `ForwardsToParentImplementation` builds the fresh album's `base_class()` inside `Relation::noConstraints()`, since only `getRelated()` is needed there.
- `HasAbstractAlbumProperties::__sleep()` returns the same list as `Model::__sleep()`, built from an `(array)` cast. The cast never calls a hook and has no entry for a virtual property. It repeats Laravel's four cache resets (`mergeAttributesFromCachedCasts()`, `classCastCache`, `attributeCastCache`, the two `relationAutoload*` fields).
- New test `testSerializeDoesNotRunTheHooks`: a fresh album, and a photo with its albums loaded, round-trip through `serialize()`.
- Pros: G3 stays engine-enforced, as decided in Q-123-02. Both fixes are small and covered by tests. Laravel 13 already intends to drop hooked properties in `__sleep()`, and only the order of its calls is the problem.
- Cons: the `__sleep()` override mirrors framework internals, so a Laravel upgrade that changes `Model::__sleep()` must be mirrored (the new test fails if it is not). Other framework code that reads `$model->id` on a blank album would surface the same way.

**Option B: `@property-read string $id`, `$title`, `?Thumb $thumb` on the `AbstractAlbum` interface (Q-123-02 B). Eloquent albums keep their magic attributes. Smart albums keep `public protected(set)` and the `thumb` hook. The `get_*()` methods go.**
- Pros: no hooks on Eloquent models, so no framework interaction. Call sites read `$album->id` all the same.
- Cons: not viable. Checked 2026-11-30 with the project's PHPStan configuration: PHPStan does not read `@property-read` from an interface. Every `$album->id` on an `AbstractAlbum` reports `property.notFound`, about 60 call sites. Reverses Q-123-02 A, ADR-123-01 and FR-123-07.

**Option C: keep `get_id()`, `get_title()`, `get_thumb()`. Remove only `get_photos()` (Q-123-02 C).**
- Pros: no risk.
- Cons: the inconsistency the owner raised remains. Reverses Q-123-02 A and discards the T-123-11 work.

Owner selected D on 2026-11-30, after asking about bypassing Eloquent creation, raw DB inserts and nullable types (answers above). Normative outcome: spec G4, FR-123-07, FR-123-11, S-123-10, S-123-11, Appendix A.6, ADR-123-01 decision 3 and consequences.

### ~~Q-123-07~~ — Delete `HasAbstractAlbumProperties` after the PHP 8.4 fix

**Context.** Found on 2026-11-30, after T-123-11 was committed. The local `php` is 8.6; CI (`CICD.yml`) and the composer platform (8.4.24) use PHP 8.4. On `php8.4`, loading `Album`, `TagAlbum` or `PersonAlbum` is a fatal error: "AbstractAlbum and HasAbstractAlbumProperties define the same hooked property ($id) in the composition of App\Models\Album. Conflict resolution between hooked properties is currently not supported." PHP 8.4 cannot compose a trait's hooked property with an interface's; 8.6 can. Every test had run on 8.6. A hooked property declared in a class works on 8.4. The hooks, `get_photos()`, `__sleep()` and the unsaved check therefore moved into the abstract `BaseAlbum`, which the three albums extend and which implements `AbstractAlbum`. All 451 classes under `app/Http/Requests`, `app/Models`, `app/SmartAlbums`, `app/Contracts` and `app/ModelFunctions` now load on `php8.4`, and the targeted tests pass there (77). The trait is now unused, and `make phpstan` reports it (`trait.unused`).

**Option A (recommended): approve deleting `app/ModelFunctions/HasAbstractAlbumProperties.php`.**
- Pros: the members live in one class, next to the `BaseAlbum` relations they rely on. PHPStan clean.
- Cons: one more deletion.

**Option B: keep the trait for the three methods (`get_photos()`, `__sleep()`, `unsavedAlbumValue()`), used by `BaseAlbum`; the hooked properties stay in `BaseAlbum`.**
- Pros: no deletion.
- Cons: the trait's name no longer matches its content, and the hooks call a private method defined in another file.

Owner selected A on 2026-11-30: `app/ModelFunctions/HasAbstractAlbumProperties.php` deleted. Normative outcome: spec FR-123-07, S-123-11, DO-123-03, ADR-123-01 decision 3 and consequences.
