<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http;

use App\Http\Middleware\AcceptContentType;
use App\Http\Middleware\AdminUserStatus;
use App\Http\Middleware\ApiSecureHeaders;
use App\Http\Middleware\CacheControl;
use App\Http\Middleware\ConfigIntegrity;
use App\Http\Middleware\ContentType;
use App\Http\Middleware\DisableCSP;
use App\Http\Middleware\EnsureJsonErrorResponses;
use App\Http\Middleware\FeatureEnabled;
use App\Http\Middleware\FixStatusCode;
use App\Http\Middleware\GalleryPasswordRequired;
use App\Http\Middleware\InstallationStatus;
use App\Http\Middleware\Latency;
use App\Http\Middleware\LegacyLocalIdRedirect;
use App\Http\Middleware\LoginRequired;
use App\Http\Middleware\LoginWithMagicLink;
use App\Http\Middleware\McpAccess;
use App\Http\Middleware\MigrationStatus;
use App\Http\Middleware\ReadOnlyStartSession;
use App\Http\Middleware\ResolveAlbumSlug;
use App\Http\Middleware\ResolveConfigs;
use App\Http\Middleware\ResolveVerify;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetRssFeedMeta;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\UnlockWithPassword;
use App\Http\Middleware\VerifyCsrfToken;
use Bepsvpt\SecureHeaders\SecureHeadersMiddleware;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LycheeVerify\Http\Middleware\VerifySupporterStatus;

class Kernel extends HttpKernel
{
	/**
	 * The application's global HTTP middleware stack.
	 *
	 * These middlewares are run during every request to your application.
	 *
	 * @var array<int,string>
	 */
	protected $middleware = [
		FixStatusCode::class,
		TrustProxies::class,
		PreventRequestsDuringMaintenance::class,
		ValidatePostSize::class,
		TrimStrings::class,
		ConvertEmptyStringsToNull::class,
		SecureHeadersMiddleware::class,
	];

	/**
	 * The priority-sorted list of middleware.
	 *
	 * Laravel's default list, plus {@see Middleware\ReadOnlyStartSession}
	 * right after `StartSession`, so it always runs before `AuthenticateSession`.
	 *
	 * The config, verification and locale middleware come first, as the
	 * groups list them (ADR-102-02).
	 *
	 * @var array<int,string>
	 */
	protected $middlewarePriority = [
		ResolveConfigs::class,
		ResolveVerify::class,
		SetLocale::class,
		HandlePrecognitiveRequests::class,
		EncryptCookies::class,
		AddQueuedCookiesToResponse::class,
		StartSession::class,
		ReadOnlyStartSession::class,
		ShareErrorsFromSession::class,
		AuthenticatesRequests::class,
		ThrottleRequests::class,
		ThrottleRequestsWithRedis::class,
		AuthenticatesSessions::class,
		SubstituteBindings::class,
		Authorize::class,
	];

	/**
	 * The application's route middleware groups.
	 *
	 * @var array<string,array<int,string>>
	 */
	protected $middlewareGroups = [
		'web' => [
			ResolveConfigs::class,
			ResolveVerify::class,
			SetLocale::class,
			'installation:complete',
			'admin_user:set',
			'accept_content_type:html',
			EncryptCookies::class,
			AddQueuedCookiesToResponse::class,
			StartSession::class,
			AuthenticateSession::class,
			ShareErrorsFromSession::class,
			VerifyCsrfToken::class,
			SubstituteBindings::class,
			DisableCSP::class,
		],

		'web-admin' => [
			ResolveConfigs::class,
			ResolveVerify::class,
			SetLocale::class,
			'accept_content_type:html',
			EncryptCookies::class,
			AddQueuedCookiesToResponse::class,
			StartSession::class,
			AuthenticateSession::class,
			ShareErrorsFromSession::class,
			VerifyCsrfToken::class,
			SubstituteBindings::class,
			DisableCSP::class,
		],

		'embed' => [
			ResolveConfigs::class,
			ResolveVerify::class,
			SetLocale::class,
			ApiSecureHeaders::class,
			HandleCors::class,
		],

		// Feature 125 (ADR-125-01): MCP server, session-less, bearer token only.
		// The read tools bridge the v3 listing requests, which need v8.
		'mcp' => [
			ResolveConfigs::class,
			ResolveVerify::class,
			'installation:complete',
			'feature:mcp',
			'feature:v8',
		],

		// Feature 117 (ADR-117-01): session-less, any Accept header.
		'sitemap' => [
			ResolveConfigs::class,
			'installation:complete',
		],

		'web-install' => [
			ResolveConfigs::class,
			'accept_content_type:html',
			'installation:incomplete',
		],

		'api' => [
			ResolveConfigs::class,
			ResolveVerify::class,
			SetLocale::class,
			ApiSecureHeaders::class,
			'accept_content_type:json',
			'content_type:json',
			EncryptCookies::class,
			AddQueuedCookiesToResponse::class,
			StartSession::class,
			AuthenticateSession::class,
			ShareErrorsFromSession::class,
			VerifyCsrfToken::class,
			'gallery_password',
			SubstituteBindings::class,
			Latency::class,
			ResolveAlbumSlug::class,
		],
	];

	/**
	 * The application's route middleware.
	 *
	 * These middlewares may be assigned to groups or used individually.
	 *
	 * @var array<string, string>
	 */
	protected $middlewareAliases = [
		'installation' => InstallationStatus::class,
		'admin_user' => AdminUserStatus::class,
		'migration' => MigrationStatus::class,
		'content_type' => ContentType::class,
		'accept_content_type' => AcceptContentType::class,
		'json_errors' => EnsureJsonErrorResponses::class,
		'throttle' => ThrottleRequests::class,
		'login_required' => LoginRequired::class,
		'gallery_password' => GalleryPasswordRequired::class,
		'cache_control' => CacheControl::class,
		'support' => VerifySupporterStatus::class,
		'config_integrity' => ConfigIntegrity::class,
		'unlock_with_password' => UnlockWithPassword::class,
		'magic_link_login' => LoginWithMagicLink::class,
		'resolve_album_slug' => ResolveAlbumSlug::class,
		'legacy_id_redirect' => LegacyLocalIdRedirect::class,
		'feature' => FeatureEnabled::class,
		'mcp_access' => McpAccess::class,
		'rss_feed_meta' => SetRssFeedMeta::class,
	];
}
