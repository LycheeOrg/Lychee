<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminUpdateStatusController;
use App\Http\Controllers\Admin\BulkAlbumController;
use App\Http\Controllers\Admin\DiagnosticsController;
use App\Http\Controllers\Admin\ImportFromServerController;
use App\Http\Controllers\Admin\JobsController;
use App\Http\Controllers\Admin\LandingFeaturedItemController;
use App\Http\Controllers\Admin\LandingLinkController;
use App\Http\Controllers\Admin\Maintenance\BackfillAlbumSizes;
use App\Http\Controllers\Admin\Maintenance\BulkScanFaces;
use App\Http\Controllers\Admin\Maintenance\Cleaning;
use App\Http\Controllers\Admin\Maintenance\DestroyDismissedFaces;
use App\Http\Controllers\Admin\Maintenance\DuplicateFinder;
use App\Http\Controllers\Admin\Maintenance\FixJobs;
use App\Http\Controllers\Admin\Maintenance\FixTree;
use App\Http\Controllers\Admin\Maintenance\FlushCache;
use App\Http\Controllers\Admin\Maintenance\FlushOldOrders;
use App\Http\Controllers\Admin\Maintenance\FlushQueue;
use App\Http\Controllers\Admin\Maintenance\FulfillOrders;
use App\Http\Controllers\Admin\Maintenance\FulfillPreCompute;
use App\Http\Controllers\Admin\Maintenance\FullTree;
use App\Http\Controllers\Admin\Maintenance\GenSizeVariants;
use App\Http\Controllers\Admin\Maintenance\LightroomEdits;
use App\Http\Controllers\Admin\Maintenance\MissingFileSizes;
use App\Http\Controllers\Admin\Maintenance\MissingPalettes;
use App\Http\Controllers\Admin\Maintenance\Optimize;
use App\Http\Controllers\Admin\Maintenance\PurgeOrphanFaceEmbeddings;
use App\Http\Controllers\Admin\Maintenance\PurgeTrash;
use App\Http\Controllers\Admin\Maintenance\RecomputeBuckets;
use App\Http\Controllers\Admin\Maintenance\RecomputeTakenAtRange;
use App\Http\Controllers\Admin\Maintenance\RegisterController;
use App\Http\Controllers\Admin\Maintenance\ResetFaceScanStatus;
use App\Http\Controllers\Admin\Maintenance\ResizeOriginals;
use App\Http\Controllers\Admin\Maintenance\RunFaceClustering;
use App\Http\Controllers\Admin\Maintenance\StatisticsCheck;
use App\Http\Controllers\Admin\Maintenance\SyncFaceEmbeddings;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\SecurityAdvisoriesController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserGroupsController;
use App\Http\Controllers\Admin\UserGroupsManagementController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\WebhookController;
use App\Http\Controllers\AiVision\AlbumPeopleController;
use App\Http\Controllers\AiVision\FaceClusterController;
use App\Http\Controllers\AiVision\FaceController;
use App\Http\Controllers\AiVision\FaceDetectionController;
use App\Http\Controllers\AiVision\FaceMaintenanceController;
use App\Http\Controllers\AiVision\NsfwConfigController;
use App\Http\Controllers\AiVision\NsfwDetectionController;
use App\Http\Controllers\AiVision\NsfwFindingsController;
use App\Http\Controllers\AiVision\PeopleController;
use App\Http\Controllers\AiVision\PersonClaimController;
use App\Http\Controllers\AiVision\PersonPhotosController;
use App\Http\Controllers\AiVision\PhotoFacesController;
use App\Http\Controllers\AiVision\PhotoNsfwDetectionsController;
use App\Http\Controllers\AiVision\SelfieClaimController;
use App\Http\Controllers\Contact\ContactController;
use App\Http\Controllers\Gallery\AlbumChildrenController;
use App\Http\Controllers\Gallery\AlbumCommentController;
use App\Http\Controllers\Gallery\AlbumController;
use App\Http\Controllers\Gallery\AlbumHeadController;
use App\Http\Controllers\Gallery\AlbumPhotosController;
use App\Http\Controllers\Gallery\AlbumsController;
use App\Http\Controllers\Gallery\AlbumTagsController;
use App\Http\Controllers\Gallery\AlbumTracksController;
use App\Http\Controllers\Gallery\ConfigController;
use App\Http\Controllers\Gallery\FlowController;
use App\Http\Controllers\Gallery\FrameController;
use App\Http\Controllers\Gallery\GalleryUnlockController;
use App\Http\Controllers\Gallery\MapController;
use App\Http\Controllers\Gallery\PhotoController;
use App\Http\Controllers\Gallery\PhotoVersionsController;
use App\Http\Controllers\Gallery\SearchController;
use App\Http\Controllers\Gallery\SharingController;
use App\Http\Controllers\Gallery\TimelineController;
use App\Http\Controllers\Gallery\ZipController;
use App\Http\Controllers\WebAuthn\WebAuthnLoginController;
use App\Http\Controllers\WebAuthn\WebAuthnManageController;
use App\Http\Controllers\WebAuthn\WebAuthnRegisterController;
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
Route::get('/Frame', [FrameController::class, 'get']);

