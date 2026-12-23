<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;

/**
 * Stores the verdict {@see ValidateC2pa} took on the uploaded file (Feature
 * 138, FR-138-04).
 *
 * Must run after the first save, the row referencing the photo, and before
 * `SetParent`, which announces the photo: a listing cached on that
 * announcement already sees `has_c2pa` (FR-138-12). A failure is logged and
 * never costs the photo (NFR-138-01).
 */
class StoreC2paVerdict extends AbstractStandalonePipe
{
	public function __construct(
		private readonly SaveC2paVerdict $save_c2pa_verdict,
		private readonly ConfigManager $config_manager,
	) {
	}

	protected function execute(StandaloneDTO $state, \Closure $next): StandaloneDTO
	{
		if ($state->c2pa_verdict === null) {
			return $next($state);
		}

		try {
			$this->save_c2pa_verdict->do(
				$state->getPhoto()->id,
				$state->c2pa_verdict,
				is_upload_check: true,
				is_file_modified: $this->isCheckedFileRewritten($state),
			);
		} catch (\Throwable $e) {
			Log::warning('Content Credentials could not be validated', [
				'photo_id' => $state->getPhoto()->id,
				'step' => 'store',
				'exception' => $e::class,
				'message' => $e->getMessage(),
			]);
		}

		return $next($state);
	}

	/**
	 * Whether the stored file is no longer the one that was checked
	 * (FR-138-05): the orientation fix re-encoded the original (it left a
	 * backup of the upload) and that backup will not be put back. A RAW
	 * upload is kept as it is, whatever happens to its converted original.
	 */
	private function isCheckedFileRewritten(StandaloneDTO $state): bool
	{
		return $state->raw_source_file === null &&
			$state->backup_file !== null &&
			!$this->config_manager->getValueAsBool('keep_original_untouched');
	}

	protected function getSpanName(): string
	{
		return 'photo.store_c2pa_verdict';
	}
}
