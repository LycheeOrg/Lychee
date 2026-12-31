<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

return [
	/*
	|--------------------------------------------------------------------------
	| Driver prefix
	|--------------------------------------------------------------------------
	|
	| Each connection below is registered as a Socialite driver named
	| "{prefix}{connection}". Lychee uses the driver name as the name of the
	| provider: it is the value of its case in App\Enum\OauthProvidersType,
	| part of the callback URL (/auth/{driver}/redirect), the label of the
	| login button and the value of oauth_credentials.provider.
	|
	| The package publishes 'oidc_'. Lychee sets no prefix, so that the 'oidc'
	| connection is Socialite::driver('oidc'). A connection must therefore not
	| take the name of a provider of config/services.php.
	|
	*/

	'driver_prefix' => '',

	/*
	|--------------------------------------------------------------------------
	| Connections
	|--------------------------------------------------------------------------
	|
	| One entry per issuer. The package copies each of them to
	| services.{driver}, where Socialite and the list of available providers
	| read it. A connection without client_id is not offered at login.
	|
	| Common keys (the README of socialiteproviders/openidconnect has them all):
	|
	| base_url        The issuer URL; /.well-known/openid-configuration is
	|                 appended for discovery. https is required except for
	|                 loopback hosts.
	| scopes          Replace the default 'openid email profile'.
	| verify_jwt      Verify id_token signatures (default true).
	| jwt_public_key  PEM alternative to the discovered JWKS.
	| jwt_algorithm   Pin the accepted signing algorithm(s).
	| issuer          Override the expected `iss` claim.
	| proxy           Proxy for calls to the IdP, in Guzzle's format.
	| guzzle          Other Guzzle request options for calls to the IdP
	|                 (headers, verify, ...); the timeout and proxy keys win.
	| issuer_validator  Class implementing IssuerValidator, for issuer shapes
	|                 the default strict comparison cannot express (built-in
	|                 providers set this where their IdP needs it).
	| provider        Which Provider class drives this connection: a built-in
	|                 shorthand (entra, keycloak, auth0, okta, google,
	|                 telegram) or the name of any Provider subclass.
	|                 Built-ins derive config from friendlier keys (tenant,
	|                 server_url + realm, domain); your explicit values always
	|                 win.
	|
	| A new connection also needs its case in App\Enum\OauthProvidersType and
	| its icons: see docs/specs/2-how-to/add-oauth-provider.md.
	|
	*/

	'connections' => [
		// Any issuer that serves a discovery document.
		'oidc' => [
			'base_url' => env('OIDC_BASE_URL'),
			'client_id' => env('OIDC_CLIENT_ID'),
			'client_secret' => env('OIDC_CLIENT_SECRET'),
			'redirect' => env('OIDC_REDIRECT_URI', '/auth/oidc/redirect'),
		],
	],
];