/**
 * ADMIN SETUP (v8).
 * Unauthenticated by necessity (there is no admin yet); guarded internally by
 * SetUpAdminRequest, which rejects once an admin user already exists.
 */
Route::post('/Admin::Setup', [ProfileController::class, 'store']);

/**
 * CONTACT FORM.
 */
Route::get('/Contact::Init', [ContactController::class, 'init'])->middleware(['cache_control', 'support:se']);
Route::post('/Contact', [ContactController::class, 'store'])->middleware(['throttle:5,1440', 'support:se']);

// Album comments (Feature 133): write, edit, delete. Pro.
Route::post('/Comment', [AlbumCommentController::class, 'store'])->middleware(['throttle:comments-guest', 'support:pro']);
Route::patch('/Comment', [AlbumCommentController::class, 'update'])->middleware('support:pro');
Route::delete('/Comment', [AlbumCommentController::class, 'destroy'])->middleware('support:pro');
Route::get('/Contact', [ContactController::class, 'index'])->middleware('support:se');
Route::patch('/Contact', [ContactController::class, 'update'])->middleware('support:se');
Route::delete('/Contact', [ContactController::class, 'destroy'])->middleware('support:se');

Route::get('/Gallery::Init', [ConfigController::class, 'getInit'])->withoutMiddleware(['gallery_password']);
Route::post('/Gallery::unlock', [GalleryUnlockController::class, 'unlock'])->middleware(['throttle:10,1'])->withoutMiddleware(['gallery_password']);
Route::get('/Gallery::getMac', [ConfigController::class, 'getMac']);
Route::get('/Gallery::Footer', [ConfigController::class, 'getFooter'])->middleware(['cache_control']);
Route::get('/Gallery::getLayout', [ConfigController::class, 'getGalleryLayout'])->middleware(['cache_control']);
Route::get('/Gallery::getUploadLimits', [ConfigController::class, 'getUploadCOnfig'])->middleware(['cache_control']);

Route::get('/Timeline', [TimelineController::class, '__invoke'])->middleware(['cache_control']);
Route::get('/Timeline::dates', [TimelineController::class, 'dates'])->middleware(['cache_control']);
Route::get('/Timeline::init', [TimelineController::class, 'init'])->middleware(['cache_control']);

/**
 * ALBUMS.
 */
Route::get('/Albums', [AlbumsController::class, 'get'])->middleware(['login_required:root', 'cache_control']);

/**
 * ALBUM.
 */
