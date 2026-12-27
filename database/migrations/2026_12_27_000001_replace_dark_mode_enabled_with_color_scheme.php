<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature 145 (FR-145-01, ADR-145-01): `color_scheme` (light, dark, system)
 * replaces the boolean `dark_mode_enabled` and keeps the current scheme.
 * A plain migration, because BaseConfigMigration cannot carry a value over.
 */
return new class() extends Migration {
	private const string CONFIG = 'config';

	public function up(): void
	{
		DB::transaction(function (): void {
			$dark_mode = DB::table('configs')->where('key', 'dark_mode_enabled')->value('value');
			DB::table('configs')->insert([
				'key' => 'color_scheme',
				'value' => $dark_mode === '0' ? 'light' : 'dark',
				'cat' => self::CONFIG,
				'type_range' => 'light|dark|system',
				'description' => 'Colour scheme of Lychee',
				'details' => "System follows the light or dark setting of each visitor's device. Visitors can still pick their own scheme in the search palette; an administrator's pick there changes this setting.",
				'is_secret' => false,
				'is_expert' => false,
				'level' => 0,
				'order' => 0,
			]);
			DB::table('configs')->where('key', 'dark_mode_enabled')->delete();
		});
	}

	public function down(): void
	{
		DB::transaction(function (): void {
			$color_scheme = DB::table('configs')->where('key', 'color_scheme')->value('value');
			DB::table('configs')->insert([
				'key' => 'dark_mode_enabled',
				'value' => $color_scheme === 'light' ? '0' : '1',
				'cat' => self::CONFIG,
				'type_range' => '0|1',
				'description' => 'Use dark mode for Lychee',
				'details' => '',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 0,
				'order' => 0,
			]);
			DB::table('configs')->where('key', 'color_scheme')->delete();
		});
	}
};
