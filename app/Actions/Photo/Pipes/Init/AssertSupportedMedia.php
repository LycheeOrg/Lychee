<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Init;

use App\DTO\PhotoCreate\InitDTO;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Services\Image\FileExtensionService;

/**
 * Assert whether we support said file.
 */
class AssertSupportedMedia extends AbstractInitPipe
{
	public function __construct(
		private readonly FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws MediaFileUnsupportedException
	 * @throws MediaFileOperationException
	 */
	protected function execute(InitDTO $state, \Closure $next): InitDTO
	{
		// Feature 136, FR-136-06: a RAW already found in the library is not converted, and is not stored again:
		// the check is for the converted file, which does not exist then.
		if ($state->duplicate !== null) {
			return $next($state);
		}

		$this->file_extension_service->assertIsSupportedMediaOrAcceptedRaw(
			$state->source_file->getPath(),
			$state->source_file->getMimeType(),
			$state->source_file->getOriginalExtension()
		);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.assert_supported_media';
	}
}
