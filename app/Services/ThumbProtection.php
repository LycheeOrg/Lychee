<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Actions\Photo\StructOfArrays\ResolvesPhotoGrants;
use App\Assets\ProtectedPhoto;
use App\Contracts\Models\AbstractAlbum;
use App\Models\Extensions\Thumb;
use App\Models\User;
use App\Services\Image\FileExtensionService;

/**
 * Which album covers are protected for the viewer of this request (Feature
 * 121, FR-121-08 C2): request-scoped, keyed by photo id.
 *
 * A response that lists albums decides once for all of their covers, in one
 * grants query ({@see self::decideForAlbums()}). A cover nobody decided on
 * counts as protected, so its URL hides the path: a forgotten call site costs
 * a PHP request, never a readable path.
 */
final class ThumbProtection
{
	/** @var array<string,bool> photo id → protected */
	private array $decided = [];

	public function __construct(
		private readonly ResolvesPhotoGrants $resolve_photo_grants,
		private readonly FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * @param iterable<AbstractAlbum> ...$album_lists albums whose covers the response shows
	 */
	public function decideForAlbums(?User $user, iterable ...$album_lists): void
	{
		$thumbs = [];
		foreach ($album_lists as $albums) {
			foreach ($albums as $album) {
				$thumbs[] = $album->thumb;
			}
		}

		$this->decide($thumbs, $user);
	}

	/**
	 * @param array<int,Thumb|null> $thumbs
	 */
	public function decide(array $thumbs, ?User $user): void
	{
		// Without v8 the URLs ignore protection (N7): no query.
		if (config('features.v8') !== true) {
			return;
		}

		$covers = collect($thumbs)->filter(fn (?Thumb $thumb): bool => $thumb !== null)->values();
		$should_downgrade = $this->resolve_photo_grants->downgradeMap(
			$covers->map(fn (Thumb $thumb): object => (object) ['id' => $thumb->id, 'owner_id' => $thumb->owner_id ?? 0]),
			$user,
		);

		foreach ($covers as $thumb) {
			$this->decided[$thumb->id] = ProtectedPhoto::isProtected(
				$should_downgrade[$thumb->id] ?? true,
				$this->file_extension_service->isSupportedVideoMimeType($thumb->mime_type),
				$thumb->has_medium,
			);
		}
	}

	public function isProtected(string $photo_id): bool
	{
		return $this->decided[$photo_id] ?? true;
	}
}
