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
 * Feature 126 (DO-126-02, ADR-126-02): photos whose original the resize job
 * could not process (symbolic link, animated, failure).
 *
 * The Maintenance count and batches and `lychee:resize-originals` leave them
 * out. The row goes with the photo (`ON DELETE CASCADE`).
 *
 * Rolling back drops the table: these originals are then selected again.
 */
return new class() extends Migration {
	private const int RANDOM_ID_LENGTH = 24;

	public function up(): void
	{
		if (Schema::hasTable('original_resize_skips')) {
			return;
		}

		Schema::create('original_resize_skips', function (Blueprint $table): void {
			$table->char('photo_id', self::RANDOM_ID_LENGTH)->nullable(false);
			$table->string('reason', 20)->nullable(false);
			$table->dateTime('created_at')->nullable(false);
			$table->primary('photo_id');
			$table->foreign('photo_id')->references('id')->on('photos')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('original_resize_skips');
	}
};
