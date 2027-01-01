<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Gallery\SearchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::get('/LandingPage', LandingPageController::class)->middleware(['cache_control'])->withoutMiddleware(['gallery_password']);
Route::get('/Frame', [Gallery\FrameController::class, 'get']);

/**
 * ADMIN SETUP (v8).
 * Unauthenticated by necessity (there is no admin yet); guarded internally by
 * SetUpAdminRequest, which rejects once an admin user already exists.
 */
Route::post('/Admin::Setup', [ProfileController::class, 'store']);

/**
 * CONTACT FORM.
 */
Route::get('/Contact::Init', [Contact\ContactController::class, 'init'])->middleware(['cache_control', 'support:se']);
Route::post('/Contact', [Contact\ContactController::class, 'store'])->middleware(['throttle:5,1440', 'support:se']);

// Album comments (Feature 133): write, edit, delete. Pro.
Route::post('/Comment', [Gallery\AlbumCommentController::class, 'store'])->middleware(['throttle:comments-guest', 'support:pro']);
Route::patch('/Comment', [Gallery\AlbumCommentController::class, 'update'])->middleware('support:pro');
Route::delete('/Comment', [Gallery\AlbumCommentController::class, 'destroy'])->middleware('support:pro');
Route::get('/Contact', [Contact\ContactController::class, 'index'])->middleware('support:se');
Route::patch('/Contact', [Contact\ContactController::class, 'update'])->middleware('support:se');
Route::delete('/Contact', [Contact\ContactController::class, 'destroy'])->middleware('support:se');

Route::get('/Gallery::Init', [Gallery\ConfigController::class, 'getInit'])->withoutMiddleware(['gallery_password']);
Route::post('/Gallery::unlock', [Gallery\GalleryUnlockController::class, 'unlock'])->middleware(['throttle:10,1'])->withoutMiddleware(['gallery_password']);
Route::get('/Gallery::getMac', [Gallery\ConfigController::class, 'getMac']);
Route::get('/Gallery::Footer', [Gallery\ConfigController::class, 'getFooter'])->middleware(['cache_control']);
Route::get('/Gallery::getLayout', [Gallery\ConfigController::class, 'getGalleryLayout'])->middleware(['cache_control']);
Route::get('/Gallery::getUploadLimits', [Gallery\ConfigController::class, 'getUploadCOnfig'])->middleware(['cache_control']);

Route::get('/Timeline', [Gallery\TimelineController::class, '__invoke'])->middleware(['cache_control']);
Route::get('/Timeline::dates', [Gallery\TimelineController::class, 'dates'])->middleware(['cache_control']);
Route::get('/Timeline::init', [Gallery\TimelineController::class, 'init'])->middleware(['cache_control']);

/**
 * ALBUMS.
 */
Route::get('/Albums', [Gallery\AlbumsController::class, 'get'])->middleware(['login_required:root', 'cache_control']);

/**
 * ALBUM.
 */
