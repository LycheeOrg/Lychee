<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\SecurePath;

use App\Exceptions\UnauthenticatedException;
use App\Http\Requests\BaseApiRequest;
use App\Services\TemporaryLinkSigner;
use Illuminate\Support\Facades\Auth;

/**
 * `/image/{path}` on v8 (Feature 121, FR-121-07).
 *
 * When a temporary link applies to the viewer, the request must carry the
 * current {@see TemporaryLinkSigner} code, in the `X-Mac` header or the
 * `x-mac` query parameter (the header wins). No Laravel signature.
 */
class SecureImagePathRequest extends BaseApiRequest
{
	public const MAC_HEADER = 'X-Mac';
	public const MAC_QUERY = 'x-mac';

	private const string MAC_ATTRIBUTE = 'temporary_link_mac';

	private ?string $mac = null;

	public function authorize(): bool
	{
		$signer = resolve(TemporaryLinkSigner::class);

		return !$signer->isRequiredFor(Auth::user()) || ($this->mac !== null && $signer->verify($this->mac));
	}

	/**
	 * A missing or stale code is a missing credential, for guests and users alike.
	 */
	protected function failedAuthorization(): void
	{
		throw new UnauthenticatedException();
	}

	public function rules(): array
	{
		return [
			self::MAC_ATTRIBUTE => ['nullable', 'string'],
		];
	}

	protected function prepareForValidation(): void
	{
		$this->merge([
			self::MAC_ATTRIBUTE => $this->header(self::MAC_HEADER) ?? $this->query(self::MAC_QUERY),
		]);
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		$this->mac = $values[self::MAC_ATTRIBUTE] ?? null;
	}
}
