<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Actions\Photo\Versions\DeleteVersion;
use App\Actions\Photo\Versions\ListPhotoVersions;
use App\Actions\Photo\Versions\RestoreVersion;
use App\Contracts\Models\AbstractAlbum;
use App\Exceptions\ConflictingPropertyException;
use App\Http\Controllers\Traits\ServesSizeVariantAssetTrait;
use App\Http\Requests\Photo\Versions\DeletePhotoVersionRequest;
use App\Http\Requests\Photo\Versions\GetPhotoVersionFileRequest;
use App\Http\Requests\Photo\Versions\ListPhotoVersionsRequest;
use App\Http\Requests\Photo\Versions\RestorePhotoVersionRequest;
use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\PhotoVersionsResource;
use App\Image\Watermarker;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Services\AlbumRowValues;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Feature 134 (FR-134-15 … 17): the versions of a photo, for users who may
 * edit it, on Pro.
 */
class PhotoVersionsController extends Controller
{
	use ServesSizeVariantAssetTrait;

	/**
	 * API-134-01: the versions, current first.
	 */
	public function index(ListPhotoVersionsRequest $request, ListPhotoVersions $list): PhotoVersionsResource
	{
		return $list->do($request->photo);
	}

	/**
	 * API-134-02: a file of a version, served like `/Asset` (S3: its URL as
	 * JSON, Feature 113), without falling back to another size or version.
	 */
	public function file(GetPhotoVersionFileRequest $request, Watermarker $watermarker): JsonResponse|BinaryFileResponse
	{
		$variant = SizeVariant::allVersions()
			->where('photo_id', '=', $request->photo->id)
			->where('version', '=', $request->version)
			->where('type', '=', $request->size_variant_type)
			->firstOrFail();

		return $this->tryServe($variant, $watermarker) ?? response()->json(['error' => 'File not found'], 404);
	}

	/**
	 * API-134-03: makes an older version current; answers like `Photo::rotate`.
	 */
	public function restore(RestorePhotoVersionRequest $request, RestoreVersion $restore, AlbumRowValues $row_values): PhotoResource
	{
		/** @var User $user */
		$user = Auth::user();
		try {
			$photo = $restore->do($request->photo, $request->version, $user);
		} catch (LockTimeoutException $e) {
			throw new ConflictingPropertyException('The files of this photo are being changed, please retry.', $e);
		}

		return new PhotoResource(
			photo: $photo,
			album_id: $request->from_album?->id,
			should_downgrade_size_variants: !Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $photo]),
			album_row: $row_values->of([$photo->id], $request->from_album?->id)[$photo->id] ?? null,
			shows_culling: Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $request->from_album]),
		);
	}

	/**
	 * API-134-04: deletes an older version.
	 */
	public function delete(DeletePhotoVersionRequest $request, DeleteVersion $delete): void
	{
		try {
			$delete->do($request->photo, $request->version);
		} catch (LockTimeoutException $e) {
			throw new ConflictingPropertyException('The files of this photo are being changed, please retry.', $e);
		}
	}
}
