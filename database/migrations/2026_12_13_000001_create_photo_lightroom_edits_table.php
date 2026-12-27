<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 132 (DO-132-01): the Lightroom develop settings of a photo, as
 * php-exif reads them (`LightroomEdit::$rawSettings`), stored as JSON.
 *
 * Every photo checked by the import or the backfill gets a row; `settings`
 * is `NULL` when its file has no develop edit (D2), so "no row" means "not
 * checked yet". `failure` tells why the backfill could not read the file
 * (`missing_file`, `unreadable`, Q-132-11 A), `NULL` when it could. The
 * row goes with the photo (`ON DELETE CASCADE`).
 */
return new class() extends Migration {
	private const int RANDOM_ID_LENGTH = 24;

	public function up(): void
	{
		if (Schema::hasTable('photo_lightroom_edits')) {
			return;
		}

		Schema::create('photo_lightroom_edits', function (Blueprint $table): void {
			$table->char('photo_id', self::RANDOM_ID_LENGTH)->nullable(false);
			$table->json('settings')->nullable();
			$table->string('failure', 20)->nullable();
			$table->dateTime('created_at')->nullable(false);
			$table->dateTime('updated_at')->nullable(false);
			$table->primary('photo_id');
			$table->foreign('photo_id')->references('id')->on('photos')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('photo_lightroom_edits');
	}
};
