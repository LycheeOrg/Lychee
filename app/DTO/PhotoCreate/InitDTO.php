<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO\PhotoCreate;

use App\Contracts\Models\AbstractAlbum;
use App\DTO\ImportMode;
use App\DTO\ImportParam;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\NativeLocalFile;
use App\Metadata\Extractor;
use App\Models\Photo;

class InitDTO
{
	// Import mode.
	public readonly ImportMode $import_mode;

	// Indicates the intended owner of the image.
	public readonly int $intended_owner_id;

	// Pre-resolved upload trust level (set when session context is available at dispatch time).
	public readonly UserUploadTrustLevel $upload_trust_level;

	// The extracted EXIF information (populated during init phase).
	public ?Extractor $exif_info;

	// Whether to apply watermark (null = use global setting, true = force apply, false = skip).
	public ?bool $apply_watermark = null;

	// The intended parent album
	public ?AbstractAlbum $album = null;

	// The original photo source file that is imported.
	public NativeLocalFile $source_file;

	// During initial steps if a duplicate is found, it will be placed here.
	public Photo|null $duplicate = null;

	// Feature 134 (N6): the duplicate was found through one of its older versions, not its current files.
	public bool $duplicate_is_older_version = false;

	// During initial steps if liveParner is found, it will be placed here.
	public Photo|null $live_partner = null;

	// Feature 134: the photo of the target album this upload becomes a new version of.
	public Photo|null $version_target = null;

	// Feature 134 (FR-134-20): the photo this file was uploaded for, as its new version; no name matching then.
	public ?string $version_of = null;

	// Optional last modified data if known.
	public int|null $file_last_modified_time = null;

	// If the uploaded file is a RAW format, this holds the original (untouched) source file
	// that should be preserved as a RAW size variant after conversion to JPEG.
	public NativeLocalFile|null $raw_source_file = null;

	// User-supplied title override (takes precedence over EXIF-extracted title when non-null).
	public ?string $title = null;

	// User-supplied description override (takes precedence over EXIF-extracted description when non-null).
	public ?string $description = null;

	// Pre-allocated photo ID to be used on insert (see HasRandomIDAndLegacyTimeBasedID::preallocateId).
	public ?string $preallocated_id = null;

	public function __construct(
		ImportParam $parameters,
		NativeLocalFile $source_file,
		AbstractAlbum|null $album,
		int|null $file_last_modified_time = null,
	) {
		$this->source_file = $source_file;
		$this->import_mode = $parameters->import_mode;
		$this->intended_owner_id = $parameters->intended_owner_id;
		$this->upload_trust_level = $parameters->upload_trust_level;
		$this->exif_info = $parameters->exif_info;
		$this->apply_watermark = $parameters->apply_watermark;
		$this->album = $album;
		$this->file_last_modified_time = $file_last_modified_time;
		$this->title = $parameters->title;
		$this->description = $parameters->description;
		$this->preallocated_id = $parameters->preallocated_id;
		$this->version_of = $parameters->version_of;
	}
}
