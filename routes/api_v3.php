<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\ReadOnlyStartSession;
use App\Http\Middleware\ResolveVerify;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| API v3 Routes
|--------------------------------------------------------------------------
|
| Greenfield `/api/v3/...` surface. Coexists with v2; nothing here mutates
| or supersedes routes/api_v2.php.
|
*/

// Binary passthrough endpoint: the client's Accept/Content-Type headers are
// not expected to negotiate JSON, so the `api` group's JSON content-type
// enforcement (which every v2 JSON endpoint relies on) does not apply here.
// `json_errors` still forces every *error* response (404/401/403/422) to
// render as Lychee's standard JSON error body, independent of
// what the client actually sent as its Accept header.
// A gallery page issues one request per thumbnail: the session is read
// (authenticated user, unlocked albums) but never written back, and no
// cookie (session, XSRF-TOKEN) is issued. GET only, so no CSRF check.
// No SE verification runs (ADR-102-02).
Route::get('/Asset/{album_id}/{photo_id}/{size_variant}', [Gallery\PhotoAssetController::class, 'show'])
	->withoutMiddleware([
		'accept_content_type:json',
		'content_type:json',
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ShareErrorsFromSession::class,
		VerifyCsrfToken::class,
		ResolveVerify::class,
	])
	->middleware(['json_errors', ReadOnlyStartSession::class]);

// Struct-of-Arrays JSON collection endpoint (ADR-0009).
Route::get('/Albums', [Gallery\AlbumListController::class, 'index']);

// Unpaginated Struct-of-Arrays listing for the Flow feed (Feature 068,
// API-068-01) - each album is its own "bucket equivalent," loaded
// whole-scope in one request; per-card photo previews are fetched
// separately via the existing `/Albums/{album_id}/Photos?limit=N` route
// below. v8 uses it, v7 keeps the v2 `GET /Flow` route (routes/api_v2.php);
// gated by `features.v8` (Feature 109).
Route::get('/Flow', [Gallery\FlowListController::class, 'index']);

// Flat Struct-of-Arrays listing of album access permissions for the bulk-share page.
Route::get('/Albums::accessPermissions', [Gallery\AlbumAccessPermissionListController::class, 'index']);

// Album virtual-scroll backend, gated by `features.v8` at each
// request's FormRequest::authorize() (Feature 109). Literal segments (`root`, `smart`,
// `persons`, `tags`, `pinned`) are registered ahead of this `{album_id}`
// family so Laravel never matches the wildcard first.
Route::get('/Albums/root', [Gallery\AlbumListing\AlbumRootController::class, 'index']);
Route::get('/Albums/root/buckets', [Gallery\AlbumListing\AlbumRootController::class, 'buckets']);
Route::get('/Albums/root/rights', [Gallery\AlbumListing\AlbumRootController::class, 'rights']);
Route::get('/Albums/root/config', [Gallery\AlbumListing\AlbumRootController::class, 'config'])->middleware(['login_required:root', 'cache_control']);
Route::get('/Albums/smart', [Gallery\AlbumListing\AlbumSmartController::class, 'smart']);
Route::get('/Albums/persons', [Gallery\AlbumListing\AlbumPersonController::class, 'persons']);
Route::get('/Albums/tags', [Gallery\AlbumListing\AlbumTagController::class, 'tags']);
Route::get('/Albums/tags/rights', [Gallery\AlbumListing\AlbumTagController::class, 'tagsRights']);
Route::get('/Albums/pinned', [Gallery\AlbumListing\AlbumPinnedController::class, 'pinned']);

Route::get('/Albums/{album_id}', [Gallery\AlbumListing\AlbumChildrenController::class, 'index']);
Route::get('/Albums/{album_id}/buckets', [Gallery\AlbumListing\AlbumChildrenController::class, 'buckets']);
Route::get('/Albums/{album_id}/rights', [Gallery\AlbumListing\AlbumChildrenController::class, 'rights']);

