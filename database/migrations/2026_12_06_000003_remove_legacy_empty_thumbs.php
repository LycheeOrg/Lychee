<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Remove thumbs that point at the bare `thumb/` folder.
 *
 * The 2021 refactor of the models gave every photo a thumb row, even a video
 * or raw file uploaded without FFmpeg or Imagick, which had no thumbnail.
 * Those rows have no file and a file size of 0: the diagnostics keep listing
 * them, `lychee:variant_filesize` cannot fix them, and `lychee:video_data`
 * skips their video because it already "has" a thumb.
 */
return new class() extends Migration {
	private const int THUMB = 7;

	public function up(): void
	{
		$deleted = DB::table('size_variants')
			->where('type', '=', self::THUMB)
			->where('short_path', '=', 'thumb/')
			->where('filesize', '=', 0)
			->delete();

		Log::notice(sprintf('Removed %d thumbs without a file.', $deleted));
	}

	public function down(): void
	{
		// The rows pointed at no file: there is nothing to restore.
	}
};
