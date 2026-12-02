<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use Illuminate\Support\Facades\Gate;

/**
 * Request for `GET /api/v3/Albums/{album_id}/Photos/placeholders` (Feature
 * 124, FR-124-01): the album resolves and authorizes exactly as for
 * {@see GetPhotoRatiosRequest}. Optional `bucket_ids[]` scope (as the ratios
 * tier) and an optional `offset`/`limit` slice of that scope in display
 * order, at most {@see self::MAX_LIMIT} photos.
 */
class GetPhotoPlaceholdersRequest extends BaseApiRequest implements HasAbstractAlbum
{
	public const MAX_LIMIT = 1000;

	public protected(set) ?AbstractAlbum $album = null;

	/** @var string[]|null */
	public protected(set) ?array $bucket_ids = null;
	public protected(set) int $offset = 0;
	public protected(set) ?int $limit = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return config('features.v8') === true &&
			Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new AlbumIDRule(false)],
			RequestAttribute::BUCKET_IDS_ATTRIBUTE => ['sometimes', 'array', 'max:300'],
			RequestAttribute::BUCKET_IDS_ATTRIBUTE . '.*' => ['required', 'string'],
			RequestAttribute::OFFSET_ATTRIBUTE => ['sometimes', 'integer', 'min:0'],
			RequestAttribute::LIMIT_ATTRIBUTE => ['sometimes', 'integer', 'min:1', 'max:' . self::MAX_LIMIT],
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
		$this->album = $this->album_factory->findAbstractAlbumOrFail($album_id, false);

		/** @var string[]|null $bucket_ids */
		$bucket_ids = $values[RequestAttribute::BUCKET_IDS_ATTRIBUTE] ?? null;
		$this->bucket_ids = $bucket_ids;

		$this->offset = intval($values[RequestAttribute::OFFSET_ATTRIBUTE] ?? 0);

		$limit = $values[RequestAttribute::LIMIT_ATTRIBUTE] ?? null;
		$this->limit = $limit === null ? null : intval($limit);
	}
}
