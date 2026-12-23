<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\Contracts\Models\SizeVariantFactory;
use App\DTO\PhotoCreate\VersionDTO;

/**
 * Feature 134 (FR-134-05, S-134-65): generates the smaller sizes of the
 * pending set.
 *
 * The generation of {@see \App\Actions\Photo\Pipes\Standalone\CreateSizeVariants},
 * without its catch: a new photo keeps its original when a size fails, but a
 * version never becomes current without its sizes. The error reaches the
 * discard of the failed upload, and the photo stays on its current version.
 */
class CreateVersionSizeVariants extends AbstractVersionPipe
{
	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		if ($state->source_image?->isLoaded() === true) {
			$size_variant_factory = resolve(SizeVariantFactory::class);
			$size_variant_factory->init($state->photo, $state->source_image, $state->naming_strategy);
			$size_variant_factory->createSizeVariants();
		}

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.create_size_variants';
	}
}
