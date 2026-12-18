<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Comment;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Requests\BaseApiRequest;
use App\Models\User;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * `GET /Comments` (Feature 133, FR-133-12, API-133-04): every stored
 * comment, for admins (D20), optionally of one album.
 */
class ListCommentsRequest extends BaseApiRequest
{
	public protected(set) ?string $album_id = null;
	public protected(set) int $page = 1;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();

		return config('features.v8') === true && $user?->may_administrate === true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['sometimes', 'nullable', new RandomIDRule(true), Rule::exists('albums', 'id')],
			'page' => ['sometimes', 'integer', 'min:1'],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE] ?? null;
		$this->page = intval($values['page'] ?? 1);
	}
}
