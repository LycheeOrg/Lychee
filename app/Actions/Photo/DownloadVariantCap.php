<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Actions\Photo\StructOfArrays\ResolvesPhotoGrants;
use App\Assets\ProtectedPhoto;
use App\Enum\DownloadVariantType;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Collection;

/**
 * With `download_follows_full_photo_access` on, a download gives no more than
 * the photo view: a user without full photo access gets the largest medium
 * size instead of the original, the RAW file or the live photo video.
 *
 * A video, or a photo without a medium size, is shown in its original,
 * so its original is downloaded (see {@see ProtectedPhoto::isProtected()}).
 */
readonly class DownloadVariantCap
{
	private const array OVER_CAP = [
		DownloadVariantType::RAW,
		DownloadVariantType::ORIGINAL,
		DownloadVariantType::LIVEPHOTOVIDEO,
	];

	public function __construct(
		private ResolvesPhotoGrants $resolve_photo_grants,
		private ConfigManager $config_manager,
	) {
	}

	/**
	 * Keyed by photo id: true when the downloads of the photo are capped for the user,
	 * that is when the photo view downgrades it. Empty, and no query, when the setting is off.
	 *
	 * @param Collection<int,Photo> $photos
	 *
	 * @return array<string,bool>
	 */
	public function cappedMap(Collection $photos, ?User $user): array
	{
		if (!$this->config_manager->getValueAsBool('download_follows_full_photo_access')) {
			return [];
		}

		return $this->resolve_photo_grants->downgradeMap($photos, $user);
	}

	/**
	 * The variant to serve for the requested one.
	 */
	public static function variantFor(DownloadVariantType $requested, Photo $photo, bool $is_capped): DownloadVariantType
	{
		if (!$is_capped || !in_array($requested, self::OVER_CAP, true)) {
			return $requested;
		}

		return self::largest($photo);
	}

	/**
	 * The largest variant a user without full photo access may download.
	 */
	public static function largest(Photo $photo): DownloadVariantType
	{
		$size_variants = $photo->size_variants;
		if (!ProtectedPhoto::isProtected(true, $photo->isVideo(), $size_variants->hasMedium())) {
			return DownloadVariantType::ORIGINAL;
		}

		return $size_variants->getMedium2x() !== null ? DownloadVariantType::MEDIUM2X : DownloadVariantType::MEDIUM;
	}
}
