<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Settings;

use App\Contracts\Http\Requests\RequestAttribute;
use Illuminate\Http\UploadedFile;

/**
 * Upload of a site image (Feature 146), allowed to those who may edit the settings.
 */
class UploadSiteImageRequest extends GetAllConfigsRequest
{
	public protected(set) UploadedFile $file;

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::FILE_ATTRIBUTE => ['required', 'file', 'mimetypes:image/png,image/jpeg,image/webp', 'dimensions:min_width=1,min_height=1', 'max:10240'],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var UploadedFile $file */
		$file = $files[RequestAttribute::FILE_ATTRIBUTE];
		$this->file = $file;
	}
}
