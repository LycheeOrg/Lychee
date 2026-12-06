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
 * Feature 129, FR-129-18: per-album override of the hide-rejected setting
 * (null = the instance config `rejected_photos_visibility`).
 */
return new class() extends Migration {
	public function up(): void
	{
		if (Schema::hasColumn('albums', 'rejected_photos_visibility')) {
			return;
		}

		Schema::table('albums', function (Blueprint $table): void {
			$table->string('rejected_photos_visibility', 24)->nullable()->default(null);
		});
	}

	public function down(): void
	{
		Schema::table('albums', function (Blueprint $table): void {
			$table->dropColumn('rejected_photos_visibility');
		});
	}
};
