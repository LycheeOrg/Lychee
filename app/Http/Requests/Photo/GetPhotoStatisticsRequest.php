<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasAlbum;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasAlbumTrait;
use App\Models\Album;
use App\Policies\AlbumPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Request for `GET /api/v3/Albums/{album_id}/Photos/statistics` (Feature 122,
 * FR-122-01, FR-122-06). Regular albums only: a smart album id fails
 * validation, a tag or person album id is not found. Same rights as
 * `Statistics::totalAlbumSpace` (logged in, album access; SE is checked by
 * the route middleware) plus the `features.v8` gate of the v3 photo tiers.
 */
class GetPhotoStatisticsRequest extends BaseApiRequest implements HasAlbum
{
	use HasAlbumTrait;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Auth::check() &&
			config('features.v8') === true &&
			Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function prepareForValidation(): void
	{
		/** @disregard */
		$this->merge([
			RequestAttribute::ALBUM_ID_ATTRIBUTE => $this->route(RequestAttribute::ALBUM_ID_ATTRIBUTE),
		]);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $album_id */
		$album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE];
		// Only the access check and the album id are needed: the default
		// eager loads (covers, thumb, owner, statistics) are dropped, the
		// base record keeps its access permissions, as in
		// AlbumFactory::findAbstractAlbumForAccessCheckOrFail().
		$this->album = Album::query()
			->setEagerLoads(['base_class' => fn (BelongsTo $query) => $query->without(['owner', 'statistics'])])
			->findOrFail($album_id);
	}
}
