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
 * Feature 131 (FR-131-01, ADR-131-01): backup of the position read from the
 * file, so an edited or removed position can be reset. Same precision as
 * `latitude`, `longitude` and `altitude`.
 */
return new class() extends Migration {
	public function up(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			$table->decimal('initial_latitude', 10, 8)->nullable()->default(null)->after('altitude')->comment('backup of the latitude read from the file');
			$table->decimal('initial_longitude', 11, 8)->nullable()->default(null)->after('initial_latitude')->comment('backup of the longitude read from the file');
			$table->decimal('initial_altitude', 10, 4)->nullable()->default(null)->after('initial_longitude')->comment('backup of the altitude read from the file');
		});
	}

	public function down(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			$table->dropColumn(['initial_latitude', 'initial_longitude', 'initial_altitude']);
		});
	}
};