Route::get('/Album::head', [Gallery\AlbumHeadController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::albums', [Gallery\AlbumChildrenController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::photos', [Gallery\AlbumPhotosController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::tags', [Gallery\AlbumTagsController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::getTargetListAlbums', [Gallery\AlbumController::class, 'getTargetListAlbums'])->middleware(['login_required:album', 'cache_control']);
Route::post('/Album::unlock', [Gallery\AlbumController::class, 'unlock'])->middleware(['throttle:10,1']);
Route::post('/Album', [Gallery\AlbumController::class, 'createAlbum']);
Route::patch('/Album', [Gallery\AlbumController::class, 'updateAlbum']);
Route::patch('/Album::rename', [Gallery\AlbumController::class, 'rename']);
Route::patch('/Album::setPinned', [Gallery\AlbumController::class, 'setPinned']);
Route::post('/Album::updateProtectionPolicy', [Gallery\AlbumController::class, 'updateProtectionPolicy']);
Route::delete('/Album', [Gallery\AlbumController::class, 'delete']);
Route::post('/Album::move', [Gallery\AlbumController::class, 'move']);
Route::post('/Album::cover', [Gallery\AlbumController::class, 'cover']);
Route::post('/Album::header', [Gallery\AlbumController::class, 'header']);
Route::patch('/Album::header', [Gallery\AlbumController::class, 'updateAlbumHeader'])->middleware('support:pro');
Route::post('/Album::merge', [Gallery\AlbumController::class, 'merge']);
Route::post('/Album::transfer', [Gallery\AlbumController::class, 'transfer']);
Route::post('/Album::track', [Gallery\AlbumController::class, 'setTrack'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::delete('/Album::track', [Gallery\AlbumController::class, 'deleteTrack']);
Route::post('/Album::tracks', [Gallery\AlbumTracksController::class, 'store'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::patch('/Album::tracks', [Gallery\AlbumTracksController::class, 'update']);
Route::delete('/Album::tracks', [Gallery\AlbumTracksController::class, 'destroy']);
Route::post('/Album::watermark', [Gallery\AlbumController::class, 'watermarkAlbumPhotos'])->middleware('support:se');

Route::post('/TagAlbum', [Gallery\AlbumController::class, 'createTagAlbum']);
Route::patch('/TagAlbum', [Gallery\AlbumController::class, 'updateTagAlbum']);
Route::post('/PersonAlbum', [Gallery\AlbumController::class, 'createPersonAlbum']);
Route::patch('/PersonAlbum', [Gallery\AlbumController::class, 'updatePersonAlbum']);
Route::get('/Zip/chunks', [Gallery\ZipController::class, 'getChunksCount'])
	->name('download-chunks');
Route::get('/Zip', [Gallery\ZipController::class, 'getArchive'])
	->name('download')
	->withoutMiddleware(['content_type:json', 'accept_content_type:json'])
	->middleware(['accept_content_type:any']);

/**
 * MAP.
 */
Route::get('/Map', [Gallery\MapController::class, 'getData'])->middleware(['cache_control']);
Route::get('/Map::provider', [Gallery\MapController::class, 'getProvider'])->middleware(['cache_control']);

/**
 * FEED.
 */
Route::get('/Flow', Gallery\FlowController::class);
Route::get('/Flow::init', [Gallery\FlowController::class, 'init'])->middleware(['cache_control']);

/**
 * Sharing.
 */
Route::get('/Sharing', [Gallery\SharingController::class, 'list']);
Route::post('/Sharing', [Gallery\SharingController::class, 'create']);
Route::put('/Sharing', [Gallery\SharingController::class, 'propagate']);
Route::patch('/Sharing', [Gallery\SharingController::class, 'edit']);
Route::delete('/Sharing', [Gallery\SharingController::class, 'delete']);
Route::get('/Sharing::all', [Gallery\SharingController::class, 'listAll']);
Route::get('/Sharing::albums', [Gallery\SharingController::class, 'listAlbums']);

/**
 * IMPORT.
 */
Route::post('/Import', Admin\ImportFromServerController::class);
Route::get('/Import', [Admin\ImportFromServerController::class, 'options']);
Route::get('/Import::browse', [Admin\ImportFromServerController::class, 'browse']);

/**
 * PHOTO.
 */
Route::get('/Photo::random', [Gallery\FrameController::class, 'random']);
Route::post('/Photo::fromUrl', [Gallery\PhotoController::class, 'fromUrl']);
Route::post('/Photo', [Gallery\PhotoController::class, 'upload'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::get('/Photo::uploadStatus', [Gallery\PhotoController::class, 'uploadStatus']);
Route::patch('/Photo', [Gallery\PhotoController::class, 'update']);
Route::patch('/Photo::rename', [Gallery\PhotoController::class, 'rename']);
Route::patch('/Photo::tags', [Gallery\PhotoController::class, 'tags']);
Route::patch('/Photo::license', [Gallery\PhotoController::class, 'license']);
Route::post('/Photo::move', [Gallery\PhotoController::class, 'move']);
Route::post('/Photo::copy', [Gallery\PhotoController::class, 'copy']);
Route::post('/Photo::highlight', [Gallery\PhotoController::class, 'highlight']);
Route::post('/Photo::cull', [Gallery\PhotoController::class, 'cull'])->middleware('support:pro');
Route::post('/Photo::colourLabel', [Gallery\PhotoController::class, 'colourLabel'])->middleware('support:pro');
Route::post('/Photo::setRating', [Gallery\PhotoController::class, 'rate']);
Route::post('/Photo::rotate', [Gallery\PhotoController::class, 'rotate']);
Route::post('/Photo::watermark', [Gallery\PhotoController::class, 'watermark'])->middleware('support:se');
Route::get('/Photo/{photo_id}/albums', [Gallery\PhotoController::class, 'albums']);
// Feature 134 (FR-134-15): the versions of a photo, for its editors, on SE.
Route::get('/Photo/{photo_id}/versions', [Gallery\PhotoVersionsController::class, 'index'])->middleware('support:se');
Route::post('/Photo::restoreVersion', [Gallery\PhotoVersionsController::class, 'restore'])->middleware('support:se');
Route::delete('/Photo::version', [Gallery\PhotoVersionsController::class, 'delete'])->middleware('support:se');
// Feature 134 (FR-134-20): a file uploaded on purpose as a new version, chunked like `POST /Photo`.
Route::post('/Photo::version', [Gallery\PhotoVersionsController::class, 'upload'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart', 'support:se']);
Route::delete('/Photo', [Gallery\PhotoController::class, 'delete']);

// Route::get('/Photo::getArchive', [PhotoController::class, 'getArchive'])
// 	->name('photo_download')
// 	->withoutMiddleware(['content_type:json', 'accept_content_type:json'])
// 	->middleware(['accept_content_type:any']);

/**
 * SEARCH.
 */
Route::get('/Search::init', [SearchController::class, 'init'])->middleware(['cache_control']);
Route::get('/Search', [SearchController::class, 'search'])->middleware(['cache_control']);

/**
 * SESSION.
 */
Route::post('/Auth::login', [AuthController::class, 'login'])->middleware('throttle:10,60,login')->withoutMiddleware(['gallery_password']);
Route::post('/Auth::magic-link', [MagicLinkController::class, 'request'])->middleware('throttle:10,60,magic_link')->withoutMiddleware(['gallery_password']);
Route::post('/Auth::logout', [AuthController::class, 'logout'])->withoutMiddleware(['gallery_password']);
Route::get('/Auth::user', [AuthController::class, 'getCurrentUser'])->withoutMiddleware(['gallery_password']);
Route::get('/Auth::rights', [AuthController::class, 'getGlobalRights']);
Route::get('/Auth::config', [AuthController::class, 'getConfig'])->withoutMiddleware(['gallery_password']);

/**
 * USER.
 */
Route::post('/Profile::update', [ProfileController::class, 'update']);
Route::post('/Profile::updateSharedAlbumsVisibility', [ProfileController::class, 'updateSharedAlbumsVisibility']);
Route::post('/Profile::resetToken', [ProfileController::class, 'resetToken']);
Route::post('/Profile::unsetToken', [ProfileController::class, 'unsetToken']);
Route::put('/Profile', [ProfileController::class, 'register'])->name('register-api');

/**
 * USERS.
 */
Route::get('/Users', [UsersController::class, 'list']);
Route::get('/Users::count', [UsersController::class, 'count'])->middleware(['cache_control']);

/**
 * USERS MANAGEMENT.
 */
Route::get('/UserManagement', [Admin\UserManagementController::class, 'list']);
Route::patch('/UserManagement', [Admin\UserManagementController::class, 'save']);
Route::delete('/UserManagement', [Admin\UserManagementController::class, 'delete']);
Route::post('/UserManagement', [Admin\UserManagementController::class, 'create']);
Route::get('/UserManagement::invite', [Admin\UserManagementController::class, 'invitationLink']);

/**
 * GROUPS.
 */
Route::get('/UserGroups', [Admin\UserGroupsController::class, 'list'])->middleware(['support:se']);
Route::post('/UserGroups', [Admin\UserGroupsController::class, 'create'])->middleware(['support:se']);
Route::patch('/UserGroups', [Admin\UserGroupsController::class, 'update'])->middleware(['support:se']);
Route::delete('/UserGroups', [Admin\UserGroupsController::class, 'delete'])->middleware(['support:se']);

Route::get('/UserGroups/Users', [Admin\UserGroupsManagementController::class, 'get'])->middleware(['support:se']);
Route::post('/UserGroups/Users', [Admin\UserGroupsManagementController::class, 'addUser'])->middleware(['support:se']);
Route::delete('/UserGroups/Users', [Admin\UserGroupsManagementController::class, 'removeUser'])->middleware(['support:se']);
Route::patch('/UserGroups/Users', [Admin\UserGroupsManagementController::class, 'updateUserRole'])->middleware(['support:se']);

/**
 * WEBAUTHN.
 */
Route::get('/WebAuthn', [WebAuthn\WebAuthnManageController::class, 'list']);
Route::patch('/WebAuthn', [WebAuthn\WebAuthnManageController::class, 'edit']);
Route::delete('/WebAuthn', [WebAuthn\WebAuthnManageController::class, 'delete']);

// Special Webauthn operations
Route::post('/WebAuthn::register/options', [WebAuthn\WebAuthnRegisterController::class, 'options'])
	->name('webauthn.register.options');
Route::post('/WebAuthn::register', [WebAuthn\WebAuthnRegisterController::class, 'register'])
	->name('webauthn.register');
Route::post('/WebAuthn::login/options', [WebAuthn\WebAuthnLoginController::class, 'options'])
	->name('webauthn.login.options')
	->withoutMiddleware(['gallery_password']);
Route::post('/WebAuthn::login', [WebAuthn\WebAuthnLoginController::class, 'login'])
	->name('webauthn.login')
	->withoutMiddleware(['gallery_password']);

/**
 * OAUTH.
 */
// This route returns different results depending whether we are authenticated or not:
// If Authenticated: list of the registrated Oauth providers
// If not Authenticated: list of the available Oauth providers
Route::get('/Oauth::providers', [OauthController::class, 'listProviders'])->middleware(['cache_control'])->withoutMiddleware(['gallery_password']);
Route::get('/Oauth', [OauthController::class, 'listForUser']);
Route::delete('/Oauth', [OauthController::class, 'clear']);

/**
 * DIAGNOSTICS.
 */
Route::get('/Admin/Stats', [Admin\AdminDashboardController::class, 'stats']);
Route::get('/Admin/UpdateStatus', [Admin\AdminUpdateStatusController::class, 'show']);
Route::get('/Diagnostics', [Admin\DiagnosticsController::class, 'errors']);
Route::get('/Diagnostics::info', [Admin\DiagnosticsController::class, 'info']);
Route::get('/Diagnostics::space', [Admin\DiagnosticsController::class, 'space']);
Route::get('/Diagnostics::config', [Admin\DiagnosticsController::class, 'config']);
Route::get('/Diagnostics::permissions', [Admin\DiagnosticsController::class, 'getFullAccessPermissions']);

/**
 * SECURITY ADVISORIES.
 */
Route::get('/Security/Advisories', [Admin\SecurityAdvisoriesController::class, 'index']);

/**
 * JOBS.
 */
Route::get('/Jobs', [Admin\JobsController::class, 'list']);

/**
 * BULK ALBUM EDIT.
 */
Route::get('/BulkAlbumEdit', [Admin\BulkAlbumController::class, 'index']);
Route::get('/BulkAlbumEdit::ids', [Admin\BulkAlbumController::class, 'ids']);
Route::patch('/BulkAlbumEdit', [Admin\BulkAlbumController::class, 'patch']);
Route::post('/BulkAlbumEdit::setOwner', [Admin\BulkAlbumController::class, 'setOwner']);
Route::delete('/BulkAlbumEdit', [Admin\BulkAlbumController::class, 'destroy']);

/**
 * WEBHOOKS.
 */
Route::get('/Webhook', [Admin\WebhookController::class, 'index']);
Route::post('/Webhook', [Admin\WebhookController::class, 'store']);
Route::get('/Webhook/{webhook}', [Admin\WebhookController::class, 'show']);
Route::put('/Webhook/{webhook}', [Admin\WebhookController::class, 'update']);
Route::patch('/Webhook/{webhook}', [Admin\WebhookController::class, 'patch']);
Route::delete('/Webhook/{webhook}', [Admin\WebhookController::class, 'destroy']);

/**
 * LANDING LINKS.
 */
Route::get('/LandingLink', [Admin\LandingLinkController::class, 'index']);
Route::post('/LandingLink', [Admin\LandingLinkController::class, 'store']);
Route::patch('/LandingLink/Reorder', [Admin\LandingLinkController::class, 'reorder']);
Route::get('/LandingLink/{landingLink}', [Admin\LandingLinkController::class, 'show']);
Route::put('/LandingLink/{landingLink}', [Admin\LandingLinkController::class, 'update']);
Route::patch('/LandingLink/{landingLink}', [Admin\LandingLinkController::class, 'patch']);
Route::delete('/LandingLink/{landingLink}', [Admin\LandingLinkController::class, 'destroy']);

/**
 * LANDING FEATURED ITEMS.
 */
Route::get('/LandingFeaturedItem', [Admin\LandingFeaturedItemController::class, 'index']);
Route::post('/LandingFeaturedItem', [Admin\LandingFeaturedItemController::class, 'store']);
Route::patch('/LandingFeaturedItem/Reorder', [Admin\LandingFeaturedItemController::class, 'reorder']);
Route::get('/LandingFeaturedItem/{landingFeaturedItem}', [Admin\LandingFeaturedItemController::class, 'show']);
Route::put('/LandingFeaturedItem/{landingFeaturedItem}', [Admin\LandingFeaturedItemController::class, 'update']);
Route::patch('/LandingFeaturedItem/{landingFeaturedItem}', [Admin\LandingFeaturedItemController::class, 'patch']);
Route::delete('/LandingFeaturedItem/{landingFeaturedItem}', [Admin\LandingFeaturedItemController::class, 'destroy']);

/**
 * MODERATION.
 */
Route::get('/Moderation', [Admin\ModerationController::class, 'list']);
Route::get('/Moderation::photo', [Admin\ModerationController::class, 'photo']);
Route::post('/Moderation::approve', [Admin\ModerationController::class, 'approve']);
Route::delete('/Moderation', [Admin\ModerationController::class, 'delete']);
Route::get('/Moderation::history', [Admin\ModerationController::class, 'history']);
Route::get('/Moderation::photoHistory', [Admin\ModerationController::class, 'photoHistory']);

/**
 * SETTINGS.
 */
Route::get('/Settings', [Admin\SettingsController::class, 'getAll']);
Route::get('/Settings::init', [Admin\SettingsController::class, 'getConfig']);
Route::post('/Settings::setConfigs', [Admin\SettingsController::class, 'setConfigs'])->middleware(['config_integrity']);
Route::get('/Settings::getLanguages', [Admin\SettingsController::class, 'getLanguages']);
Route::post('/Settings::setCSS', [Admin\SettingsController::class, 'setCSS']);
Route::post('/Settings::setJS', [Admin\SettingsController::class, 'setJS']);
Route::post('/Settings::uploadSiteImage', [Admin\SiteImageController::class, 'upload'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);

/**
 * MAINTENANCE.
 */
Route::get('/Maintenance::cleaning', [Admin\Maintenance\Cleaning::class, 'check']);
Route::post('/Maintenance::cleaning', [Admin\Maintenance\Cleaning::class, 'do']);
Route::get('/Maintenance::jobs', [Admin\Maintenance\FixJobs::class, 'check']);
Route::post('/Maintenance::jobs', [Admin\Maintenance\FixJobs::class, 'do']);
Route::get('/Maintenance::tree', [Admin\Maintenance\FixTree::class, 'check']);
Route::get('/Maintenance::genSizeVariants', [Admin\Maintenance\GenSizeVariants::class, 'check']);
Route::post('/Maintenance::genSizeVariants', [Admin\Maintenance\GenSizeVariants::class, 'do']);
Route::get('/Maintenance::missingFileSize', [Admin\Maintenance\MissingFileSizes::class, 'check']);
Route::post('/Maintenance::missingFileSize', [Admin\Maintenance\MissingFileSizes::class, 'do']);
Route::post('/Maintenance::optimize', [Admin\Maintenance\Optimize::class, 'do']);
Route::post('/Maintenance::flushCache', [Admin\Maintenance\FlushCache::class, 'do']);
Route::post('/Maintenance::register', Admin\Maintenance\RegisterController::class);
Route::get('/Maintenance::fullTree', [Admin\Maintenance\FullTree::class, 'check']);
Route::post('/Maintenance::fullTree', [Admin\Maintenance\FullTree::class, 'do']);
Route::get('/Maintenance::countDuplicates', [Admin\Maintenance\DuplicateFinder::class, 'check']);
Route::get('/Maintenance::searchDuplicates', [Admin\Maintenance\DuplicateFinder::class, 'get']);
Route::get('/Maintenance::statisticsIntegrity', [Admin\Maintenance\StatisticsCheck::class, 'check']);
Route::post('/Maintenance::statisticsIntegrity', [Admin\Maintenance\StatisticsCheck::class, 'do']);
Route::get('/Maintenance::missingPalettes', [Admin\Maintenance\MissingPalettes::class, 'check']);
Route::post('/Maintenance::missingPalettes', [Admin\Maintenance\MissingPalettes::class, 'do']);
// Feature 132, FR-132-12: XMP data (Lightroom edit, label, rating) of photos imported before.
Route::get('/Maintenance::lightroomEdits', [Admin\Maintenance\LightroomEdits::class, 'check']);
Route::post('/Maintenance::lightroomEdits', [Admin\Maintenance\LightroomEdits::class, 'do']);
Route::post('/Maintenance::lightroomEditsRetry', [Admin\Maintenance\LightroomEdits::class, 'retry']);
// Feature 138, FR-138-16: Content Credentials (C2PA) of photos imported before.
Route::get('/Maintenance::c2pa', [Admin\Maintenance\C2pa::class, 'check']);
Route::post('/Maintenance::c2pa', [Admin\Maintenance\C2pa::class, 'do']);
Route::post('/Maintenance::c2paRetry', [Admin\Maintenance\C2pa::class, 'retry']);
Route::get('/Maintenance::purgeTrash', [Admin\Maintenance\PurgeTrash::class, 'check']);
Route::post('/Maintenance::purgeTrash', [Admin\Maintenance\PurgeTrash::class, 'do']);
Route::get('/Maintenance::oldOrders', [Admin\Maintenance\FlushOldOrders::class, 'check']);
Route::post('/Maintenance::oldOrders', [Admin\Maintenance\FlushOldOrders::class, 'do']);
Route::get('/Maintenance::fulfillOrders', [Admin\Maintenance\FulfillOrders::class, 'check']);
Route::post('/Maintenance::fulfillOrders', [Admin\Maintenance\FulfillOrders::class, 'do']);
Route::get('/Maintenance::fulfillPrecompute', [Admin\Maintenance\FulfillPreCompute::class, 'check']);
Route::post('/Maintenance::fulfillPrecompute', [Admin\Maintenance\FulfillPreCompute::class, 'do']);
Route::get('/Maintenance::flushQueue', [Admin\Maintenance\FlushQueue::class, 'check']);
Route::post('/Maintenance::flushQueue', [Admin\Maintenance\FlushQueue::class, 'do']);
Route::get('/Maintenance::backfillAlbumSizes', [Admin\Maintenance\BackfillAlbumSizes::class, 'check']);
Route::post('/Maintenance::backfillAlbumSizes', [Admin\Maintenance\BackfillAlbumSizes::class, 'do']);
Route::post('/Maintenance::recomputeBuckets', [Admin\Maintenance\RecomputeBuckets::class, 'do']);
Route::get('/Maintenance::recomputeTakenAtRange', [Admin\Maintenance\RecomputeTakenAtRange::class, 'check']);
Route::post('/Maintenance::recomputeTakenAtRange', [Admin\Maintenance\RecomputeTakenAtRange::class, 'do']);
Route::get('/Maintenance::resizeOriginals', [Admin\Maintenance\ResizeOriginals::class, 'check']);
Route::post('/Maintenance::resizeOriginals', [Admin\Maintenance\ResizeOriginals::class, 'do']);

/**
 * STATISTICS.
 */
Route::get('/Statistics::sizeVariantSpace', [StatisticsController::class, 'getSpacePerSizeVariantType'])->middleware(['support:se']);
Route::get('/Statistics::albumSpace', [StatisticsController::class, 'getSpacePerAlbum'])->middleware(['support:se']);
Route::get('/Statistics::totalAlbumSpace', [StatisticsController::class, 'getTotalSpacePerAlbum'])->middleware(['support:se']);
Route::get('/Statistics::getCountsOverTime', [StatisticsController::class, 'getPhotoCountOverTime'])->middleware(['support:se']);

/**
 * Metrics.
 */
Route::get('/Metrics', [MetricsController::class, 'get'])->middleware(['support:se']);
Route::post('/Metrics::photo', [MetricsController::class, 'photo'])->withoutMiddleware(['content_type:json']);
Route::post('/Metrics::favourite', [MetricsController::class, 'favourite'])->withoutMiddleware(['content_type:json']);

/**
 * VERSION.
 */
Route::get('/Version', [VersionController::class, 'get'])->withoutMiddleware(['gallery_password']);
Route::get('/ChangeLogs', [VersionController::class, 'changeLogs']);

/**
 * TAGS.
 */
Route::get('/Tags', [TagController::class, 'list'])->middleware(['cache_control']);
Route::get('/Tag', [TagController::class, 'get'])->middleware(['cache_control']);
Route::patch('/Tag', [TagController::class, 'edit']);
Route::put('/Tag', [TagController::class, 'merge']);
Route::delete('/Tag', [TagController::class, 'delete']);

/**
 * RENAMER RULES.
 */
Route::get('/Renamer', [RenamerController::class, 'index'])->middleware(['support:se']);
Route::patch('/Renamer', [RenamerController::class, 'rename'])->middleware(['support:se']);
Route::post('/Renamer', [RenamerController::class, 'store'])->middleware(['support:se']);
Route::put('/Renamer', [RenamerController::class, 'update'])->middleware(['support:se']);
Route::delete('/Renamer', [RenamerController::class, 'destroy'])->middleware(['support:se']);
Route::post('/Renamer::test', [RenamerController::class, 'test'])->middleware(['support:se']);
Route::post('/Renamer::preview', [RenamerController::class, 'preview'])->middleware(['support:se']);

Route::middleware(['feature:ai-vision', 'feature:v8'])->group(function (): void {
	/**
	 * AI VISION — PEOPLE.
	 */
	Route::get('/People', [AiVision\PeopleController::class, 'index']);
	Route::get('/Person/{id}', [AiVision\PeopleController::class, 'show']);
	Route::post('/Person', [AiVision\PeopleController::class, 'store']);
	Route::patch('/Person/{id}', [AiVision\PeopleController::class, 'update']);
	Route::delete('/Person/{id}', [AiVision\PeopleController::class, 'destroy']);
	Route::post('/Person/{id}/claim', [AiVision\PersonClaimController::class, 'claim']);
	Route::delete('/Person/{id}/claim', [AiVision\PersonClaimController::class, 'unclaim']);
	Route::post('/Person/{id}/merge', [AiVision\PersonClaimController::class, 'merge']);
	Route::post('/Person/claim-by-selfie', [AiVision\SelfieClaimController::class, 'claimBySelfie'])
		->middleware(['throttle:5,1'])
		->withoutMiddleware(['content_type:json']);
	Route::get('/Person/{id}/photos', [AiVision\PersonPhotosController::class, 'index']);

	/**
	 * AI VISION — FACES.
	 */
	Route::post('/Face/{id}/assign', [AiVision\FaceController::class, 'assign']);
	Route::post('/Face/batch', [AiVision\FaceController::class, 'batch']);
	Route::patch('/Face/{id}', [AiVision\FaceController::class, 'toggleDismissed']);
	Route::delete('/Face/dismissed', [AiVision\FaceController::class, 'destroyDismissed']);
	Route::get('/Photo/{id}/faces', [AiVision\PhotoFacesController::class, 'show']);
	Route::get('/Face/maintenance', [AiVision\FaceMaintenanceController::class, 'index']);
	Route::post('/Face/maintenance/batch-dismiss', [AiVision\FaceMaintenanceController::class, 'batchDismiss']);
	Route::post('/Face/maintenance/batch-assign', [AiVision\FaceMaintenanceController::class, 'batchAssign']);

	/**
	 * AI VISION — FACE DETECTION.
	 */
	Route::post('/FaceDetection/scan', [AiVision\FaceDetectionController::class, 'scan']);
	Route::post('/FaceDetection/results', [AiVision\FaceDetectionController::class, 'results'])->withoutMiddleware(['auth', 'gallery_password']);
	Route::post('/FaceDetection/bulk-scan', [AiVision\FaceDetectionController::class, 'bulkScan']);
	Route::post('/FaceDetection/cluster-results', [AiVision\FaceDetectionController::class, 'clusterResults'])->withoutMiddleware(['auth', 'gallery_password']);

	/**
	 * AI VISION — CLUSTER REVIEW.
	 */
	Route::get('/FaceDetection/clusters', [AiVision\FaceClusterController::class, 'index']);
	Route::get('/FaceDetection/clusters/{label}/faces', [AiVision\FaceClusterController::class, 'faces']);
	Route::post('/FaceDetection/clusters/{label}/assign', [AiVision\FaceClusterController::class, 'assign']);
	Route::post('/FaceDetection/clusters/{label}/dismiss', [AiVision\FaceClusterController::class, 'dismiss']);
	Route::post('/FaceDetection/clusters/{label}/uncluster', [AiVision\FaceClusterController::class, 'uncluster']);

	/**
	 * AI VISION — NSFW DETECTION.
	 */
	Route::get('/Photo/{id}/nsfw-detections', [AiVision\PhotoNsfwDetectionsController::class, 'show']);
	Route::post('/NsfwDetection/results', [AiVision\NsfwDetectionController::class, 'results'])->withoutMiddleware(['auth', 'gallery_password']);
	// TODO: Those should require admin no ???
	Route::post('/NsfwDetection/bulk-scan', [AiVision\NsfwDetectionController::class, 'bulkScan'])->middleware(['support:se']);
	Route::get('/NsfwDetection/config', [AiVision\NsfwConfigController::class, 'show'])->middleware(['support:se']);
	Route::get('/NsfwDetection/findings', [AiVision\NsfwFindingsController::class, 'index'])->middleware(['support:se']);
	Route::delete('/NsfwDetection/findings', [AiVision\NsfwFindingsController::class, 'destroy'])->middleware(['support:se']);
	Route::delete('/NsfwDetection/findings/photos', [AiVision\NsfwFindingsController::class, 'destroyByPhotos'])->middleware(['support:se']);

	/**
	 * AI VISION — MAINTENANCE.
	 */
	Route::get('/Maintenance::bulkScanFaces', [Admin\Maintenance\BulkScanFaces::class, 'check']);
	Route::post('/Maintenance::bulkScanFaces', [Admin\Maintenance\BulkScanFaces::class, 'do']);
	Route::get('/Maintenance::runFaceClustering', [Admin\Maintenance\RunFaceClustering::class, 'check']);
	Route::post('/Maintenance::runFaceClustering', [Admin\Maintenance\RunFaceClustering::class, 'do']);
	Route::get('/Maintenance::destroyDismissedFaces', [Admin\Maintenance\DestroyDismissedFaces::class, 'check']);
	Route::post('/Maintenance::destroyDismissedFaces', [Admin\Maintenance\DestroyDismissedFaces::class, 'do']);
	Route::get('/Maintenance::syncFaceEmbeddings', [Admin\Maintenance\SyncFaceEmbeddings::class, 'check']);
	Route::post('/Maintenance::syncFaceEmbeddings', [Admin\Maintenance\SyncFaceEmbeddings::class, 'do']);
	Route::get('/Maintenance::resetFaceScanStatus', [Admin\Maintenance\ResetFaceScanStatus::class, 'check']);
	Route::post('/Maintenance::resetFaceScanStatus', [Admin\Maintenance\ResetFaceScanStatus::class, 'do']);
	Route::get('/Maintenance::purgeOrphanFaceEmbeddings', [Admin\Maintenance\PurgeOrphanFaceEmbeddings::class, 'check']);
	Route::post('/Maintenance::purgeOrphanFaceEmbeddings', [Admin\Maintenance\PurgeOrphanFaceEmbeddings::class, 'do']);

	/**
	 * AI VISION — ALBUM PEOPLE.
	 */
	Route::get('/Album/{album_id}/people', [AiVision\AlbumPeopleController::class, 'index']);
});
