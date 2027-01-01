<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The settings that take an image get the type `site_image` (Feature 146):
 * the settings page shows their upload, and only they may hold a `site:` marker.
 */
return new class() extends Migration {
	private const array KEYS = [
		'watermark_photo_id',
		'watermark_photo_id_dark',
		'site_logo',
		'landing_logo',
		'landing_header_logo',
		'landing_background_landscape',
		'landing_background_portrait',
		'sm_card_image_url',
	];

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		DB::table('configs')->whereIn('key', self::KEYS)->update(['type_range' => 'site_image']);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		DB::table('configs')->whereIn('key', self::KEYS)->update(['type_range' => 'string']);
	}
};
