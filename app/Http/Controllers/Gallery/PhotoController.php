<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Actions\Import\FromUrl;
use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\Delete;
use App\Actions\Photo\MoveOrDuplicate;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Rating;
use App\Actions\Photo\Rename;
use App\Actions\Photo\ResolveUploadStatuses;
use App\Actions\Photo\Rotate;
use App\Actions\Photo\SetColourLabel;
use App\Actions\Photo\SetCullStatus;
use App\Actions\Photo\SetHighlighted;
use App\Actions\Photo\SetPosition;
use App\Actions\Photo\SetTags;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\FileStatus;
use App\Enum\SizeVariantType;
use App\Enum\UploadStatus;
use App\Events\PhotoPositionChanged;
use App\Events\PhotoSaved;
use App\Events\PhotoTagsChanged;
use App\Events\PhotoVersionChanged;
use App\Exceptions\ConfigurationException;
use App\Exceptions\ConflictingPropertyException;
use App\Factories\IdFactory;
use App\Http\Controllers\Traits\ReceivesUploadChunksTrait;
use App\Http\Requests\Photo\CopyPhotosRequest;
use App\Http\Requests\Photo\DeletePhotosRequest;
use App\Http\Requests\Photo\EditPhotoRequest;
use App\Http\Requests\Photo\FromUrlRequest;
use App\Http\Requests\Photo\GetPhotoAlbumsRequest;
use App\Http\Requests\Photo\GetUploadStatusRequest;
use App\Http\Requests\Photo\MovePhotosRequest;
use App\Http\Requests\Photo\RenamePhotoRequest;
use App\Http\Requests\Photo\RotatePhotoRequest;
use App\Http\Requests\Photo\SetPhotoRatingRequest;
use App\Http\Requests\Photo\SetPhotosColourLabelRequest;
use App\Http\Requests\Photo\SetPhotosCullStatusRequest;
use App\Http\Requests\Photo\SetPhotosHighlightedRequest;
use App\Http\Requests\Photo\SetPhotosLicenseRequest;
use App\Http\Requests\Photo\SetPhotosTagsRequest;
use App\Http\Requests\Photo\UploadPhotoRequest;
use App\Http\Requests\Photo\WatermarkPhotoRequest;
use App\Http\Resources\Editable\UploadMetaResource;
use App\Http\Resources\Models\PhotoAlbumResource;
use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\UploadStatusResource;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\UploadedFile;
use App\Image\Watermarker;
use App\Jobs\EmbedMetadataJob;
use App\Jobs\ExtractZip;
use App\Jobs\ProcessImageJob;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Jobs\WatermarkerJob;
use App\Models\Extensions\BaseAlbum;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\Tag;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Repositories\ConfigManager;
use App\Services\AlbumRowValues;
use App\Services\BucketKeys;
use App\Services\MonthDayKey;
use App\Services\Telemetry\TraceService;
use App\Services\TitleSplitter;
use App\Services\UploadStatusStore;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Controller responsible for fetching Photo Data.
 */
class PhotoController extends Controller
{
	use ReceivesUploadChunksTrait;

	public function __construct(
		private readonly TraceService $trace,
	) {
	}

	/**
	 * Upload a picture.
	 *
	 * @throws ConflictingPropertyException
	 */
	public function upload(UploadPhotoRequest $request): UploadMetaResource
	{
		// Reset max memory usage before measuring
		memory_reset_peak_usage();

		return $this->trace->traceMethod('photo.upload', function () use ($request): UploadMetaResource {
			$this->trace->addEventWithMemToCurrentSpan('Upload photo');

			$meta = $request->meta;
			$final = $this->appendChunk($meta, new UploadedFile($request->file_chunk), $request->completeChunkUpload(...));

			if ($final === null) {
				// Not the last chunk
				return $meta;
			}

			// Last chunk — generate expected_id for non-zip uploads and store title/description.
			$meta->stage = FileStatus::PROCESSING;
			$meta->title = $request->title;
			$meta->description = $request->description;

			$is_zip = strtolower(pathinfo($meta->file_name, PATHINFO_EXTENSION)) === 'zip';
			if (!$is_zip) {
				$id_factory = resolve(IdFactory::class);
				$meta->expected_id = $id_factory->createRandomID();
			}

			$this->trace->addMemoryInfoToCurrentSpan();

			return $this->process(
				$request->verify(),
				$request->configs(),
				$final,
				$request->album,
				$request->file_last_modified_time(),
				$request->apply_watermark,
				$meta
			);
		});
	}

