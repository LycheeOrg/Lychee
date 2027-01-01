<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/TemporaryModels/OptimizeTables.php';

/**
 * Drop the legacy old_album_id column from the photos table.
 *
 * When the photo_album pivot was introduced, photos.album_id was renamed to
 * old_album_id for backward compatibility. This migration removes that column
 * and all composite indexes that include it, recreating the is_starred-based
 * indexes without the album_id prefix so that the subsequent rename migration
 * can continue to drop/recreate them by name.
 *
 * Note: pure sort indexes on taken_at, created_at, and type
 * (photos_album_id_taken_at_index, photos_album_id_created_at_index,
 * photos_album_id_type_index) are dropped and not recreated because standalone
 * single-column indexes on those columns already exist.
 */
return new class() extends Migration {
	private const string TABLE = 'photos';
	private const string OLD_COL = 'old_album_id';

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
		// ----------------------------------------------------------------
		// Step 1: Drop all indexes that include old_album_id
		// ----------------------------------------------------------------
		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_taken_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_created_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_type_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_created_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_taken_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_type_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_description_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_description(128)_index');
		});

		if (DB::getDriverName() === 'sqlite') {
			try {
				// lychee[2334128]:
				// lychee[2334128]:   SQLSTATE[HY000]: General error: 1 error in index idx_876e0d91137abcf after
				// lychee[2334128]:   drop column: no such column: "old_album_id" - should this be a string liter
				// lychee[2334128]:   al in single-quotes? (Connection: sqlite, Database: /var/www/html/Lychee/da
				// lychee[2334128]:   tabase/database.sqlite, SQL: alter table "photos" drop column "old_album_id
				// lychee[2334128]:   ")
				// solution: https://github.com/LycheeOrg/Lychee/discussions/4137#discussioncomment-15976761
				// workaround: drop the index by name instead of dropping the column first
				DB::statement('DROP INDEX idx_876e0d91137abcf;');
			} catch (\Throwable) {
				// Ignore if the index does not exist
			}
		}

		// ----------------------------------------------------------------
		// Step 2: Drop the old_album_id column
		// ----------------------------------------------------------------
		if (Schema::hasColumn(self::TABLE, self::OLD_COL)) {
			Schema::table(self::TABLE, function (Blueprint $table): void {
				$table->dropColumn(self::OLD_COL);
			});
		}

		// ----------------------------------------------------------------
		// Step 3: Recreate the is_starred composite indexes without old_album_id,
		// keeping the same index names so the rename migration can drop them.
		// The pure sort indexes (taken_at, created_at, type) are not recreated
		// as equivalent single-column indexes already exist.
		// ----------------------------------------------------------------
		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_index');
			$table->index(['is_starred'], 'photos_album_id_is_starred_index');

			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_created_at_index');
			$table->index(['is_starred', 'created_at'], 'photos_album_id_is_starred_created_at_index');

			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_taken_at_index');
			$table->index(['is_starred', 'taken_at'], 'photos_album_id_is_starred_taken_at_index');

			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_type_index');
			$table->index(['is_starred', 'type'], 'photos_album_id_is_starred_type_index');

			if (DB::getDriverName() === 'mysql') {
				$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_description(128)_index');
			}
		});

		if (DB::getDriverName() === 'mysql') {
			DB::statement('ALTER TABLE `photos` ADD INDEX `photos_album_id_is_starred_description(128)_index`(`is_starred`, `description`(128))');
		}
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		// ----------------------------------------------------------------
		// Step 1: Drop the is_starred indexes created in up()
		// ----------------------------------------------------------------
		Schema::table(self::TABLE, function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_created_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_taken_at_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_type_index');
			$this->optimize->dropIndexIfExists($table, 'photos_album_id_is_starred_description(128)_index');
		});

		// ----------------------------------------------------------------
		// Step 2: Re-add old_album_id as a nullable char column
		// ----------------------------------------------------------------
		Schema::table(self::TABLE, function (Blueprint $table): void {
			$table->char(self::OLD_COL, 24)->nullable()->default(null);
		});

		// ----------------------------------------------------------------
		// Step 3: Recreate the original composite indexes with old_album_id
		// ----------------------------------------------------------------
		Schema::table(self::TABLE, function (Blueprint $table): void {
			$table->index([self::OLD_COL, 'taken_at'], 'photos_album_id_taken_at_index');
			$table->index([self::OLD_COL, 'created_at'], 'photos_album_id_created_at_index');
			$table->index([self::OLD_COL, 'is_starred'], 'photos_album_id_is_starred_index');
			$table->index([self::OLD_COL, 'type'], 'photos_album_id_type_index');
			$table->index([self::OLD_COL, 'is_starred', 'created_at'], 'photos_album_id_is_starred_created_at_index');
			$table->index([self::OLD_COL, 'is_starred', 'taken_at'], 'photos_album_id_is_starred_taken_at_index');
			$table->index([self::OLD_COL, 'is_starred', 'type'], 'photos_album_id_is_starred_type_index');
		});

		if (DB::getDriverName() === 'mysql') {
			DB::statement('ALTER TABLE `photos` ADD INDEX `photos_album_id_is_starred_description(128)_index`(`' . self::OLD_COL . '`, `is_starred`, `description`(128))');
		}
	}
};
