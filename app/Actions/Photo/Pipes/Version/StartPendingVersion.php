<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\DTO\PhotoCreate\VersionDTO;
use App\Models\Extensions\SizeVariants;
use App\Models\SizeVariant;

/**
 * Feature 134 (FR-134-05, ADR-134-01): the generation pipes write the new
 * variants into the photo's `size_variants`; here that relation becomes an
 * empty pending set, so they are written at version -1, invisible to every
 * reader, and the naming strategy finds no original to reuse the folder of.
 *
 * Also keeps the photo's dates as they are now, for `PhotoSaved`.
 */
class StartPendingVersion extends AbstractVersionPipe
{
	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		$state->previous_dates = [$state->photo->id => [
			'created_at' => $state->photo->getRawOriginal('created_at'),
			'taken_key' => $state->photo->getRawOriginal('taken_key'),
		]];
		$state->photo->setRelation('size_variants', new SizeVariants($state->photo, null, SizeVariant::PENDING_VERSION));

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.start_pending_version';
	}
}
