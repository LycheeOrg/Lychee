<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Renamer;

use App\Http\Resources\Models\RenamerPreviewResource;
use App\Metadata\Renamer\PhotoRenamer;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumQueryPolicy;
use Illuminate\Support\Collection;

class PreviewPhotos
{
	private const int CHUNK_SIZE = 100;

	public function __construct(
		private readonly AlbumQueryPolicy $album_query_policy,
	) {
	}

	/**
	 * Preview renamer rule application on photos.
	 *
	 * The caller authorizes $photo_ids or $album_id. With the descendants scope,
	 * only the photos of the sub-albums $user may edit are previewed.
	 *
	 * @param User          $user      The user
	 * @param array<int>    $rule_ids  The rule IDs to apply
	 * @param array<string> $photo_ids Explicit photo IDs (if provided)
	 * @param string        $album_id  Album ID for scope-based preview
	 * @param string        $scope     'current' or 'descendants'
	 *
	 * @return Collection<int,RenamerPreviewResource>
	 */
	public function execute(
		User $user,
		array $rule_ids,
		array $photo_ids = [],
		string $album_id = '',
		string $scope = 'current',
	): Collection {
		// Without a selection there is nothing to preview: never fall back to all photos.
		if (count($photo_ids) === 0 && $album_id === '') {
			return collect();
		}

		$renamer = new PhotoRenamer($user->id, $rule_ids);
		$changes = [];

		// Resolve photos: explicit IDs or by album_id + scope
		$query = Photo::query();
		if (count($photo_ids) > 0) {
			$query->whereIn('id', $photo_ids);
		} elseif ($album_id !== '') {
			if ($scope === 'descendants') {
				$parent = Album::query()->findOrFail($album_id);
				$descendants = Album::query()
					->where('_lft', '>=', $parent->_lft)
					->where('_rgt', '<=', $parent->_rgt);
				$this->album_query_policy->appendEditableCondition($descendants, $user);
				$descendant_ids = $descendants->pluck('id');
				$query->whereHas('albums', function ($q) use ($descendant_ids): void {
					$q->whereIn('albums.id', $descendant_ids);
				});
			} else {
				$query->whereHas('albums', function ($q) use ($album_id): void {
					$q->where('albums.id', $album_id);
				});
			}
		}

		$query->chunkById(self::CHUNK_SIZE, function (Collection $photos) use ($renamer, &$changes): void {
			foreach ($photos as $photo) {
				$new_title = $renamer->handle($photo->title);
				if ($new_title !== $photo->title) {
					$changes[] = new RenamerPreviewResource($photo->id, $photo->title, $new_title);
				}
			}
		});

		return collect($changes);
	}
}
