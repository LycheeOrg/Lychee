<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\Create;
use App\Contracts\Models\AbstractAlbum;
use App\DTO\ImportMode;
use App\DTO\UploadStatusEntry;
use App\Enum\JobStatus;
use App\Enum\UserUploadTrustLevel;
use App\Exceptions\OwnerRequiredException;
use App\Exceptions\PhotoRejectedException;
use App\Exceptions\PhotoSkippedException;
use App\Factories\AlbumFactory;
use App\Image\Files\ProcessableJobFile;
use App\Image\Files\TemporaryJobFile;
use App\Jobs\Traits\HandlesSkippedPhotoTrait;
use App\Jobs\Traits\HasFailedTrait;
use App\Models\Album;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\TagAlbum;
use App\Repositories\ConfigManager;
use App\Services\Telemetry\TraceService;
use App\Services\UploadStatusStore;
use App\SmartAlbums\BaseSmartAlbum;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * This allows to process images on serverside while making the responses faster.
 * Note that the user will NOT see that the image is processed directly in upload when using queues.
 */
class ProcessImageJob implements ShouldQueue
{
	use HasFailedTrait {
		failed as recordFailedHistory;
	}
	use HandlesSkippedPhotoTrait;
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	protected JobHistory $history;

	public string $file_path;
	public string $original_base_name;
	public ?string $album_id;
	public int $user_id;
	public UserUploadTrustLevel $upload_trust_level;
	public ?int $file_last_modified_time;
	public ?bool $apply_watermark;
	public ?string $expected_id;
	public ?string $title;
	public ?string $description;
	/**
	 * Feature 134 (FR-134-20): the photo this file becomes a version of, uploaded on purpose.
	 * Defaults to null: a job queued before this property existed is unserialized without it
	 * (the constructor does not run) and stays an ordinary upload.
	 */
	public ?string $version_of = null;
	/** Authenticated uploader, null for a guest (Feature 116, ADR-116-01). */
	public ?int $uploader_id = null;

	/**
	 * Create a new job instance.
	 */
	public function __construct(
		ProcessableJobFile $file,
		string|AbstractAlbum|null $abstract_album,
		?int $file_last_modified_time,
		?bool $apply_watermark = null,
		?string $expected_id = null,
		?string $title = null,
		?string $description = null,
		?string $version_of = null,
	) {
		$this->file_path = $file->getPath();
		$this->original_base_name = $file->getOriginalBasename();

		$this->album_id = null;

		$album = null;

		if (is_string($abstract_album)) {
			$album = resolve(AlbumFactory::class)->findAbstractAlbumOrFail($abstract_album, false);
		} elseif ($abstract_album instanceof AbstractAlbum) {
			$album = $abstract_album;
		}

		$this->album_id = $album?->id;
		$album_name = $album->title ?? __('gallery.smart_album.unsorted');
		$user = Auth::user();
		$user_id = $user?->id;
		$this->uploader_id = $user_id;
		// Resolve trust level now, while the HTTP session is still available.
		if ($user?->may_administrate === true) {
			$this->upload_trust_level = UserUploadTrustLevel::TRUSTED;
		} elseif ($user !== null) {
			$this->upload_trust_level = $user->upload_trust_level;
		} else {
			$this->upload_trust_level = resolve(ConfigManager::class)->getValueAsEnum('guest_upload_trust_level', UserUploadTrustLevel::class)
				?? UserUploadTrustLevel::CHECK;
		}
		if ($user_id === null && ($album === null || $album instanceof BaseSmartAlbum)) {
			throw new OwnerRequiredException();
		}
		/** @var Album|TagAlbum $album */
		$this->user_id = $user_id ?? $album->owner_id ?? throw new OwnerRequiredException();

		$this->file_last_modified_time = $file_last_modified_time;

		// Enforce watermark_optout_disabled restriction
		// If admin has disabled opt-out, ignore user's preference and use global setting
		if (resolve(ConfigManager::class)->getValueAsBool('watermark_optout_disabled')) {
			$this->apply_watermark = null;
		} else {
			$this->apply_watermark = $apply_watermark;
		}

		$this->expected_id = $expected_id;
		$this->title = $title;
		$this->description = $description;
		$this->version_of = $version_of;

		// Set up our new history record.
		$this->history = new JobHistory();
		$this->history->owner_id = $this->user_id;
		$this->history->job = Str::limit($version_of === null ?
			sprintf('Process Image: %s added to %s.', $this->original_base_name, $album_name) :
			sprintf('Process Image: %s added as a new version of photo %s.', $this->original_base_name, $version_of), 200);
		$this->history->status = JobStatus::READY;

		$this->history->save();

		// Created in the upload request on every queue: written before any outcome (FR-116-01).
		$this->recordUploadStatus(UploadStatusEntry::processing($this->uploader_id));
	}

