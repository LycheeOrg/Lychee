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
use App\Enum\FileStatus;
use App\Exceptions\ConflictingPropertyException;
use App\Factories\IdFactory;
use App\Http\Controllers\Traits\ReceivesUploadChunksTrait;
use App\Http\Controllers\Traits\ServesSizeVariantAssetTrait;
use App\Http\Requests\Photo\Versions\DeletePhotoVersionRequest;
use App\Http\Requests\Photo\Versions\GetPhotoVersionFileRequest;
use App\Http\Requests\Photo\Versions\ListPhotoVersionsRequest;
use App\Http\Requests\Photo\Versions\RestorePhotoVersionRequest;
use App\Http\Requests\Photo\Versions\UploadPhotoVersionRequest;
use App\Http\Resources\Editable\UploadMetaResource;
use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\PhotoVersionsResource;
use App\Image\Files\UploadedFile;
use App\Image\Watermarker;
use App\Jobs\ProcessImageJob;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Services\AlbumRowValues;
use App\Services\Telemetry\TraceService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Feature 134 (FR-134-15 … 17): the versions of a photo, for users who may
 * edit it, on SE.
 */
class PhotoVersionsController extends Controller
{
	use ServesSizeVariantAssetTrait;
	use ReceivesUploadChunksTrait;

	/**
	 * API-134-01: the versions, current first.
	 */
	public function index(ListPhotoVersionsRequest $request, ListPhotoVersions $list): PhotoVersionsResource
	{
		/** @var User|null $user */
		$user = Auth::user();

		return $list->do($request->photo, $user);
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

		return self::askedAgain($this->tryServe($variant, $watermarker) ?? response()->json(['error' => 'File not found'], 404));
	}

	/**
	 * The number in the URL names another file after a new version, a
	 * restore or a delete (FR-134-15): unlike `/Asset`, a local file is asked
	 * again on every read, by the browser and by the v8 request cache, which
	 * follows `max-age`. Its `ETag` still spares the bytes of an unchanged one.
	 */
	private static function askedAgain(JsonResponse|BinaryFileResponse $response): JsonResponse|BinaryFileResponse
	{
		if ($response instanceof BinaryFileResponse) {
			$response->headers->removeCacheControlDirective('max-age');
			$response->headers->addCacheControlDirective('no-cache');
		}

		return $response;
	}

	/**
	 * API-134-03: makes an older version current; answers like `Photo::rotate`.
	 */
	public function restore(RestorePhotoVersionRequest $request, RestoreVersion $restore, AlbumRowValues $row_values): PhotoResource
	{
		/** @var User $user */
		$user = Auth::user();
		try {
			$photo = $restore->do($request->photo, $request->size_variant_id, $user);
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
	 * Feature 134 (FR-134-20, API-134-05): a chunk of a file uploaded as the
	 * photo's new version. The last chunk hands the file to `ProcessImageJob`
	 * with the photo as its target and no album; the outcome is recorded
	 * under the returned provisional ID (Feature 116).
	 */
	public function upload(UploadPhotoVersionRequest $request, TraceService $trace, IdFactory $id_factory): UploadMetaResource
	{
		return $trace->traceMethod('photo.upload_version', function () use ($request, $trace, $id_factory): UploadMetaResource {
			$photo_id = $request->photo->id;
			$trace->addAttributeToCurrentSpan('lychee.photo_id', $photo_id);

			$meta = $request->meta;
			$final = $this->appendChunk($meta, new UploadedFile($request->file_chunk), $request->completeChunkUpload(...));
			if ($final === null) {
				return $meta;
			}

			$meta->stage = FileStatus::PROCESSING;
			$meta->expected_id = $id_factory->createRandomID();
			ProcessImageJob::dispatch(
				$this->toJobFile($final, $meta->file_name),
				null,
				$request->file_last_modified_time(),
				null,
				$meta->expected_id,
				version_of: $photo_id,
			);
			$meta->stage = config('queue.default') === 'sync' ? FileStatus::DONE : FileStatus::READY;

			return $meta;
		});
	}

	/**
	 * API-134-04: deletes an older version.
	 */
	public function delete(DeletePhotoVersionRequest $request, DeleteVersion $delete): void
	{
		try {
			$delete->do($request->photo, $request->size_variant_id);
		} catch (LockTimeoutException $e) {
			throw new ConflictingPropertyException('The files of this photo are being changed, please retry.', $e);
		}
	}
}
