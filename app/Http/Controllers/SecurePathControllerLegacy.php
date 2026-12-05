<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo;
use App\Exceptions\SecurePaths\InvalidPayloadException;
use App\Exceptions\SecurePaths\InvalidSignatureException;
use App\Exceptions\SecurePaths\SignatureExpiredException;
use App\Http\Controllers\Traits\ResolvesLocalImagePathTrait;
use App\Http\Requests\SecurePath\SecurePathRequest;
use App\Http\Responses\OffloadedFileResponse;
use App\Services\UrlGenerator;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves `/image/{path}` on instances with v8 off (Feature 121, FR-121-07).
 *
 * Checks the Laravel signature when a temporary link applies, decrypts the
 * path when secure links are on, then serves the file. v8 instances use
 * {@see SecurePathController} instead.
 *
 * With `features.x-accel-redirect` on, the web server sends the bytes
 * (Feature 127, ADR-127-01).
 */
class SecurePathControllerLegacy extends Controller
{
	use ResolvesLocalImagePathTrait;

	public function __construct(
		protected DockerVersionInfo $docker_version_info,
	) {
	}

	public function __invoke(SecurePathRequest $request, ?string $path): BinaryFileResponse
	{
		$url_generator = new UrlGenerator($request->configs());

		// First we verify that the request has not expired.
		if (!$url_generator->shouldNotUseSignedUrl() && !$this->signatureHasNotExpired($request)) {
			throw new SignatureExpiredException();
		}

		// Then we verify that the request has a valid signature.
		if (!$url_generator->shouldNotUseSignedUrl() && !$request->hasValidSignature()) {
			Log::error('Invalid signature for secure path request. Verify that the url generated for the image match.', [
				'candidate url' => $this->getUrl($request),
			]);
			throw new InvalidSignatureException();
		}

		if ($request->configs()->getValueAsBool('secure_image_link_enabled')) {
			try {
				$path = Crypt::decryptString($path);
			} catch (DecryptException) {
				throw new InvalidPayloadException();
			}
		}

		return new OffloadedFileResponse($this->resolveLocalImagePath($path));
	}

	private function getUrl(Request $request): string
	{
		$ignore_query = ['signature'];

		$query_string = '';
		$query_string = new Collection(explode('&', (string) $request->server->get('QUERY_STRING')))
			->reject(fn ($parameter) => in_array(Str::before($parameter, '='), $ignore_query, true))
			->join('&');

		return rtrim($request->url() . '?' . $query_string, '?');
	}

	/**
	 * Determine if the expires timestamp from the given request is not from the past.
	 *
	 * @param \Illuminate\Http\Request $request
	 *
	 * @return bool
	 */
	private function signatureHasNotExpired(Request $request)
	{
		/** @var int|null $expires */
		$expires = $request->query('expires') !== null ? intval($request->query('expires'), 10) : null;

		return !($expires !== null && $expires !== '' && Carbon::now()->getTimestamp() > $expires);
	}
}
