<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Metadata;

use App\DTO\ImageDimension;
use App\Exceptions\ExternalComponentFailedException;
use App\Image\Files\NativeLocalFile;
use Illuminate\Support\Facades\Process;

/**
 * Copies the metadata of one image file into another with `exiftool`
 * (Feature 126, FR-126-03).
 *
 * Used after an original was resized: the new file gets every writable tag
 * of the old one plus its colour profile (`-all:all` does not include it),
 * the orientation set to 1 (the pixels are already upright) and the EXIF
 * pixel size of the new image.
 *
 * Arguments are passed as an array, never through a shell, as in {@see Writer}.
 *
 * The old file is an upload: ExifTool must not parse the JSON metadata it
 * may embed (for example in EXIF `XiaomiSettings`). ExifTool 13.20 to 13.67
 * runs Perl code from such JSON when it copies tags (CVE-2026-151084,
 * GHSA-5w7m-q5vw-rhm2, fixed in 13.68). Ignoring the JSON group is defence
 * in depth; only an up-to-date ExifTool fixes it.
 */
class TagCopier
{
	/**
	 * @throws ExternalComponentFailedException if `exiftool` exits non-zero
	 */
	public function copy(NativeLocalFile $from, NativeLocalFile $to, ImageDimension $dim, string $exiftool_path): void
	{
		$result = Process::run([
			// Empty `exiftool_path` means "resolve via $PATH", see Writer.
			$exiftool_path !== '' ? $exiftool_path : 'exiftool',
			'-api',
			'IgnoreGroups=JSON',
			'-overwrite_original',
			'-TagsFromFile',
			$from->getRealPath(),
			'-all:all',
			'-ICC_Profile',
			'-Orientation#=1',
			'-ExifImageWidth=' . $dim->width,
			'-ExifImageHeight=' . $dim->height,
			$to->getRealPath(),
		]);

		if (!$result->successful()) {
			throw new ExternalComponentFailedException(sprintf('exiftool failed to copy metadata into %s (exit code %d): %s', $to->getRealPath(), $result->exitCode() ?? -1, $result->errorOutput()));
		}
	}
}
