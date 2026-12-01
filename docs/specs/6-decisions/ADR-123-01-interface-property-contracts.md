# ADR-123-01: Interface properties for request and album contracts

- **Status:** Accepted
- **Date:** 2026-11-30
- **Related features/specs:** Feature 123 (docs/specs/4-architecture/features/123-property-contracts/spec.md)
- **Related open questions:** Q-123-01, Q-123-02

## Context

Lychee targets PHP 8.4 but used none of its property features. Request classes exposed validated values through 55 single-method contracts (`app/Contracts/Http/Requests/Has*`) implemented by 59 traits, 53 of which held only a `protected` property and its getter. `AbstractAlbum` had the same shape (`get_id()`, `get_title()`, `get_thumb()`, `get_photos()`), because an interface cannot rely on Eloquent's magic `__get()`.

PHP 8.4 lets an interface declare a get-only property (`public ?Album $album { get; }`). A class satisfies it with an asymmetric-visibility property (`public protected(set)`) or a property hook. Get-only interface properties are covariant, so `HasAlbum` can narrow the `?AbstractAlbum` of `HasAbstractAlbum` to `?Album`, and a request can narrow further (for example non-null). PHPStan 2.2.13 and php-cs-fixer 3.95.32 support all of this (spec Appendix A).

## Decision

1. **Request contracts declare interface properties.** Each `Has*` contract declares `public <type> $<snake_name> { get; }`. Property names are the former backing-field names (FR-123-03).
2. **Requests declare the properties inline** as `public protected(set) <type> $<snake_name>` in the class that sets them. The 53 pure-getter traits are deleted. Traits that carry behaviour (`HasBasketTrait`, `HasMapViewportTrait`, `HasVisitorIdTrait`, …) keep declaring the property they set. `HasVisitorIdTrait` keeps its `visitorId()` method, because three controllers use it too (Q-123-05, decided 2026-11-30 during T-123-10).
3. **`AbstractAlbum` declares `id`, `title` and `thumb` as interface properties**; `get_photos()` stays (Q-123-06).
   - Eloquent albums get them from their abstract parent `BaseAlbum` as virtual hooks over Eloquent's attribute API (in the class, not a trait: PHP 8.4 cannot compose a trait's hooked property with the interface's, Q-123-07): `get => $this->getAttribute('id')` and `set(string $value) { $this->setAttribute('id', $value); }`, the same for `title`, and a get-only `thumb` that reads `getAttribute('thumb')`. Every other attribute keeps using `__get()`. Amended 2026-11-30 (Q-123-06 D): the `id` and `title` getters return `''` while the album is not saved and throw `FailedModelAssumptionException` for a saved album without a value, and the trait overrides `__sleep()` so serialisation never runs the hooks.
   - `BaseSmartAlbum` declares `id` and `title` as `public protected(set)`, and `thumb` as a backed `public protected(set) ?Thumb` whose get hook caches `computeThumb()`.
4. **No getter is kept as an alias** (greenfield stance).

## Consequences

### Positive
- 53 trait files and every getter method in the request contracts go away; a request shows the values it exposes in its own body.
- PHP itself enforces the contracts. Writes from outside a request are rejected by PHP (`Error`) and by PHPStan (`assign.propertyProtectedSet`).
- `$album->id`, `->title` and `->thumb` read the same for Eloquent and smart albums.
- A request can narrow a type its validation guarantees, checked against the contract.

### Negative
- Property hooks on Eloquent models are a new pattern. They bypass `__get()` and `__set()` for three names, so any future override of those magic methods does not apply to `id`, `title` and `thumb`.
- Laravel reads model properties generically: `BelongsTo` reads the foreign key, and `Model::__sleep()` reads every property through `get_object_vars()`. Hooks are therefore checked (an unsaved album reads `''`, FR-123-11), and `BaseAlbum` overrides `__sleep()` with a list built from the backing store. That override mirrors Laravel's own (its cache resets), so a Laravel upgrade that changes `Model::__sleep()` must be mirrored; `AbstractAlbumPropertiesTest::testSerializeDoesNotRunTheHooks` fails if it is not.
- Mockery cannot mock an interface or abstract class whose contract declares properties: tests mock a concrete album or use PHPUnit's `createStub()` with `PropertyHook::get()`.
- A public property hides Laravel's `__get()` input lookup for that name: `$request->title` returns the processed value, not the raw input (FR-123-09).
- Types and collection docblocks are repeated in each request rather than written once in a trait.

## Alternatives Considered

- **Q-123-01 B: keep one-property traits.** Smallest diff, but leaves 53 single-line traits and prevents per-request narrowing.
- **Q-123-01 C: delete contracts and traits.** Removes the most code (the contracts are not used as types today), but nothing would keep names and types consistent across requests.
- **Q-123-02 B: `@property-read` on `AbstractAlbum`.** No runtime change on models, but enforced by PHPStan only.
- **Q-123-02 C: keep the `get_*()` methods.** No risk, but albums and requests would follow different conventions.

## Security / Privacy Impact

None. Validation, authorization and the values exposed to controllers do not change. Asymmetric visibility makes it impossible for a controller to overwrite a validated value by accident.

## Operational Impact

None at runtime. Hooks cost about the same as `__get()`. Contributors need PHP 8.4 syntax support in their tools; the project already requires PHP 8.4.

## Links

- Related spec sections: `docs/specs/4-architecture/features/123-property-contracts/spec.md#functional-requirements` (FR-123-01 to FR-123-11)
- Related ADRs: none
- Related issues / PRs: none yet
