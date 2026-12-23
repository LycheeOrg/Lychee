<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use App\Enum\UserUploadTrustLevel;
use App\Exceptions\Internal\LycheeLogicException;
use App\Metadata\Extractor;
use App\Models\Album;

final class ImportParam
{
	public UserUploadTrustLevel $upload_trust_level;

	/**
	 * @param int            $intended_owner_id indicates the intended owner of the image
	 * @param Extractor|null $exif_info         the extracted EXIF information
	 * @param bool|null      $apply_watermark   whether to apply watermark (null = use global setting)
	 * @param string|null    $title             user-supplied title override (takes precedence over EXIF-extracted title when non-null)
	 * @param string|null    $description       user-supplied description override (takes precedence over EXIF-extracted description when non-null)
	 * @param string|null    $preallocated_id   pre-allocated photo ID to be used on insert (see HasRandomIDAndLegacyTimeBasedID::preallocateId)
	 * @param string|null    $version_of        Feature 134 (FR-134-20): the photo this file becomes a version of, uploaded on purpose
	 */
	public function __construct(
		public ImportMode $import_mode,
		public int $intended_owner_id,
		public Album|null $album = null,
		public Extractor|null $exif_info = null,
		public ?bool $apply_watermark = null,
		public ?string $title = null,
		public ?string $description = null,
		public ?string $preallocated_id = null,
		?UserUploadTrustLevel $upload_trust_level = null,
		public ?string $version_of = null,
	) {
		$this->upload_trust_level = $upload_trust_level ?? throw new LycheeLogicException('Upload trust level must be provided');
	}
}