// Photo virtual-scroll backend, same gating mechanism as the album family
// above. Distinct literal-segment routes from
// `/Albums/{album_id}/buckets`/`/rights` above — Laravel disambiguates
// same-position literal segments, no collision.
Route::get('/Albums/{album_id}/Photos', [Gallery\AlbumListing\PhotoChildrenController::class, 'index']);
Route::get('/Albums/{album_id}/Photos/buckets', [Gallery\AlbumListing\PhotoChildrenController::class, 'buckets']);
Route::get('/Albums/{album_id}/Photos/details', [Gallery\AlbumListing\PhotoChildrenController::class, 'details']);
// Direct tile URLs for the photos about to be rendered (Feature 102, ADR-102-01).
Route::get('/Albums/{album_id}/Photos/urls', [Gallery\AlbumListing\PhotoChildrenController::class, 'urls']);
// Placeholders of the album's photos, loaded ahead of the tiles (Feature 124, ADR-124-01).
Route::get('/Albums/{album_id}/Photos/placeholders', [Gallery\AlbumListing\PhotoChildrenController::class, 'placeholders']);
// EXIF counts of the album's direct photos for the statistics drawer (Feature 122, ADR-122-01).
Route::get('/Albums/{album_id}/Photos/statistics', [Gallery\AlbumListing\PhotoChildrenController::class, 'statistics'])->middleware(['support:se']);
// Comments of a regular album, or of one of its photos (Feature 133, FR-133-07). Pro.
Route::get('/Albums/{album_id}/comments', [Gallery\AlbumCommentController::class, 'index'])->middleware(['support:pro']);
// Every stored comment, for the admins' Moderation page (Feature 133, FR-133-12, D20). Pro.
Route::get('/Comments', [Admin\CommentModerationController::class, 'index'])->middleware(['support:pro']);
// Content Credentials (C2PA) of a photo of the album, for the v8 photo view (Feature 138, FR-138-11). Every edition.
Route::get('/Albums/{album_id}/{photo_id}/c2pa', [Gallery\C2paController::class, 'show']);
// Lightroom develop edit of a photo of the album, for the v8 drawer (Feature 132, FR-132-10).
// Four segments ending in `lightroom`: no collision with the `/Photos/<literal>` routes above.
Route::get('/Albums/{album_id}/{photo_id}/lightroom', [Gallery\LightroomController::class, 'show'])->middleware(['support:se']);
// The same edit as a Lightroom preset file (Feature 132, FR-132-11): not JSON,
// and no Accept check: one representation, served to wildcard and RDF/XML clients alike.
Route::get('/Albums/{album_id}/{photo_id}/preset', [Gallery\LightroomController::class, 'preset'])
	->withoutMiddleware(['content_type:json', 'accept_content_type:json'])
	->middleware(['support:se']);

// Search's Struct-of-Arrays API (Feature 069), coexisting with the v2
// `/Search` route (routes/api_v2.php), gated by `features.v8` — v7 and
// `SpotlightSearch.vue` keep using v2. A dedicated family rather than a pseudo-album on the `/Albums/...`
// routes (Q-069-01): search is not an album scope, and its result has an album
// half as well as a photo half. Literal `/Photos/details` and `/albums/rights`
// segments are registered before their parents, as elsewhere in this file.
// Deliberately no `/Search/Photos/buckets` — search is the one photo tier with
// no bucket level (spec.md NG1, ADR-0010).
Route::get('/Search/Photos', [Gallery\SearchListingController::class, 'photos']);
Route::get('/Search/Photos/details', [Gallery\SearchListingController::class, 'details']);
Route::get('/Search/albums', [Gallery\SearchListingController::class, 'albums']);
Route::get('/Search/albums/rights', [Gallery\SearchListingController::class, 'albumRights']);

// Map's bucket-tiered API (Feature 067), coexisting with the v2 `/Map` route
// (routes/api_v2.php), gated by `features.v8`.
Route::get('/Map/buckets', [Gallery\MapListingController::class, 'buckets']);
Route::get('/Map/Photos', [Gallery\MapListingController::class, 'photos']);
Route::get('/Map/tracks', [Gallery\MapListingController::class, 'tracks']);
// Album map header points (Feature 086), not behind the `features.v8` gate.
Route::get('/Map/album', [Gallery\MapListingController::class, 'album']);

// Live metrics feed (Feature 079), coexisting with the v2 `/Metrics` route
// (routes/api_v2.php), gated by `features.v8`.
Route::get('/Metrics', [Gallery\LiveMetricsListController::class, 'index'])->middleware(['support:se']);

// Library insights (Feature 085): aggregates over one owner or the whole
// instance for a period; replaces the v2 Statistics counts endpoint.
Route::get('/Insights', [InsightsController::class, 'index'])->middleware(['support:se']);
// Public insights (Feature 135, API-135-01): the photos a guest can find,
// for guests and logged-in users while `insights_public` is on.
Route::get('/Insights/public', [InsightsController::class, 'publicGallery'])->middleware(['support:se', 'login_required:root']);

// Face quick naming (Feature 093): people list for the name box.
Route::get('/People', [AiVision\PeopleListController::class, 'index']);
Route::get('/Faces/queue', [AiVision\FaceQueueController::class, 'index']);
// Photo carrying a face (Feature 093, ADR-093-01): binary passthrough like
// `/Asset` above, with the same middleware exemptions.
Route::get('/Faces/{face_id}/photo/{variant}', [AiVision\FacePhotoAssetController::class, 'show'])
	->withoutMiddleware([
		'accept_content_type:json',
		'content_type:json',
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ShareErrorsFromSession::class,
		VerifyCsrfToken::class,
		ResolveVerify::class,
	])
	->middleware(['json_errors', ReadOnlyStartSession::class]);
// A file of a version of a photo (Feature 134, FR-134-15): binary passthrough
// like `/Asset`, for the photo's editors, on SE (so the edition is resolved).
Route::get('/Photo/{photo_id}/versions/{version}/{size_variant}', [Gallery\PhotoVersionsController::class, 'file'])
	->withoutMiddleware([
		'accept_content_type:json',
		'content_type:json',
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ShareErrorsFromSession::class,
		VerifyCsrfToken::class,
	])
	->middleware(['json_errors', ReadOnlyStartSession::class, 'support:se']);
