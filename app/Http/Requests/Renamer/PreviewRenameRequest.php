<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Renamer;

use App\Contracts\Http\Requests\HasAlbumIds;
use App\Contracts\Http\Requests\HasPhotoIds;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Models\Album;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Request for previewing renamer rule application on photos/albums.
 */
class PreviewRenameRequest extends BaseApiRequest implements HasPhotoIds, HasAlbumIds
{
	/**
	 * @var string[]
	 */
	public protected(set) array $photo_ids = [];

	/**
	 * @var string[]
	 */
	public protected(set) array $album_ids = [];

	public string $album_id = '';
	public string $target = 'photos';
	public string $scope = 'current';

	/** @var int[] */
	public array $rule_ids = [];

	/**
	 * {@inheritDoc}
	 *
	 * At most one selector is set (see {@link PreviewRenameRequest::processValidatedValues()}),
	 * and it is the one the preview reads: no other identifier reaches the preview.
	 */
	public function authorize(): bool
	{
		// Explicit photo/album IDs (context menu path)
		if (count($this->photo_ids) > 0) {
			return Gate::check(PhotoPolicy::CAN_EDIT_ID, [Photo::class, $this->photo_ids]);
		}

		if (count($this->album_ids) > 0) {
			return Gate::check(AlbumPolicy::CAN_EDIT_ID, [AbstractAlbum::class, $this->album_ids]);
		}

		// Parent album (hero button path)
		if ($this->album_id !== '') {
			return Gate::check(AlbumPolicy::CAN_EDIT, [AbstractAlbum::class, Album::query()->findOrFail($this->album_id)]);
		}

		// Nothing selects what the target previews.
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['sometimes', 'string', new RandomIDRule(false)],
			'target' => ['required', Rule::in(['photos', 'albums'])],
			'scope' => ['required', Rule::in(['current', 'descendants'])],
			'rule_ids' => ['required', 'array', 'min:1'],
			'rule_ids.*' => ['integer'],
			RequestAttribute::PHOTO_IDS_ATTRIBUTE => ['sometimes', 'array'],
			RequestAttribute::PHOTO_IDS_ATTRIBUTE . '.*' => ['string', new RandomIDRule(false)],
			RequestAttribute::ALBUM_IDS_ATTRIBUTE => ['sometimes', 'array'],
			RequestAttribute::ALBUM_IDS_ATTRIBUTE . '.*' => ['string', new RandomIDRule(false)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->target = $values['target'];
		$this->scope = $values['scope'];
		$this->rule_ids = array_map(intval(...), $values['rule_ids']);

		// Keep only the selector the preview reads: the explicit IDs of the target,
		// or else the parent album. Photo IDs never select albums and album IDs
		// never select photos, so the other list is dropped.
		$this->photo_ids = $this->target === 'photos' ? ($values[RequestAttribute::PHOTO_IDS_ATTRIBUTE] ?? []) : [];
		$this->album_ids = $this->target === 'albums' ? ($values[RequestAttribute::ALBUM_IDS_ATTRIBUTE] ?? []) : [];
		$has_explicit_ids = count($this->photo_ids) > 0 || count($this->album_ids) > 0;
		$this->album_id = $has_explicit_ids ? '' : ($values[RequestAttribute::ALBUM_ID_ATTRIBUTE] ?? '');
	}
}
