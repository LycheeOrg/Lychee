<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
	private const string ALBUM = 'albums';
	private const string ASPECT_RATIO_COLUMN_NAME = 'album_thumb_aspect_ratio';

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		Schema::table(self::ALBUM, function ($table): void {
			$table->string(self::ASPECT_RATIO_COLUMN_NAME, 6)->nullable()->default(null)->after('license');
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table(self::ALBUM, function (Blueprint $table): void {
			$table->dropColumn(self::ASPECT_RATIO_COLUMN_NAME);
		});
	}
};
