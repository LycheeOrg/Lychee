<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/TemporaryModels/OptimizeTables.php';

/**
 * Clean up the schema of the `photos` table.
 *
 * - Drop `photos.filesize`: the size of a photo moved to its size variants
 *   in 2022 (see 2022_02_02_203008_filesize_size_variants), but the column
 *   could not be dropped on SQLite at the time and has only held 0 since.
 * - Rename `photos.type` to `photos.mime_type`, which says what the column
 *   holds (a MIME type, not the kind of photo), and rebuild its index.
 * - Rename the photo sorting value `type` to `mime_type` in the
 *   `sorting_photos_col` config and in the per-album `sorting_col`.
 */
return new class() extends Migration {
	private const string TABLE = 'photos';
	private const string FILESIZE_COL = 'filesize';
	private const string OLD_COL = 'type';
	private const string NEW_COL = 'mime_type';
	private const string OLD_INDEX = 'photos_album_id_is_highlighted_type_index';
	private const string NEW_INDEX = 'photos_is_highlighted_mime_type_index';
	private const string SORTING_CONFIG = 'sorting_photos_col';

	private readonly OptimizeTables $optimize;

	public function __construct()
	{
		$this->optimize = new OptimizeTables();
	}

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		if (Schema::hasColumn(self::TABLE, self::FILESIZE_COL)) {
			Schema::table(self::TABLE, function (Blueprint $table): void {
				$table->dropColumn(self::FILESIZE_COL);
			});
		}

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, self::OLD_INDEX);
		});

		if (Schema::hasColumn(self::TABLE, self::OLD_COL)) {
			Schema::table(self::TABLE, function (Blueprint $table): void {
				$table->renameColumn(self::OLD_COL, self::NEW_COL);
			});
		}

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, self::NEW_INDEX);
			$table->index(['is_highlighted', self::NEW_COL], self::NEW_INDEX);
		});

		$this->renameSortingValue(self::OLD_COL, self::NEW_COL);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		$this->renameSortingValue(self::NEW_COL, self::OLD_COL);

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, self::NEW_INDEX);
		});

		if (Schema::hasColumn(self::TABLE, self::NEW_COL)) {
			Schema::table(self::TABLE, function (Blueprint $table): void {
				$table->renameColumn(self::NEW_COL, self::OLD_COL);
			});
		}

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, self::OLD_INDEX);
			$table->index(['is_highlighted', self::OLD_COL], self::OLD_INDEX);
		});

		// The column only ever held 0 since the sizes moved to the size variants.
		if (!Schema::hasColumn(self::TABLE, self::FILESIZE_COL)) {
			Schema::table(self::TABLE, function (Blueprint $table): void {
				$table->unsignedBigInteger(self::FILESIZE_COL)->nullable(false)->default(0);
			});
		}
	}

	/**
	 * Rename a photo sorting value in the global config (value and allowed range)
	 * and in the per-album photo sorting.
	 */
	private function renameSortingValue(string $from, string $to): void
	{
		$config = DB::table('configs')->where('key', '=', self::SORTING_CONFIG)->first(['type_range']);
		if ($config !== null) {
			$range = array_map(fn (string $value): string => $value === $from ? $to : $value, explode('|', $config->type_range));
			DB::table('configs')
				->where('key', '=', self::SORTING_CONFIG)
				->update(['type_range' => implode('|', $range)]);
		}

		DB::table('configs')
			->where('key', '=', self::SORTING_CONFIG)
			->where('value', '=', $from)
			->update(['value' => $to]);

		DB::table('base_albums')
			->where('sorting_col', '=', $from)
			->update(['sorting_col' => $to]);
	}
};
