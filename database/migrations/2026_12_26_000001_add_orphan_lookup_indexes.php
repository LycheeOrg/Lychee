<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 141 (NFR-141-02): `lychee:ghostbuster` looks up, for each file
 * without a `short_path` row, whether a watermarked copy, an album track or
 * a face crop names it. These columns had no index.
 */
return new class() extends Migration {
	/** table => [column, index] */
	private const array INDEXES = [
		'size_variants' => ['short_path_watermarked', 'size_variants_short_path_watermarked_index'],
		'tracks' => ['file_name', 'tracks_file_name_index'],
		'faces' => ['crop_token', 'faces_crop_token_index'],
	];

	public function up(): void
	{
		foreach (self::INDEXES as $table_name => [$column, $index]) {
			if (Schema::hasIndex($table_name, $index)) {
				continue;
			}

			Schema::table($table_name, function (Blueprint $table) use ($column, $index): void {
				$table->index($column, $index);
			});
		}
	}

	public function down(): void
	{
		foreach (self::INDEXES as $table_name => [, $index]) {
			if (!Schema::hasIndex($table_name, $index)) {
				continue;
			}

			Schema::table($table_name, function (Blueprint $table) use ($index): void {
				$table->dropIndex($index);
			});
		}
	}
};