	/**
	 * Execute the job.
	 *
	 * Here we handle the execution of the image processing.
	 * This will create the model, reformat the image etc.
	 *
	 * @return Photo|null null when the photo is skipped as a duplicate on an asynchronous queue
	 *
	 * @throws PhotoSkippedException  on the sync queue, when the photo is skipped as a duplicate
	 * @throws PhotoRejectedException on the sync queue, when the photo is another user's duplicate (Q-115-13)
	 */
	public function handle(AlbumFactory $album_factory, TraceService $trace): ?Photo
	{
		return $trace->traceMethod('photo.process-execution', function () use ($album_factory, $trace): ?\App\Models\Photo {
			$trace->addEventWithMemToCurrentSpan('Process image');

			$this->history->status = JobStatus::STARTED;
			$this->history->save();
			Log::channel('jobs')->info($this->history->job);

			$copied_file = new TemporaryJobFile($this->file_path, $this->original_base_name);

			$config_manager = app(ConfigManager::class);

			// As the file has been uploaded, the (temporary) source file shall be deleted
			$create = new Create(
				import_mode: new ImportMode(
					delete_imported: true,
					skip_duplicates: $config_manager->getValueAsBool('skip_duplicates'),
					shall_rename_photo_title: $config_manager->getValueAsBool('renamer_photo_title_enabled'),
					guest_upload: $this->uploader_id === null,
				),
				intended_owner_id: $this->user_id,
				upload_trust_level: $this->upload_trust_level,
				title: $this->title,
				description: $this->description,
				preallocated_id: $this->expected_id,
				version_of: $this->version_of,
			);

			$album = null;
			if ($this->album_id !== null) {
				$album = $album_factory->findAbstractAlbumOrFail($this->album_id, false);
			}

			try {
				$photo = $create->add($copied_file, $album, $this->file_last_modified_time);
			} catch (PhotoSkippedException|PhotoRejectedException $e) {
				$this->recordUploadStatus(UploadStatusEntry::ofThrowable($this->uploader_id, $e));
				$this->skipped($e, $this->original_base_name);

				return null;
			}

			// Once the job has finished, set history status to 1.
			$this->history->status = JobStatus::SUCCESS;
			$this->history->save();
			$this->recordUploadStatus(UploadStatusEntry::ofPhoto($this->uploader_id, $photo->id, $create->isDuplicate(), $create->isVersion()));

			return $photo;
		});
	}

	/**
	 * Catch failures: record the job history, then the upload's outcome (FR-116-04, FR-116-05).
	 */
	public function failed(\Throwable $th): void
	{
		$this->recordFailedHistory($th);
		$this->recordUploadStatus(UploadStatusEntry::ofThrowable($this->uploader_id, $th));
	}

	/**
	 * Only uploads that received a provisional ID are tracked (Feature 116, N1, N2).
	 */
	private function recordUploadStatus(UploadStatusEntry $entry): void
	{
		if ($this->expected_id === null) {
			return;
		}

		resolve(UploadStatusStore::class)->record($this->expected_id, $entry);
	}
}
