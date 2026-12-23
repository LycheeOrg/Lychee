<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Actions\Photo\StructOfArrays\ResolvesPhotoGrants;
use App\Assets\DbBool;
use App\Assets\ProtectedPhoto;
use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use App\Models\User;
use App\Services\Image\FileExtensionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which of these photos are protected for the viewer (Feature 121,
 * FR-121-04, FR-121-08): one grants query for the whole set, none when v8 is
 * off, where URLs ignore protection (N7).
 *
 * The photo models must have their `size_variants` loaded;
 * {@see self::isProtectedById()} reads what it needs itself.
 */
class ResolveProtectedPhotos
{
	public function __construct(
		private readonly ResolvesPhotoGrants $resolve_photo_grants,
		private readonly FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * @param Collection<int,Photo> $photos
	 *
	 * @return array<string,bool> photo id → protected
	 */
	public function do(Collection $photos, ?User $user): array
	{
		if (config('features.v8') !== true) {
			return array_fill_keys($photos->pluck('id')->all(), false);
		}

		$should_downgrade = $this->resolve_photo_grants->downgradeMap($photos, $user);

		$protected = [];
		foreach ($photos as $photo) {
			$protected[$photo->id] = ProtectedPhoto::isProtected(
				$should_downgrade[$photo->id] ?? true,
				$photo->isVideo(),
				$photo->size_variants->hasMedium(),
			);
		}

		return $protected;
	}

	public function isProtected(Photo $photo, ?User $user): bool
	{
		return $this->do(collect([$photo]), $user)[$photo->id];
	}

	/**
	 * Same decision from a photo id: one row (owner, type, medium) and one
	 * grants query. An unknown photo counts as protected (deny by default).
	 */
	public function isProtectedById(string $photo_id, ?User $user): bool
	{
		if (config('features.v8') !== true) {
			return false;
		}

		$medium = CurrentVersionScope::only(DB::table('size_variants'), 'size_variants.version')
			->whereColumn('size_variants.photo_id', '=', 'photos.id')
			->where('size_variants.type', '=', SizeVariantType::MEDIUM->value);
		$photo = DB::table('photos')
			->where('photos.id', '=', $photo_id)
			->select(['photos.id', 'photos.owner_id', 'photos.mime_type'])
			->selectRaw('exists(' . $medium->toSql() . ') as has_medium', $medium->getBindings())
			->first();
		if ($photo === null) {
			return true;
		}

		$should_downgrade = $this->resolve_photo_grants->downgradeMap(
			collect([(object) ['id' => (string) $photo->id, 'owner_id' => (int) $photo->owner_id]]),
			$user,
		);

		return ProtectedPhoto::isProtected(
			$should_downgrade[$photo_id] ?? true,
			$this->file_extension_service->isSupportedVideoMimeType((string) $photo->mime_type),
			DbBool::parse($photo->has_medium),
		);
	}
}
