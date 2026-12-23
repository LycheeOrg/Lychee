<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO\PhotoCreate;

use App\Contracts\Image\ImageHandlerInterface;
use App\Contracts\Image\StreamStats;
use App\Contracts\Models\AbstractAlbum;
use App\Contracts\Models\AbstractSizeVariantNamingStrategy;
use App\Contracts\PhotoCreate\PhotoDTO;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Image\StreamStat;
use App\Metadata\C2pa\C2paVerdict;
use App\Metadata\Extractor;
use App\Models\Photo;
use App\Models\Tag;
use Illuminate\Support\Collection;

class StandaloneDTO implements PhotoDTO
{
	public ImageHandlerInterface|null $source_image = null;
	public AbstractSizeVariantNamingStrategy $naming_strategy;
	public TemporaryLocalFile|null $tmp_video_file = null;
	// The video of a Google Motion Photo once placed next to the original, and what was written (Feature 137, FR-137-04).
	public ?string $live_video_path = null;
	public StreamStat|null $live_video_stat = null;
	public FlysystemFile $target_file;
	public StreamStats|null $stream_stat = null;
	// Hash of the upload as received, before it is placed (Feature 136, FR-136-03).
	public ?string $original_checksum = null;
	public FlysystemFile|null $backup_file = null;
	/** @var Collection<int,Tag> */
	public Collection $tags;

	// If the uploaded file is a RAW format, this holds the original (untouched) source file
	// that should be preserved as a RAW size variant after conversion to JPEG.
	public NativeLocalFile|null $raw_source_file = null;

	// User-supplied title override (takes precedence over EXIF-extracted title when non-null).
	public ?string $title = null;

	// User-supplied description override (takes precedence over EXIF-extracted description when non-null).
	public ?string $description = null;

	// Feature 126: the auto-resize job uploads the photo to S3 once it is done.
	public bool $s3_upload_deferred = false;

	// Verdict on the Content Credentials of the uploaded file, taken before it is placed (Feature 138, FR-138-04).
	public ?C2paVerdict $c2pa_verdict = null;

	public function __construct(
		// The resulting photo
		public Photo $photo,
		// The original photo source file that is imported.
		public readonly NativeLocalFile $source_file,
		// The extracted EXIF information (populated during init phase).
		public readonly Extractor $exif_info,
		// The intended parent album
		public readonly ?AbstractAlbum $album,
		// Indicates the intended owner of the image.
		public readonly int $intended_owner_id,
		// Pre-resolved upload trust level (null = resolve at runtime in SetUploadValidated).
		public readonly UserUploadTrustLevel $upload_trust_level,
		public readonly bool $shall_import_via_symlink,
		public readonly bool $shall_delete_imported,
		public readonly bool $shall_rename_photo_title,
		// Whether to apply watermark (null = use global setting, true = force apply, false = skip).
		public readonly ?bool $apply_watermark,
	) {
		$this->tags = new Collection();
	}

	public static function ofInit(InitDTO $init_dto): self
	{
		$dto = new self(
			photo: new Photo(),
			source_file: $init_dto->source_file,
			exif_info: $init_dto->exif_info,
			album: $init_dto->album,
			intended_owner_id: $init_dto->intended_owner_id,
			upload_trust_level: $init_dto->upload_trust_level,
			shall_import_via_symlink: $init_dto->import_mode->shall_import_via_symlink,
			shall_delete_imported: $init_dto->import_mode->shall_delete_imported,
			shall_rename_photo_title: $init_dto->import_mode->shall_rename_photo_title,
			apply_watermark: $init_dto->apply_watermark,
		);
		$dto->raw_source_file = $init_dto->raw_source_file;
		$dto->title = $init_dto->title;
		$dto->description = $init_dto->description;

		// Pre-allocate the photo ID so the controller can return it in the upload response
		// before the job finishes. The trait's generateKey() will consume and then clear
		// this value; a DB-collision retry will therefore generate a fresh random ID.
		if ($init_dto->preallocated_id !== null) {
			$dto->photo->preallocateId($init_dto->preallocated_id);
		}

		return $dto;
	}

	public function getPhoto(): Photo
	{
		return $this->photo;
	}

	public function getTags(): Collection
	{
		return $this->tags;
	}
}
