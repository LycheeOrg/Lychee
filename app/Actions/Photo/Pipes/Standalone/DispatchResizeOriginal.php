<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\Actions\Photo\ResizeOriginal\Eligibility;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Assets\Features;
use App\DTO\ImageDimension;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Enum\ResizeSkipReason;
use App\Image\ResizeTarget;
use App\Jobs\ResizeOriginalJob;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;

/**
 * Dispatches the auto-resize of the new original (Feature 126, FR-126-01).
 *
 * Runs once the size variants, watermarks and placeholder exist, before the
 * S3 upload. When S3 is on, the job takes over the S3 upload of the photo
 * so that the two never run at the same time (FR-126-10, ADR-126-01).
 */
class DispatchResizeOriginal extends AbstractStandalonePipe
{
	public function __construct(
		private readonly ConfigManager $config_manager,
		private readonly Eligibility $eligibility,
	) {
	}

	protected function execute(StandaloneDTO $state, \Closure $next): StandaloneDTO
	{
		if ($this->shouldResize($state->photo)) {
			try {
				$then_upload_to_s3 = Features::active('use-s3');
				ResizeOriginalJob::dispatch($state->photo, $then_upload_to_s3);
				$state->s3_upload_deferred = $then_upload_to_s3;
			} catch (\Throwable $e) {
				// The upload goes on; the S3 upload is not deferred then.
				Log::error('Failed to dispatch ResizeOriginalJob: ' . $e->getMessage());
			}
		}

		return $next($state);
	}

	private function shouldResize(Photo $photo): bool
	{
		$settings = ResizeSettings::fromConfig($this->config_manager);
		if (!$settings->isActive() || $this->eligibility->check($photo) instanceof ResizeSkipReason) {
			return false;
		}

		$original = $photo->size_variants->getOriginal();

		return $original !== null &&
			ResizeTarget::compute(new ImageDimension($original->width, $original->height), $settings->max_long_edge, $settings->max_short_edge) !== null;
	}

	protected function getSpanName(): string
	{
		return 'photo.dispatch_resize_original';
	}
}
