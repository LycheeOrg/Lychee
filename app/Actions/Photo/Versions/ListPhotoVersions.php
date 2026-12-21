<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Enum\SizeVariantType;
use App\Http\Resources\Models\PhotoVersionResource;
use App\Http\Resources\Models\PhotoVersionsResource;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Feature 134 (FR-134-15, API-134-01): the versions of a photo, current first.
 *
 * A version is listed when it has an original; pending sets are not versions.
 * Versions share the photo's media kind (FR-134-02), so the photo tells which
 * file of each version the comparison shows (FR-134-19). The list also tells
 * whether the reader may upload a version (FR-134-20), for the drawer.
 */
class ListPhotoVersions
{
	public function __construct(
		private readonly VersionUploadRight $upload_right,
	) {
	}

	public function do(Photo $photo, ?User $user): PhotoVersionsResource
	{
		$photo_id = $photo->id;
		$is_video = $photo->isVideo();
		$is_image = $photo->isPhoto();
		$versions = SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '>=', SizeVariant::CURRENT_VERSION)
			->orderBy('version')
			->get()
			->groupBy('version')
			->map(fn (Collection $variants, int $version): ?PhotoVersionResource => self::versionOf($photo_id, $version, $variants, $is_video, $is_image))
			->filter()
			->values()
			->all();

		return new PhotoVersionsResource($photo_id, $this->upload_right->allows($user, $photo), $versions);
	}

	/**
	 * @param Collection<int,SizeVariant> $variants
	 */
	private static function versionOf(string $photo_id, int $version, Collection $variants, bool $is_video, bool $is_image): ?PhotoVersionResource
	{
		$by_type = $variants->keyBy(fn (SizeVariant $variant): int => $variant->type->value);
		$original = $by_type->get(SizeVariantType::ORIGINAL->value);
		if ($original === null) {
			return null;
		}

		return new PhotoVersionResource(
			size_variant_id: $original->id,
			version: $version,
			is_current: $version === SizeVariant::CURRENT_VERSION,
			width: $original->width,
			height: $original->height,
			filesize: $original->filesize,
			has_raw: $by_type->has(SizeVariantType::RAW->value),
			thumb_url: $by_type->has(SizeVariantType::THUMB->value) ? self::fileUrl($photo_id, $version, SizeVariantType::THUMB) : null,
			compare_variant: self::compareVariantOf($by_type->has(SizeVariantType::MEDIUM->value), $is_video, $is_image)?->name(),
		);
	}

	/**
	 * FR-134-15: the file of a version the comparison shows, the photo view's
	 * own rule (`imageViewModeOf`): nothing for a video, else the medium, else
	 * the original of an image; a RAW or PDF without a medium has nothing.
	 */
	public static function compareVariantOf(bool $has_medium, bool $is_video, bool $is_image): ?SizeVariantType
	{
		return match (true) {
			$is_video => null,
			$has_medium => SizeVariantType::MEDIUM,
			$is_image => SizeVariantType::ORIGINAL,
			default => null,
		};
	}

	/**
	 * The version file route (API-134-02).
	 */
	public static function fileUrl(string $photo_id, int $version, SizeVariantType $type): string
	{
		return url('/api/v3/Photo/' . $photo_id . '/versions/' . $version . '/' . $type->name());
	}
}