	private function process(
		VerifyInterface $verify,
		ConfigManager $config_manager,
		NativeLocalFile $final,
		?AbstractAlbum $album,
		?int $file_last_modified_time,
		?bool $apply_watermark,
		UploadMetaResource $meta,
	): UploadMetaResource {
		return $this->trace->traceMethod('photo.process', function () use (
			$verify,
			$config_manager,
			$final,
			$album,
			$file_last_modified_time,
			$apply_watermark,
			$meta
		): UploadMetaResource {
			$processable_file = $this->toJobFile($final, $meta->file_name);

			$is_zip = strtolower(pathinfo($meta->file_name, PATHINFO_EXTENSION)) === 'zip';
			$is_se = $verify->is_supporter();

			if ($is_se && $config_manager->getValueAsBool('extract_zip_on_upload') && $is_zip) {
				ExtractZip::dispatch($processable_file, $album?->id, $file_last_modified_time);
				// We return DONE no matter what:
				// - if we are in sync mode, this will be executed after the job
				// - if we are in async mode, the job will be executed later, but we need to notify the front-end we are clear.
				$meta->stage = FileStatus::DONE;

				return $meta;
			}

			$this->trace->traceMethod('photo.dispatch', function () use (
				$processable_file,
				$album,
				$file_last_modified_time,
				$apply_watermark,
				$meta
			): void {
				ProcessImageJob::dispatch($processable_file, $album, $file_last_modified_time, $apply_watermark, $meta->expected_id, $meta->title, $meta->description);
				$is_sync = config('queue.default') === 'sync';
				$meta->stage = $is_sync ? FileStatus::DONE : FileStatus::READY;
				// Feature 134 (FR-134-09, Q-134-12 A): on `sync` the job has run, so its outcome is known.
				$meta->status = $is_sync ? $this->outcomeOf($meta->expected_id) : null;
			});

			$this->trace->addEventWithMemToCurrentSpan('End of image processing');

			return $meta;
		});
	}

	/**
	 * The recorded outcome of an upload, null when none was recorded or when
	 * it cannot be read: the job has run, so a cache failure does not fail the
	 * upload (FR-134-09), as in {@see UploadStatusStore::record()}.
	 */
	private function outcomeOf(?string $expected_id): ?UploadStatus
	{
		if ($expected_id === null) {
			return null;
		}

		try {
			return resolve(UploadStatusStore::class)->many([$expected_id])[0]?->status;
		} catch (\Throwable $e) {
			Log::warning(sprintf('Upload status of %s not read: %s', $expected_id, $e->getMessage()));

			return null;
		}
	}

	/**
	 * Outcome of uploads by their provisional ID (Feature 116).
	 *
	 * @return Collection<int,UploadStatusResource>
	 */
	public function uploadStatus(GetUploadStatusRequest $request, ResolveUploadStatuses $resolve): Collection
	{
		/** @var int|null $user_id */
		$user_id = Auth::id();

		return $resolve->do($request->photo_ids, $user_id);
	}

	/**
	 * Upload a picture from a URL.
	 */
	public function fromUrl(FromUrlRequest $request, FromUrl $from_url): string
	{
		$user_id = Auth::id();
		$from_url->do($request->urls, $request->album, $user_id);

		return 'success';
	}

