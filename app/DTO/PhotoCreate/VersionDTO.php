<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO\PhotoCreate;

use App\Models\Photo;

/**
 * Feature 134 (FR-134-05): an upload that becomes a new version of an
 * existing photo.
 *
 * A standalone import into an existing photo: the standalone generation
 * pipes run unchanged on it, with the photo's `size_variants` relation set to
 * the pending set ({@see \App\Actions\Photo\Pipes\Version\StartPendingVersion}).
 */
class VersionDTO extends StandaloneDTO
{
	/**
	 * Raw `created_at`/`taken_key` of the photo before the new version, for
	 * {@see \App\Events\PhotoSaved}: the file may move it to another bucket.
	 *
	 * @var array<string,array{created_at?:?string,taken_key?:?string}>
	 */
	public array $previous_dates = [];

	/**
	 * Persons of the faces deleted with the replaced image, for
	 * {@see \App\Events\PhotoPersonsChanged}: once the faces are gone, their
	 * person albums can no longer be found from the photo.
	 *
	 * @var array<int,string>
	 */
	public array $previous_person_ids = [];

	public static function ofTarget(InitDTO $init_dto, Photo $photo): VersionDTO
	{
		$dto = new VersionDTO(
			photo: $photo,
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

		return $dto;
	}
}
