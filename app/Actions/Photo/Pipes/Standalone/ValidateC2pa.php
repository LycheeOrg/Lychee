<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\DTO\PhotoCreate\StandaloneDTO;
use App\Metadata\C2pa\C2paValidator;
use Illuminate\Support\Facades\Log;

/**
 * Validates the Content Credentials of the uploaded file (Feature 138,
 * FR-138-04).
 *
 * Must run before `PlacePhoto`: a C2PA manifest is bound to the bytes of
 * the file, and from there on Lychee may convert or re-encode it. The file
 * checked is the one the user uploaded: the RAW file when Lychee converted
 * it, else the source file (D2). The verdict waits on the DTO until the
 * photo has a row to reference ({@see StoreC2paVerdict}).
 *
 * Validation informs and never refuses an upload: a failure is logged and
 * the import goes on (NFR-138-01).
 */
class ValidateC2pa extends AbstractStandalonePipe
{
	public function __construct(
		private readonly C2paValidator $validator,
	) {
	}

	protected function execute(StandaloneDTO $state, \Closure $next): StandaloneDTO
	{
		try {
			if ($this->validator->isAvailable()) {
				$uploaded = $state->raw_source_file ?? $state->source_file;
				$state->c2pa_verdict = $this->validator->validate($uploaded->getRealPath());
			}
		} catch (\Throwable $e) {
			Log::warning('Content Credentials could not be validated', [
				'step' => 'validate',
				'exception' => $e::class,
				'message' => $e->getMessage(),
			]);
		}

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.validate_c2pa';
	}
}
