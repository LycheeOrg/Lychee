<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Events\PhotoSaved;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;

/**
 * Stores the verdict {@see ValidateC2pa} took on the uploaded file (Feature
 * 138, FR-138-04) on the size variant of that file (D16): the RAW for a RAW
 * upload Lychee converted, else the ORIGINAL.
 *
 * Must run after `ReplaceOriginalWithBackup`: only then does the stored
 * original hold its final bytes, and a re-check running meanwhile must not
 * take the re-encoded ones for the upload.
 * For a new photo `SetParent` announced it before: when the verdict carries
 * a manifest, the photo is announced again, so a listing cached meanwhile
 * learns of `has_c2pa` (FR-138-12). For a new version the variant is
 * pending: it becomes the photo's when the version is switched in, which
 * announces it. A failure is logged and never costs the photo (NFR-138-01).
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
			$checked = self::checkedVariant($state);
			if ($checked !== null) {
				$this->save_c2pa_verdict->do(
					$checked->id,
					$state->c2pa_verdict,
					is_upload_check: true,
					is_file_modified: $this->isCheckedFileRewritten($state),
				);
				PhotoSaved::dispatchIf(
					$checked->version === SizeVariant::CURRENT_VERSION && $state->c2pa_verdict->state?->hasManifest() === true,
					[$state->getPhoto()->id],
				);
			}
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
	 * The variant whose file was checked (D2, D16); none when it was not created.
	 */
	private static function checkedVariant(StandaloneDTO $state): ?SizeVariant
	{
		$size_variants = $state->getPhoto()->size_variants;

		return $state->raw_source_file !== null ? $size_variants->getRaw() : $size_variants->getOriginal();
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
