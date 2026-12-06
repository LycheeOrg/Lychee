<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Session;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Exceptions\MagicLinkDisabledException;
use App\Http\Requests\BaseApiRequest;
use App\Rules\AlbumIDRule;
use App\Services\Auth\MagicLinkFeature;

/**
 * Asks for a magic sign-in link (Feature 130, API-130-01, FR-130-04).
 *
 * `album_id` is the album the login form was opened from; only its format is
 * checked, so the answer never tells whether an album exists.
 */
class RequestMagicLinkRequest extends BaseApiRequest
{
	public protected(set) string $email;
	public protected(set) ?string $album_id = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return resolve(MagicLinkFeature::class)->isActive() || throw new MagicLinkDisabledException();
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::EMAIL_ATTRIBUTE => ['required', 'string', 'email', 'max:100'],
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['sometimes', 'nullable', new AlbumIDRule(true)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->email = $values[RequestAttribute::EMAIL_ATTRIBUTE];
		$this->album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE] ?? null;
	}
}
