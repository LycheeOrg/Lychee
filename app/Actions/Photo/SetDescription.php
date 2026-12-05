<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Jobs\EmbedMetadataJob;
use App\Models\Photo;
use App\Repositories\ConfigManager;

/**
 * Set the description of a photo (MCP `set_photo_description`, Feature 125).
 * Same side effect as `PATCH /api/v2/Photo`: the metadata embedding job.
 */
class SetDescription
{
	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	public function do(Photo $photo, ?string $description): void
	{
		$photo->description = $description;
		$photo->save();

		EmbedMetadataJob::dispatchIf($this->config_manager->getValueAsBool('embed_metadata_in_files_enabled'), $photo);
	}
}
