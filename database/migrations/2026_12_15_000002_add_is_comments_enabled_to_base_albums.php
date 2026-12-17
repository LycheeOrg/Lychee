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
 * Feature 133 (FR-133-03, Q-133-12 B): comments per album, Default (`NULL`,
 * follows `comments_default`), On or Off. Only regular albums use it (FR-133-04).
 */
return new class() extends Migration {
	public function up(): void
	{
		if (Schema::hasColumn('base_albums', 'is_comments_enabled')) {
			return;
		}

		Schema::table('base_albums', function (Blueprint $table): void {
			$table->boolean('is_comments_enabled')->nullable(true)->default(null);
		});
	}

	public function down(): void
	{
		Schema::table('base_albums', function (Blueprint $table): void {
			$table->dropColumn('is_comments_enabled');
		});
	}
};
