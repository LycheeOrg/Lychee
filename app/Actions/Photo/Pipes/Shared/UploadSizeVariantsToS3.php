<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Shared;

use App\Assets\Features;
use App\Contracts\PhotoCreate\PhotoDTO;
use App\Contracts\PhotoCreate\PhotoPipe;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Enum\SizeVariantType;
use App\Jobs\UploadSizeVariantToS3Job;
use App\Models\SizeVariant;
use Illuminate\Foundation\Bus\PendingDispatch;

/**
 * Upload SizeVariants to S3 once done (if enabled).
 * Note that we first create the job, then we dispatch it.
 * This allows to manage the queue properly and see it in the feedback.
 */
class UploadSizeVariantsToS3 implements PhotoPipe
{
	public function handle(PhotoDTO $state, \Closure $next): PhotoDTO
	{
		// Feature 126: the auto-resize job dispatches these uploads once done.
		if ($state instanceof StandaloneDTO && $state->s3_upload_deferred) {
			return $next($state);
		}

		if (Features::active('use-s3')) {
			// @codeCoverageIgnoreStart
			$state->getPhoto()->size_variants->toCollection()
				->filter(fn ($v): bool => $v !== null && $v->type !== SizeVariantType::PLACEHOLDER)
				->map(fn (SizeVariant $variant): UploadSizeVariantToS3Job => new UploadSizeVariantToS3Job($variant, $state->getPhoto()->owner_id))
				->each(fn ($job): PendingDispatch => dispatch($job));
			// @codeCoverageIgnoreEnd
		}

		return $next($state);
	}
}
