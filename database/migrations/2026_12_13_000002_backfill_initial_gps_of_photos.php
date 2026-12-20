<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Feature 131 (FR-131-01, ADR-131-01): until now a position was never
 * edited, so the current one is the one read from the file. One statement,
 * as `2025_01_24_200235_add_initial_taken_at.php`. Only rows with a position
 * (an altitude alone counts) and without any backup are touched: photos
 * without GPS are not rewritten, and a re-run is a no-op.
 */
return new class() extends Migration {
	public function up(): void
	{
		DB::table('photos')
			->whereNull('initial_latitude')
			->whereNull('initial_longitude')
			->whereNull('initial_altitude')
			->where(fn (Builder $query) => $query
				->whereNotNull('latitude')
				->orWhereNotNull('longitude')
				->orWhereNotNull('altitude'))
			->update([
				'initial_latitude' => DB::raw('latitude'),
				'initial_longitude' => DB::raw('longitude'),
				'initial_altitude' => DB::raw('altitude'),
			]);
	}

	public function down(): void
	{
		// Dropping the columns (previous migration) removes the data.
	}
};
