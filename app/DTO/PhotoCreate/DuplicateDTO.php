<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO\PhotoCreate;

use App\Contracts\Models\AbstractAlbum;
use App\Contracts\PhotoCreate\PhotoDTO;
use App\Metadata\Extractor;
use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * DTO used when dealing with duplicates.
 * We only keep the needed datas.
 */
class DuplicateDTO implements PhotoDTO
{
	public bool $has_been_resynced;

	/** @var Collection<int,\App\Models\Tag> */
	public Collection $tags;

	public function __construct(
		public readonly bool $shall_resync_metadata,
		public readonly bool $shall_skip_duplicates,
		// Whether another user's duplicate is rejected whatever `skip_duplicates_not_owned` says (FR-115-12).
		public readonly bool $shall_scope_to_owner,
		// Whether the upload comes from a guest, who owns no photo (GHSA-9m66-3ccm-jfxg).
		public readonly bool $is_guest_upload,
		// Indicates the intended owner of the image.
		public readonly int $intended_owner_id,

		// Indicates whether the new photo shall be highlighted.
		public readonly bool $is_highlighted,

		// The extracted EXIF information (populated during init phase).
		public readonly ?Extractor $exif_info,

		// The intended parent album
		public readonly ?AbstractAlbum $album,

		// During initial steps if duplicate is found, it will be placed here.
		public Photo $photo,
	) {
		$this->tags = $this->photo->tags;
	}

	public static function ofInit(InitDTO $init_dto): DuplicateDTO
	{
		return new DuplicateDTO(
			shall_resync_metadata: $init_dto->import_mode->shall_resync_metadata,
			shall_skip_duplicates: $init_dto->import_mode->shall_skip_duplicates,
			shall_scope_to_owner: $init_dto->import_mode->shall_scope_to_owner,
			is_guest_upload: $init_dto->import_mode->is_guest_upload,
			intended_owner_id: $init_dto->intended_owner_id,
			is_highlighted: $init_dto->is_highlighted,
			exif_info: $init_dto->exif_info,
			album: $init_dto->album,
			photo: $init_dto->duplicate,
		);
	}

	public function getPhoto(): Photo
	{
		return $this->photo;
	}

	public function getTags(): Collection
	{
		return $this->tags;
	}

	public function setHasBeenResync(bool $val): void
	{
		$this->has_been_resynced = $val;
	}
}
