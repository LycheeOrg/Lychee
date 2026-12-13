<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature 131 (D7): the "Lightroom & XMP" settings category.
 */
return new class() extends Migration {
	public const CAT = 'Mod Lightroom';

	public function up(): void
	{
		if (DB::table('config_categories')->where('cat', self::CAT)->exists()) {
			return;
		}

		DB::table('config_categories')->insert([
			[
				'cat' => self::CAT,
				'name' => 'Lightroom & XMP',
				'description' => 'Lightroom develop settings, rating and colour label read from the XMP data of photo files.',
				'order' => 28,
			],
		]);
	}

	public function down(): void
	{
		DB::table('config_categories')->where('cat', self::CAT)->delete();
	}
};