	/**
	 * Update the info of a picture.
	 */
	public function update(EditPhotoRequest $request, AlbumRowValues $row_values, SetPosition $set_position): PhotoResource
	{
		$photo = $request->photo;

		// Captured before any mutation below: by the time PhotoSaved is
		// dispatched (after save()), the DB row already holds the new
		// values, so this is the only place the PREVIOUS Timeline sort date
		// is still available - see PhotoSaved::$previous_dates.
		$previous_dates = [
			'created_at' => $photo->getRawOriginal('created_at'),
			'taken_key' => $photo->getRawOriginal('taken_key'),
		];

		$photo->title = $request->title;
		$title_split = TitleSplitter::split($photo->title);
		$photo->title_base = $title_split->base;
		$photo->title_index = $title_split->index;
		$photo->title_date_key = BucketKeys::titleDateKey($photo->title);
		$photo->description = $request->description;
		$photo->created_at = $request->upload_date;

		$existing_tags = Tag::from($request->tags);
		$old_tag_ids = $photo->tags()->pluck('tags.id')->all();
		$photo->tags()->sync($existing_tags->pluck('id'));
		$photo->load('tags');
		PhotoTagsChanged::dispatch([$photo->id], array_values(array_unique([...$old_tag_ids, ...$existing_tags->pluck('id')->all()])));
		$photo->license = $request->license->value;

		// if the request takenAt is null, then we set the initial value back.
		$photo->taken_at = $request->taken_at ?? $photo->initial_taken_at;
		$photo->taken_key = BucketKeys::takenKey($photo->taken_at);
		// FR-106-03: follows the taken date, else the upload date set above.
		$photo->month_day_key = MonthDayKey::of($photo->taken_at, $photo->created_at);

		// Feature 082: the manual 360° flag, left untouched when not sent (v7).
		$photo->is_360 = $request->is_360 ?? $photo->is_360;

		// Feature 140 (FR-140-09): the watermark tone, left untouched when not sent (v7).
		$photo->watermark_tone = $request->watermark_tone ?? $photo->watermark_tone;

		// Feature 131 (FR-131-03): set, remove or reset the position; untouched without `is_gps_modified`.
		$set_position->do($photo, $request->gps_edit);

		$photo->save();

		// title/created_at/taken_at are bucket-relevant columns - created_at
		// is writable here via uploadDate() above - recompute every album
		// this photo is linked into whenever any of them actually changed
		// (FR-092-10). Explicit call site, not an Eloquent hook.
		$bucket_relevant_changed = $photo->wasChanged(['title', 'title_base', 'title_date_key', 'created_at', 'taken_at', 'taken_key']);
		RecomputePhotoBucketsJob::dispatchIf($bucket_relevant_changed, $photo->id);

		// RecomputePhotoBucketsJob (above) only reaches real albums via their
		// `photo_album` pivot rows - Timeline is a smart album with no such
		// row, so its own cached buckets/ratios/details need this separate,
		// explicit signal whenever the sort date may have moved this photo
		// into a different Timeline bucket.
		// is_360 is not bucket-relevant, but it is part of the cached
		// listings (`is_360s`), which PhotoSaved also evicts. So is the
		// position: the Map caches and the cached details (Feature 131,
		// FR-131-06). So is the watermark tone (Feature 140, FR-140-09).
		PhotoSaved::dispatchIf(
			$bucket_relevant_changed || $photo->wasChanged(['is_360', 'latitude', 'longitude', 'altitude', 'location', 'watermark_tone']),
			[$photo->id],
			[$photo->id => $previous_dates],
		);

		// Feature 131 (FR-131-04): after the save, so the job reads the new position.
		$set_position->afterSave($photo);

		// Feature 131 (FR-131-06, Q-131-14): the listings PhotoSaved does not reach.
		PhotoPositionChanged::dispatchIf($photo->wasChanged(['latitude', 'longitude', 'altitude']), [$photo->id]);

		// Feature 140 (FR-140-09): the same listings for a changed watermark tone.
		PhotoVersionChanged::dispatchIf($photo->wasChanged('watermark_tone'), [$photo->id]);

		// Feature 140 (FR-140-12): after the save, each copy is stamped again with the new tone.
		if ($photo->wasChanged('watermark_tone') && resolve(Watermarker::class)->is_tone_choice_enabled()) {
			/** @var int $user_id */
			$user_id = Auth::id();
			$photo->size_variants->toCollection()
				->filter(fn (?SizeVariant $v): bool => $v !== null && $v->type !== SizeVariantType::PLACEHOLDER && $this->isStampedType($v))
				->each(fn (SizeVariant $v) => WatermarkerJob::dispatch($v, $user_id, true));
			// On the sync queue the jobs replaced the copies loaded with the request.
			$photo->load('size_variants');
		}

		EmbedMetadataJob::dispatchIf($request->configs()->getValueAsBool('embed_metadata_in_files_enabled'), $photo);

		return new PhotoResource(
			photo: $photo,
			album_id: $request->from_album?->id,
			should_downgrade_size_variants: !Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $photo]),
			album_row: $row_values->of([$photo->id], $request->from_album?->id)[$photo->id] ?? null,
			shows_culling: Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $request->from_album]),
		);
	}

	/**
	 * Set or clear the cull status of the given photos in one album (Feature 129, FR-129-02).
	 */
	public function cull(SetPhotosCullStatusRequest $request, SetCullStatus $set_cull_status): void
	{
		$set_cull_status->do($request->photos, $request->album, $request->cull_status);
	}

	/**
	 * Set or clear the colour label of the given photos in one album (Feature 129, FR-129-03).
	 */
	public function colourLabel(SetPhotosColourLabelRequest $request, SetColourLabel $set_colour_label): void
	{
		$set_colour_label->do($request->photos, $request->album, $request->colour_label);
	}

	/**
	 * Set the is-highlighted attribute of the given photos.
	 */
	public function highlight(SetPhotosHighlightedRequest $request, SetHighlighted $set_highlighted): void
	{
		$set_highlighted->do($request->photos, $request->album, $request->is_highlighted);
	}

	/**
	 * Set the rating for a photo.
	 *
	 * @throws ConflictingPropertyException
	 */
	public function rate(SetPhotoRatingRequest $request, Rating $rating): PhotoResource
	{
		/** @var User $user */
		$user = Auth::user();

		$photo = $rating->do(
			$request->photo,
			$user,
			$request->rating
		);

		return new PhotoResource(
			photo: $photo,
			album_id: null,
			should_downgrade_size_variants: !Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $photo])
		);
	}

	/**
	 * Moves the photos to an album.
	 */
	public function move(MovePhotosRequest $request, MoveOrDuplicate $move): void
	{
		$move->do(
			photos: $request->photos,
			from_album: $request->from_album,
			to_album: $request->album
		);
	}

	/**
	 * Delete one or more photos.
	 */
	public function delete(DeletePhotosRequest $request, Delete $delete): void
	{
		$delete->do($request->photo_ids, $request->from_id);
	}

	/**
	 * Given a photoID and a direction (+1: 90° clockwise, -1: 90° counterclockwise) rotate an image.
	 */
	public function rotate(RotatePhotoRequest $request, AlbumRowValues $row_values, PhotoFileLock $file_lock, MarkC2paFileModified $mark_c2pa): PhotoResource
	{
		if (!$request->configs()->getValueAsBool('editor_enabled')) {
			throw new ConfigurationException('support for rotation disabled by configuration');
		}

		$photo = $this->rotateLocked($request->photo, $request->direction, $file_lock, $mark_c2pa);

		return new PhotoResource(
			photo: $photo,
			album_id: $request->from_album?->id,
			should_downgrade_size_variants: !Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $photo]),
			album_row: $row_values->of([$photo->id], $request->from_album?->id)[$photo->id] ?? null,
			shows_culling: Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $request->from_album]),
		);
	}

	/**
	 * Rotates under the photo's file lock, on the photo read again once the
	 * lock is held (Feature 126, FR-126-15, ADR-126-04).
	 */
	private function rotateLocked(Photo $photo, int $direction, PhotoFileLock $file_lock, MarkC2paFileModified $mark_c2pa): Photo
	{
		try {
			return $file_lock->hold($photo->id, function () use ($photo, $direction, $mark_c2pa): Photo {
				$photo->refresh();
				$rotate_strategy = new Rotate($photo, $direction, $mark_c2pa);

				return $rotate_strategy->do();
			});
		} catch (LockTimeoutException $e) {
			throw new ConflictingPropertyException('The files of this photo are being changed, please retry.', $e);
		}
	}

	/**
	 * Copy a photos to an album.
	 * Only the SQL entry is duplicated for space reason.
	 */
	public function copy(CopyPhotosRequest $request, MoveOrDuplicate $duplicate): void
	{
		$duplicate->do($request->photos, $request->album, $request->album, $request->copy_source);
	}

	/**
	 * Rename a photo.
	 */
	public function rename(RenamePhotoRequest $request, Rename $rename): void
	{
		$rename->do($request->photo, $request->title);
	}

	/**
	 * Set the tags of a photo.
	 */
	public function tags(SetPhotosTagsRequest $request, SetTags $set_tags): void
	{
		$set_tags->do($request->photos, $request->tags, $request->shall_override);
	}

	/**
	 * Set the license for multiple photos.
	 */
	public function license(SetPhotosLicenseRequest $request): void
	{
		$license = $request->license;
		$photo_ids = collect($request->photo_ids);
		DB::transaction(function () use ($photo_ids, $license): void {
			// Process photos in chunks of 100 to avoid memory issues
			$photo_ids->chunk(100)->each(function ($photo_id) use ($license): void {
				Photo::query()->whereIn('id', $photo_id)->update(['license' => $license->value]);
			});
		});
	}

	/**
	 * Get the albums containing a photo, filtered by user access.
	 *
	 * @return Collection<int,PhotoAlbumResource>
	 */
	public function albums(GetPhotoAlbumsRequest $request): Collection
	{
		$photo = $request->photo;
		/** @var ?User $user */
		$user = Auth::user();
		$album_policy = resolve(AlbumPolicy::class);

		return $photo->albums
			->filter(function ($album) use ($album_policy, $user) {
				if (!$album instanceof BaseAlbum) {
					return $album_policy->canAccess($user, $album);
				}

				// Owner always sees their albums in the list
				if ($album_policy->isOwner($user, $album)) {
					return true;
				}

				// Explicitly shared albums are visible to the shared user
				if ($album->current_user_permissions() !== null) {
					return true;
				}

				// Public albums are only shown if not link-required (hidden from listings)
				$public_perm = $album->public_permissions();

				return $public_perm !== null &&
					$public_perm->is_link_required === false &&
					($public_perm->password === null || $album_policy->isUnlocked($album));
			})
			->values()
			->map(fn ($album): PhotoAlbumResource => new PhotoAlbumResource($album));
	}

	/**
	 * Watermark all SizeVariants of a single photo.
	 *
	 * Dispatches a WatermarkerJob for each SizeVariant where short_path_watermarked is not set.
	 */
	public function watermark(WatermarkPhotoRequest $request): void
	{
		/** @var int $user_id */
		$user_id = Auth::id();

		// Get all photos from the request and process their size variants
		// Filter variants that need watermarking and dispatch jobs
		SizeVariant::query()
			->whereIn('photo_id', $request->photo_ids)
			->whereNot('type', SizeVariantType::PLACEHOLDER)
			->get()
			->filter(fn (SizeVariant $v): bool => $this->shouldWatermark($v))
			->each(fn (SizeVariant $v) => WatermarkerJob::dispatch($v, $user_id));
	}

	private function shouldWatermark(?SizeVariant $size_variant): bool
	{
		return $this->isStampedType($size_variant) && !$size_variant->is_watermarked;
	}

	/**
	 * A size the Watermarker stamps, the placeholder aside (Feature 140, FR-140-12).
	 */
	private function isStampedType(SizeVariant $size_variant): bool
	{
		if ($size_variant->type === SizeVariantType::ORIGINAL && !request()->configs()->getValueAsBool('watermark_original')) {
			return false;
		}

		return $size_variant->type !== SizeVariantType::LIVE && $size_variant->type !== SizeVariantType::RAW;
	}
}
