<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Enum\OauthProvidersType;
use App\Facades\Helpers;
use App\Http\Middleware\ReadOnlyStartSession;
use App\Http\Middleware\VerifyCsrfToken;
use Dedoc\Scramble\Scramble;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::middleware(['rss_feed_meta'])->group(function (): void {
	Route::feeds();
});

Route::get('/up', function (): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View {
	Event::dispatch(new DiagnosingHealth());

	return view('health-up');
})->withoutMiddleware(['admin_user:set']); // We do not require an admin user fot the health check, as it may be used to check if the application is up before any users are created.

Route::get('/octane-health', function () {
	$status = [
		'status' => 'healthy',
		'memory' => memory_get_usage(true) / 1024 / 1024 . ' MB',
		'memory_limit' => ini_get('memory_limit'),
		'db_connected' => DB::connection()->getPdo() !== null,
		'warning' => null,
	];

	// Check for memory pressure
	if (memory_get_usage(true) > 0.8 * Helpers::convertSize(ini_get('memory_limit'))) {
		$status['status'] = 'warning';
		$status['warning'] = 'High memory usage';
	}

	return response()->json($status);
});

Route::get('setup-admin', VueController::class)->name('admin-setup')
	->withoutMiddleware(['admin_user:set'])
	->middleware(['admin_user:unset', 'migration:complete']);

Route::get('/', VueController::class)->name('home')->middleware(['migration:complete']);
Route::get('/home', VueController::class)->name('homepage')->middleware(['migration:complete']);
Route::get('/flow/{albumId?}/{photoId?}', [VueController::class, 'gallery'])->name('flow')->middleware(['migration:complete', 'unlock_with_password', 'resolve_album_slug']);
Route::get('/gallery/{albumId?}/{photoId?}', [VueController::class, 'gallery'])->name('gallery')->middleware(['migration:complete', 'magic_link_login', 'legacy_id_redirect', 'unlock_with_password', 'resolve_album_slug']);
Route::get('/frame/{albumId?}', [VueController::class, 'gallery'])->name('frame')->middleware(['migration:complete', 'resolve_album_slug']);
Route::get('/map/{albumId?}', [VueController::class, 'gallery'])->name('map')->middleware(['migration:complete', 'resolve_album_slug']);
Route::get('/search/{albumId?}/{photoId?}', [VueController::class, 'gallery'])->name('search')->middleware(['migration:complete', 'resolve_album_slug']);
Route::get('/timeline/{date?}/{photoId?}', VueController::class)->name('timeline')->middleware(['migration:complete']);
Route::get('/profile', VueController::class)->name('profile')->middleware(['migration:complete', 'login_required:always']);
Route::get('/sharing', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/tags', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/tag/{tagId}/{photoId?}', VueController::class)->middleware(['migration:complete']);
Route::get('/diagnostics', VueController::class)->middleware(['migration:complete']);
Route::get('/statistics', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/insights', VueController::class)->middleware(['migration:complete', 'login_required:always']);
// Public insights (Feature 135): guests too, the API decides.
Route::get('/insights/public', VueController::class)->middleware(['migration:complete']);
Route::get('/people/{cluster?}', VueController::class)->middleware(['migration:complete', 'feature:ai-vision']);
Route::get('/changelogs', VueController::class)->middleware(['migration:complete']);
Route::get('/login', VueController::class)->middleware(['migration:complete']);
Route::get('/register', VueController::class)->name('register')->middleware(['migration:complete']);
Route::get('/bulk-album-edit', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/settings/{tab?}', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('admin/shop/sizes', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/users', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/user-groups', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/contact-messages', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/webhooks', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/moderation', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/watermark', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/purchasables', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/jobs', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/maintenance/{faces?}', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/nsfw-config', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/nsfw-findings', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/design', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/landing-config', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/site-images', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/admin/gallery-sizes', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/permissions', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/fixTree', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/duplicatesFinder', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/renamerRules', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/contact', VueController::class)->middleware(['migration:complete']);
Route::get('/orders', VueController::class)->middleware(['migration:complete', 'login_required:always']);
Route::get('/order/{orderId}/{transactionId?}', VueController::class)->middleware(['migration:complete']);
Route::get('/basket', VueController::class)->middleware(['migration:complete']);
Route::get('/checkout/completed', VueController::class)->middleware(['migration:complete'])->name('shop.checkout.complete');
Route::get('/checkout/failed', VueController::class)->middleware(['migration:complete'])->name('shop.checkout.failed');
Route::get('/checkout/cancelled', VueController::class)->middleware(['migration:complete'])->name('shop.checkout.cancelled');
Route::get('/checkout/{step?}', VueController::class)->middleware(['migration:complete']);

Route::match(['get', 'post'], '/migrate', [Admin\MigrateController::class, 'migrate'])
	->name('migrate')
	->middleware(['throttle:10,1,migrate', 'migration:incomplete']);

Route::get('/auth/{provider}/redirect', [OauthController::class, 'redirected'])->whereIn('provider', OauthProvidersType::values());
Route::get('/auth/{provider}/authenticate', [OauthController::class, 'authenticate'])->name('oauth-authenticate')->whereIn('provider', OauthProvidersType::values());
Route::get('/auth/{provider}/register', [OauthController::class, 'register'])->name('oauth-register')->whereIn('provider', OauthProvidersType::values());

// We need to register this manually.
Scramble::registerUiRoute(path: 'docs/api')->name('scramble.docs.ui');

Route::match(['get', 'post'], '/api/v1/{path}', fn (): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View => view('error.v1-is-dead'))
	->where('path', '.*')
	->middleware(['migration:complete']);

// One request per image: skip the installation/admin-user checks, read the
// session without writing it back, and issue no cookie (session, XSRF-TOKEN).
// v8 serves encrypted paths with the temporary-link code, other instances keep
// Laravel signed URLs (Feature 121, FR-121-07). Chosen when routes load: rebuild
// the route cache after toggling V8_ENABLED.
Route::get('image/{path}', config('features.v8') === true ? SecurePathController::class : SecurePathControllerLegacy::class)
	->name('image')
	->where('path', '.*')
	->withoutMiddleware([
		'installation:complete',
		'admin_user:set',
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ShareErrorsFromSession::class,
		VerifyCsrfToken::class,
	])
	->middleware(ReadOnlyStartSession::class);

// Probe file of the X-Accel-Redirect Diagnostics check (Feature 127,
// FR-127-11): signed relative URL only, no session and no cookie.
Route::get('x-accel-probe', XAccelProbeController::class)
	->name('x-accel-probe')
	->withoutMiddleware([
		'installation:complete',
		'admin_user:set',
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ShareErrorsFromSession::class,
		VerifyCsrfToken::class,
	])
	->middleware(ValidateSignature::relative());

Route::get('/.well-known/appspecific/com.chrome.devtools.json', fn () => response()->noContent());

// This route must be defined last because it is a catch all.
Route::match(['get', 'post'], '{path}', HoneyPotController::class)->where('path', '.*');
