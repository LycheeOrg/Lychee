<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo;
use App\Exceptions\SecurePaths\InvalidPayloadException;
use App\Http\Controllers\Traits\ResolvesLocalImagePathTrait;
use App\Http\Requests\SecurePath\SecureImagePathRequest;
use App\Http\Responses\OffloadedFileResponse;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves `/image/{path}` on v8 instances (Feature 121, FR-121-07).
 *
 * The path is always encrypted: it is decrypted, checked against the local
 * images disk, and the file is served. The request checks the temporary-link
 * code ({@see SecureImagePathRequest}); there is no Laravel signature and no
 * gate on the link settings, since only the server can build a payload that
 * decrypts. Instances with v8 off use {@see SecurePathControllerLegacy}.
 *
 * With `features.x-accel-redirect` on, the web server sends the bytes
 * (Feature 127, ADR-127-01).
 */
class SecurePathController extends Controller
{
	use ResolvesLocalImagePathTrait;

	public function __construct(
		protected DockerVersionInfo $docker_version_info,
	) {
	}

	public function __invoke(SecureImagePathRequest $request, string $path): BinaryFileResponse
	{
		try {
			$decrypted_path = Crypt::decryptString($path);
		} catch (DecryptException) {
			throw new InvalidPayloadException();
		}

		return new OffloadedFileResponse($this->resolveLocalImagePath($decrypted_path));
	}
}
