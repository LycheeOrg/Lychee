<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	/*
	|--------------------------------------------------------------------------
	| Official C2PA trust lists (Feature 138, FR-138-07)
	|--------------------------------------------------------------------------
	|
	| `php artisan lychee:c2pa_trust_refresh` downloads these two PEM files
	| and stores them, one after the other, in the refreshed anchors file.
	| Point them to a mirror on a network that cannot reach GitHub.
	*/
	'trust_list_url' => env('C2PA_TRUST_LIST_URL', 'https://raw.githubusercontent.com/c2pa-org/conformance-public/main/trust-list/C2PA-TRUST-LIST.pem'),
	'tsa_trust_list_url' => env('C2PA_TSA_TRUST_LIST_URL', 'https://raw.githubusercontent.com/c2pa-org/conformance-public/main/trust-list/C2PA-TSA-TRUST-LIST.pem'),

	/*
	| Seconds a download of a trust list may take, and bytes it may weigh.
	*/
	'refresh_timeout' => 30,
	'refresh_max_bytes' => 2 * 1024 * 1024,

	/*
	|--------------------------------------------------------------------------
	| Validator (Feature 138, D6)
	|--------------------------------------------------------------------------
	|
	| Seconds one run of c2patool may take before the file is recorded as
	| a timeout.
	*/
	'validation_timeout' => (int) env('C2PA_VALIDATION_TIMEOUT', 60),

	/*
	| Page c2patool is downloaded from, named by Diagnostics when the tool is
	| missing (FR-138-17). Lychee only shows this address and requests nothing
	| from it: point it to a mirror on a network that cannot reach GitHub.
	*/
	'c2patool_releases_url' => env('C2PATOOL_RELEASES_URL', 'https://github.com/contentauth/c2pa-rs/releases'),

	/*
	| Where the refreshed official anchors are written (D14). The snapshot
	| under resources/c2pa/trust is used while this file does not exist.
	*/
	'refreshed_anchors_path' => storage_path('app/c2pa/official-anchors.pem'),
];
