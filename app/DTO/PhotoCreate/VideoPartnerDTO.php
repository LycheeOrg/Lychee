<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\DTO\PhotoCreate;

use App\Contracts\Image\StreamStats;
use App\Contracts\PhotoCreate\PhotoDTO;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\NativeLocalFile;
use App\Models\Photo;
use Illuminate\Support\Collection;

class VideoPartnerDTO implements PhotoDTO
{
	public StreamStats|null $stream_stat = null;
	public string $video_path;

	public function __construct(
		// The uploaded video: a video that is a photo already is handed over as a row (Feature 137, FR-137-13).
		public readonly NativeLocalFile $video_file,
		// The resulting photo
		public readonly Photo $photo,
		public readonly bool $shall_import_via_symlink,
		public readonly bool $shall_delete_imported,
		// The trust level of the upload: a `check` upload holds the still for approval (Feature 137, FR-137-05).
		public readonly UserUploadTrustLevel $upload_trust_level,
	) {
	}

	public function getPhoto(): Photo
	{
		return $this->photo;
	}

	public function getTags(): Collection
	{
		return $this->photo->tags;
	}

	public static function ofInit(InitDTO $init_dto): self
	{
		return new self(
			video_file: $init_dto->source_file,
			photo: $init_dto->live_partner,
			shall_import_via_symlink: $init_dto->import_mode->shall_import_via_symlink,
			shall_delete_imported: $init_dto->import_mode->shall_delete_imported,
			upload_trust_level: $init_dto->upload_trust_level,
		);
	}
}
