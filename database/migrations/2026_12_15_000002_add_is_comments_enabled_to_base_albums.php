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
 * Feature 133 (FR-133-03, Q-133-12 B, Q-133-13 A): comments per album, and
 * guest comments per album, each Default (`NULL`, follows `comments_default`,
 * resp. `comments_guest_default`), On or Off. Only regular albums use them
 * (FR-133-04).
 */
return new class() extends Migration {
	public function up(): void
	{
		foreach (['is_comments_enabled', 'is_guest_comments_enabled'] as $column) {
			if (Schema::hasColumn('base_albums', $column)) {
				continue;
			}

			Schema::table('base_albums', function (Blueprint $table) use ($column): void {
				$table->boolean($column)->nullable(true)->default(null);
			});
		}
	}

	public function down(): void
	{
		Schema::table('base_albums', function (Blueprint $table): void {
			$table->dropColumn(['is_comments_enabled', 'is_guest_comments_enabled']);
		});
	}
};
