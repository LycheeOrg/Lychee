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
 * Feature 133 (DO-133-01): comments on regular albums.
 *
 * A comment belongs to one album and goes with it (D9). It may refer to a
 * photo of that album; the reference is cleared when the photo leaves the
 * album (FR-133-06) and when the photo row is purged (`ON DELETE SET NULL`).
 * `user_id` is `NULL` for guests, who give `guest_name` instead (FR-133-05);
 * a user's comments go with the user (D9). `edited_at` is set when the
 * author edits the content (D14).
 */
return new class() extends Migration {
	private const int RANDOM_ID_LENGTH = 24;

	public function up(): void
	{
		if (Schema::hasTable('album_comments')) {
			return;
		}

		Schema::create('album_comments', function (Blueprint $table): void {
			$table->bigIncrements('id');
			$table->char('album_id', self::RANDOM_ID_LENGTH)->nullable(false);
			$table->char('photo_id', self::RANDOM_ID_LENGTH)->nullable(true);
			$table->unsignedInteger('user_id')->nullable(true);
			$table->string('guest_name', 50)->nullable(true);
			$table->text('content')->nullable(false);
			$table->dateTime('edited_at')->nullable(true);
			$table->dateTime('created_at')->nullable(false);
			$table->dateTime('updated_at')->nullable(false);

			$table->index(['album_id', 'id']);
			$table->index(['album_id', 'photo_id', 'id']);
			$table->index('user_id');
			$table->foreign('album_id')->references('id')->on('albums')->cascadeOnDelete();
			$table->foreign('photo_id')->references('id')->on('photos')->nullOnDelete();
			$table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('album_comments');
	}
};