Route::get('/Album::head', [AlbumHeadController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::albums', [AlbumChildrenController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::photos', [AlbumPhotosController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::tags', [AlbumTagsController::class, 'get'])->middleware(['login_required:album', 'cache_control']);
Route::get('/Album::getTargetListAlbums', [AlbumController::class, 'getTargetListAlbums'])->middleware(['login_required:album', 'cache_control']);
Route::post('/Album::unlock', [AlbumController::class, 'unlock'])->middleware(['throttle:10,1']);
Route::post('/Album', [AlbumController::class, 'createAlbum']);
Route::patch('/Album', [AlbumController::class, 'updateAlbum']);
Route::patch('/Album::rename', [AlbumController::class, 'rename']);
Route::patch('/Album::setPinned', [AlbumController::class, 'setPinned']);
Route::post('/Album::updateProtectionPolicy', [AlbumController::class, 'updateProtectionPolicy']);
Route::delete('/Album', [AlbumController::class, 'delete']);
Route::post('/Album::move', [AlbumController::class, 'move']);
Route::post('/Album::cover', [AlbumController::class, 'cover']);
Route::post('/Album::header', [AlbumController::class, 'header']);
Route::patch('/Album::header', [AlbumController::class, 'updateAlbumHeader'])->middleware('support:pro');
Route::post('/Album::merge', [AlbumController::class, 'merge']);
Route::post('/Album::transfer', [AlbumController::class, 'transfer']);
Route::post('/Album::track', [AlbumController::class, 'setTrack'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::delete('/Album::track', [AlbumController::class, 'deleteTrack']);
Route::post('/Album::tracks', [AlbumTracksController::class, 'store'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::patch('/Album::tracks', [AlbumTracksController::class, 'update']);
Route::delete('/Album::tracks', [AlbumTracksController::class, 'destroy']);
Route::post('/Album::watermark', [AlbumController::class, 'watermarkAlbumPhotos'])->middleware('support:se');

Route::post('/TagAlbum', [AlbumController::class, 'createTagAlbum']);
Route::patch('/TagAlbum', [AlbumController::class, 'updateTagAlbum']);
Route::post('/PersonAlbum', [AlbumController::class, 'createPersonAlbum']);
Route::patch('/PersonAlbum', [AlbumController::class, 'updatePersonAlbum']);
Route::get('/Zip/chunks', [ZipController::class, 'getChunksCount'])
	->name('download-chunks');
Route::get('/Zip', [ZipController::class, 'getArchive'])
	->name('download')
	->withoutMiddleware(['content_type:json', 'accept_content_type:json'])
	->middleware(['accept_content_type:any']);

/**
 * MAP.
 */
Route::get('/Map', [MapController::class, 'getData'])->middleware(['cache_control']);
Route::get('/Map::provider', [MapController::class, 'getProvider'])->middleware(['cache_control']);

/**
 * FEED.
 */
Route::get('/Flow', FlowController::class);
Route::get('/Flow::init', [FlowController::class, 'init'])->middleware(['cache_control']);

/**
 * Sharing.
 */
Route::get('/Sharing', [SharingController::class, 'list']);
Route::post('/Sharing', [SharingController::class, 'create']);
Route::put('/Sharing', [SharingController::class, 'propagate']);
Route::patch('/Sharing', [SharingController::class, 'edit']);
Route::delete('/Sharing', [SharingController::class, 'delete']);
Route::get('/Sharing::all', [SharingController::class, 'listAll']);
Route::get('/Sharing::albums', [SharingController::class, 'listAlbums']);

/**
 * IMPORT.
 */
Route::post('/Import', ImportFromServerController::class);
Route::get('/Import', [ImportFromServerController::class, 'options']);
Route::get('/Import::browse', [ImportFromServerController::class, 'browse']);

/**
 * PHOTO.
 */
Route::get('/Photo::random', [FrameController::class, 'random']);
Route::post('/Photo::fromUrl', [PhotoController::class, 'fromUrl']);
Route::post('/Photo', [PhotoController::class, 'upload'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart']);
Route::get('/Photo::uploadStatus', [PhotoController::class, 'uploadStatus']);
Route::patch('/Photo', [PhotoController::class, 'update']);
Route::patch('/Photo::rename', [PhotoController::class, 'rename']);
Route::patch('/Photo::tags', [PhotoController::class, 'tags']);
Route::patch('/Photo::license', [PhotoController::class, 'license']);
Route::post('/Photo::move', [PhotoController::class, 'move']);
Route::post('/Photo::copy', [PhotoController::class, 'copy']);
Route::post('/Photo::highlight', [PhotoController::class, 'highlight']);
Route::post('/Photo::cull', [PhotoController::class, 'cull'])->middleware('support:pro');
Route::post('/Photo::colourLabel', [PhotoController::class, 'colourLabel'])->middleware('support:pro');
Route::post('/Photo::setRating', [PhotoController::class, 'rate']);
Route::post('/Photo::rotate', [PhotoController::class, 'rotate']);
Route::post('/Photo::watermark', [PhotoController::class, 'watermark'])->middleware('support:se');
Route::get('/Photo/{photo_id}/albums', [PhotoController::class, 'albums']);
// Feature 134 (FR-134-15): the versions of a photo, for its editors, on SE.
Route::get('/Photo/{photo_id}/versions', [PhotoVersionsController::class, 'index'])->middleware('support:se');
Route::post('/Photo::restoreVersion', [PhotoVersionsController::class, 'restore'])->middleware('support:se');
Route::delete('/Photo::version', [PhotoVersionsController::class, 'delete'])->middleware('support:se');
// Feature 134 (FR-134-20): a file uploaded on purpose as a new version, chunked like `POST /Photo`.
Route::post('/Photo::version', [PhotoVersionsController::class, 'upload'])
	->withoutMiddleware(['content_type:json'])
	->middleware(['content_type:multipart', 'support:se']);
Route::delete('/Photo', [PhotoController::class, 'delete']);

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
Route::get('/UserManagement', [UserManagementController::class, 'list']);
Route::patch('/UserManagement', [UserManagementController::class, 'save']);
Route::delete('/UserManagement', [UserManagementController::class, 'delete']);
Route::post('/UserManagement', [UserManagementController::class, 'create']);
Route::get('/UserManagement::invite', [UserManagementController::class, 'invitationLink']);

/**
 * GROUPS.
 */
Route::get('/UserGroups', [UserGroupsController::class, 'list'])->middleware(['support:se']);
Route::post('/UserGroups', [UserGroupsController::class, 'create'])->middleware(['support:se']);
Route::patch('/UserGroups', [UserGroupsController::class, 'update'])->middleware(['support:se']);
Route::delete('/UserGroups', [UserGroupsController::class, 'delete'])->middleware(['support:se']);

Route::get('/UserGroups/Users', [UserGroupsManagementController::class, 'get'])->middleware(['support:se']);
Route::post('/UserGroups/Users', [UserGroupsManagementController::class, 'addUser'])->middleware(['support:se']);
Route::delete('/UserGroups/Users', [UserGroupsManagementController::class, 'removeUser'])->middleware(['support:se']);
Route::patch('/UserGroups/Users', [UserGroupsManagementController::class, 'updateUserRole'])->middleware(['support:se']);

/**
 * WEBAUTHN.
 */
Route::get('/WebAuthn', [WebAuthnManageController::class, 'list']);
Route::patch('/WebAuthn', [WebAuthnManageController::class, 'edit']);
Route::delete('/WebAuthn', [WebAuthnManageController::class, 'delete']);

// Special Webauthn operations
Route::post('/WebAuthn::register/options', [WebAuthnRegisterController::class, 'options'])
	->name('webauthn.register.options');
Route::post('/WebAuthn::register', [WebAuthnRegisterController::class, 'register'])
	->name('webauthn.register');
Route::post('/WebAuthn::login/options', [WebAuthnLoginController::class, 'options'])
	->name('webauthn.login.options')
	->withoutMiddleware(['gallery_password']);
Route::post('/WebAuthn::login', [WebAuthnLoginController::class, 'login'])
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
Route::get('/Admin/Stats', [AdminDashboardController::class, 'stats']);
Route::get('/Admin/UpdateStatus', [AdminUpdateStatusController::class, 'show']);
Route::get('/Diagnostics', [DiagnosticsController::class, 'errors']);
Route::get('/Diagnostics::info', [DiagnosticsController::class, 'info']);
Route::get('/Diagnostics::space', [DiagnosticsController::class, 'space']);
Route::get('/Diagnostics::config', [DiagnosticsController::class, 'config']);
Route::get('/Diagnostics::permissions', [DiagnosticsController::class, 'getFullAccessPermissions']);

/**
 * SECURITY ADVISORIES.
 */
Route::get('/Security/Advisories', [SecurityAdvisoriesController::class, 'index']);

/**
 * JOBS.
 */
Route::get('/Jobs', [JobsController::class, 'list']);

/**
 * BULK ALBUM EDIT.
 */
Route::get('/BulkAlbumEdit', [BulkAlbumController::class, 'index']);
Route::get('/BulkAlbumEdit::ids', [BulkAlbumController::class, 'ids']);
Route::patch('/BulkAlbumEdit', [BulkAlbumController::class, 'patch']);
Route::post('/BulkAlbumEdit::setOwner', [BulkAlbumController::class, 'setOwner']);
Route::delete('/BulkAlbumEdit', [BulkAlbumController::class, 'destroy']);

/**
 * WEBHOOKS.
 */
Route::get('/Webhook', [WebhookController::class, 'index']);
Route::post('/Webhook', [WebhookController::class, 'store']);
Route::get('/Webhook/{webhook}', [WebhookController::class, 'show']);
Route::put('/Webhook/{webhook}', [WebhookController::class, 'update']);
Route::patch('/Webhook/{webhook}', [WebhookController::class, 'patch']);
Route::delete('/Webhook/{webhook}', [WebhookController::class, 'destroy']);

/**
 * LANDING LINKS.
 */
Route::get('/LandingLink', [LandingLinkController::class, 'index']);
Route::post('/LandingLink', [LandingLinkController::class, 'store']);
Route::patch('/LandingLink/Reorder', [LandingLinkController::class, 'reorder']);
Route::get('/LandingLink/{landingLink}', [LandingLinkController::class, 'show']);
Route::put('/LandingLink/{landingLink}', [LandingLinkController::class, 'update']);
Route::patch('/LandingLink/{landingLink}', [LandingLinkController::class, 'patch']);
Route::delete('/LandingLink/{landingLink}', [LandingLinkController::class, 'destroy']);

/**
 * LANDING FEATURED ITEMS.
 */
Route::get('/LandingFeaturedItem', [LandingFeaturedItemController::class, 'index']);
Route::post('/LandingFeaturedItem', [LandingFeaturedItemController::class, 'store']);
Route::patch('/LandingFeaturedItem/Reorder', [LandingFeaturedItemController::class, 'reorder']);
Route::get('/LandingFeaturedItem/{landingFeaturedItem}', [LandingFeaturedItemController::class, 'show']);
Route::put('/LandingFeaturedItem/{landingFeaturedItem}', [LandingFeaturedItemController::class, 'update']);
Route::patch('/LandingFeaturedItem/{landingFeaturedItem}', [LandingFeaturedItemController::class, 'patch']);
Route::delete('/LandingFeaturedItem/{landingFeaturedItem}', [LandingFeaturedItemController::class, 'destroy']);

/**
 * MODERATION.
 */
Route::get('/Moderation', [ModerationController::class, 'list']);
Route::get('/Moderation::photo', [ModerationController::class, 'photo']);
Route::post('/Moderation::approve', [ModerationController::class, 'approve']);
Route::delete('/Moderation', [ModerationController::class, 'delete']);
Route::get('/Moderation::history', [ModerationController::class, 'history']);
Route::get('/Moderation::photoHistory', [ModerationController::class, 'photoHistory']);

/**
 * SETTINGS.
 */
Route::get('/Settings', [SettingsController::class, 'getAll']);
Route::get('/Settings::init', [SettingsController::class, 'getConfig']);
Route::post('/Settings::setConfigs', [SettingsController::class, 'setConfigs'])->middleware(['config_integrity']);
Route::get('/Settings::getLanguages', [SettingsController::class, 'getLanguages']);
Route::post('/Settings::setCSS', [SettingsController::class, 'setCSS']);
Route::post('/Settings::setJS', [SettingsController::class, 'setJS']);

/**
 * MAINTENANCE.
 */
Route::get('/Maintenance::cleaning', [Cleaning::class, 'check']);
Route::post('/Maintenance::cleaning', [Cleaning::class, 'do']);
Route::get('/Maintenance::jobs', [FixJobs::class, 'check']);
Route::post('/Maintenance::jobs', [FixJobs::class, 'do']);
Route::get('/Maintenance::tree', [FixTree::class, 'check']);
Route::get('/Maintenance::genSizeVariants', [GenSizeVariants::class, 'check']);
Route::post('/Maintenance::genSizeVariants', [GenSizeVariants::class, 'do']);
Route::get('/Maintenance::missingFileSize', [MissingFileSizes::class, 'check']);
Route::post('/Maintenance::missingFileSize', [MissingFileSizes::class, 'do']);
Route::post('/Maintenance::optimize', [Optimize::class, 'do']);
Route::post('/Maintenance::flushCache', [FlushCache::class, 'do']);
Route::post('/Maintenance::register', RegisterController::class);
Route::get('/Maintenance::fullTree', [FullTree::class, 'check']);
Route::post('/Maintenance::fullTree', [FullTree::class, 'do']);
Route::get('/Maintenance::countDuplicates', [DuplicateFinder::class, 'check']);
Route::get('/Maintenance::searchDuplicates', [DuplicateFinder::class, 'get']);
Route::get('/Maintenance::statisticsIntegrity', [StatisticsCheck::class, 'check']);
Route::post('/Maintenance::statisticsIntegrity', [StatisticsCheck::class, 'do']);
Route::get('/Maintenance::missingPalettes', [MissingPalettes::class, 'check']);
Route::post('/Maintenance::missingPalettes', [MissingPalettes::class, 'do']);
// Feature 132, FR-132-12: XMP data (Lightroom edit, label, rating) of photos imported before.
Route::get('/Maintenance::lightroomEdits', [LightroomEdits::class, 'check']);
Route::post('/Maintenance::lightroomEdits', [LightroomEdits::class, 'do']);
Route::post('/Maintenance::lightroomEditsRetry', [LightroomEdits::class, 'retry']);
Route::get('/Maintenance::purgeTrash', [PurgeTrash::class, 'check']);
Route::post('/Maintenance::purgeTrash', [PurgeTrash::class, 'do']);
Route::get('/Maintenance::oldOrders', [FlushOldOrders::class, 'check']);
Route::post('/Maintenance::oldOrders', [FlushOldOrders::class, 'do']);
Route::get('/Maintenance::fulfillOrders', [FulfillOrders::class, 'check']);
Route::post('/Maintenance::fulfillOrders', [FulfillOrders::class, 'do']);
Route::get('/Maintenance::fulfillPrecompute', [FulfillPreCompute::class, 'check']);
Route::post('/Maintenance::fulfillPrecompute', [FulfillPreCompute::class, 'do']);
Route::get('/Maintenance::flushQueue', [FlushQueue::class, 'check']);
Route::post('/Maintenance::flushQueue', [FlushQueue::class, 'do']);
Route::get('/Maintenance::backfillAlbumSizes', [BackfillAlbumSizes::class, 'check']);
Route::post('/Maintenance::backfillAlbumSizes', [BackfillAlbumSizes::class, 'do']);
Route::post('/Maintenance::recomputeBuckets', [RecomputeBuckets::class, 'do']);
Route::get('/Maintenance::recomputeTakenAtRange', [RecomputeTakenAtRange::class, 'check']);
Route::post('/Maintenance::recomputeTakenAtRange', [RecomputeTakenAtRange::class, 'do']);
Route::get('/Maintenance::resizeOriginals', [ResizeOriginals::class, 'check']);
Route::post('/Maintenance::resizeOriginals', [ResizeOriginals::class, 'do']);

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
	Route::get('/People', [PeopleController::class, 'index']);
	Route::get('/Person/{id}', [PeopleController::class, 'show']);
	Route::post('/Person', [PeopleController::class, 'store']);
	Route::patch('/Person/{id}', [PeopleController::class, 'update']);
	Route::delete('/Person/{id}', [PeopleController::class, 'destroy']);
	Route::post('/Person/{id}/claim', [PersonClaimController::class, 'claim']);
	Route::delete('/Person/{id}/claim', [PersonClaimController::class, 'unclaim']);
	Route::post('/Person/{id}/merge', [PersonClaimController::class, 'merge']);
	Route::post('/Person/claim-by-selfie', [SelfieClaimController::class, 'claimBySelfie'])
		->middleware(['throttle:5,1'])
		->withoutMiddleware(['content_type:json']);
	Route::get('/Person/{id}/photos', [PersonPhotosController::class, 'index']);

	/**
	 * AI VISION — FACES.
	 */
	Route::post('/Face/{id}/assign', [FaceController::class, 'assign']);
	Route::post('/Face/batch', [FaceController::class, 'batch']);
	Route::patch('/Face/{id}', [FaceController::class, 'toggleDismissed']);
	Route::delete('/Face/dismissed', [FaceController::class, 'destroyDismissed']);
	Route::get('/Photo/{id}/faces', [PhotoFacesController::class, 'show']);
	Route::get('/Face/maintenance', [FaceMaintenanceController::class, 'index']);
	Route::post('/Face/maintenance/batch-dismiss', [FaceMaintenanceController::class, 'batchDismiss']);
	Route::post('/Face/maintenance/batch-assign', [FaceMaintenanceController::class, 'batchAssign']);

	/**
	 * AI VISION — FACE DETECTION.
	 */
	Route::post('/FaceDetection/scan', [FaceDetectionController::class, 'scan']);
	Route::post('/FaceDetection/results', [FaceDetectionController::class, 'results'])->withoutMiddleware(['auth', 'gallery_password']);
	Route::post('/FaceDetection/bulk-scan', [FaceDetectionController::class, 'bulkScan']);
	Route::post('/FaceDetection/cluster-results', [FaceDetectionController::class, 'clusterResults'])->withoutMiddleware(['auth', 'gallery_password']);

	/**
	 * AI VISION — CLUSTER REVIEW.
	 */
	Route::get('/FaceDetection/clusters', [FaceClusterController::class, 'index']);
	Route::get('/FaceDetection/clusters/{label}/faces', [FaceClusterController::class, 'faces']);
	Route::post('/FaceDetection/clusters/{label}/assign', [FaceClusterController::class, 'assign']);
	Route::post('/FaceDetection/clusters/{label}/dismiss', [FaceClusterController::class, 'dismiss']);
	Route::post('/FaceDetection/clusters/{label}/uncluster', [FaceClusterController::class, 'uncluster']);

	/**
	 * AI VISION — NSFW DETECTION.
	 */
	Route::get('/Photo/{id}/nsfw-detections', [PhotoNsfwDetectionsController::class, 'show']);
	Route::post('/NsfwDetection/results', [NsfwDetectionController::class, 'results'])->withoutMiddleware(['auth', 'gallery_password']);
	// TODO: Those should require admin no ???
	Route::post('/NsfwDetection/bulk-scan', [NsfwDetectionController::class, 'bulkScan'])->middleware(['support:se']);
	Route::get('/NsfwDetection/config', [NsfwConfigController::class, 'show'])->middleware(['support:se']);
	Route::get('/NsfwDetection/findings', [NsfwFindingsController::class, 'index'])->middleware(['support:se']);
	Route::delete('/NsfwDetection/findings', [NsfwFindingsController::class, 'destroy'])->middleware(['support:se']);
	Route::delete('/NsfwDetection/findings/photos', [NsfwFindingsController::class, 'destroyByPhotos'])->middleware(['support:se']);

	/**
	 * AI VISION — MAINTENANCE.
	 */
	Route::get('/Maintenance::bulkScanFaces', [BulkScanFaces::class, 'check']);
	Route::post('/Maintenance::bulkScanFaces', [BulkScanFaces::class, 'do']);
	Route::get('/Maintenance::runFaceClustering', [RunFaceClustering::class, 'check']);
	Route::post('/Maintenance::runFaceClustering', [RunFaceClustering::class, 'do']);
	Route::get('/Maintenance::destroyDismissedFaces', [DestroyDismissedFaces::class, 'check']);
	Route::post('/Maintenance::destroyDismissedFaces', [DestroyDismissedFaces::class, 'do']);
	Route::get('/Maintenance::syncFaceEmbeddings', [SyncFaceEmbeddings::class, 'check']);
	Route::post('/Maintenance::syncFaceEmbeddings', [SyncFaceEmbeddings::class, 'do']);
	Route::get('/Maintenance::resetFaceScanStatus', [ResetFaceScanStatus::class, 'check']);
	Route::post('/Maintenance::resetFaceScanStatus', [ResetFaceScanStatus::class, 'do']);
	Route::get('/Maintenance::purgeOrphanFaceEmbeddings', [PurgeOrphanFaceEmbeddings::class, 'check']);
	Route::post('/Maintenance::purgeOrphanFaceEmbeddings', [PurgeOrphanFaceEmbeddings::class, 'do']);

	/**
	 * AI VISION — ALBUM PEOPLE.
	 */
	Route::get('/Album/{album_id}/people', [AlbumPeopleController::class, 'index']);
});
