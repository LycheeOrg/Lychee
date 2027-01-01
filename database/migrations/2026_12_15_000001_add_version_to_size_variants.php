<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/TemporaryModels/OptimizeTables.php';

/**
 * Feature 134 (DO-134-01, ADR-134-01): versions of a photo's size variants.
 *
 * `version` is 0 for the current variants, n ≥ 1 for the n-th previous
 * version and -1 for the pending set of a running upload. The unique index
 * gains the column, and so does the index the ratio tier and Insights read
 * (Feature 108), so `version = 0` is answered from the index.
 *
 * The new unique index is created before the old one is dropped: on MySQL
 * the foreign key on `photo_id` needs an index starting with that column.
 */
return new class() extends Migration {
	private const string OLD_UNIQUE = 'size_variants_photo_id_type_unique';
	private const string NEW_UNIQUE = 'size_variants_photo_id_type_version_unique';
	private const string OLD_WIDE = 'size_variants_photo_id_type_ratio_filesize_width_height_index';
	private const string NEW_WIDE = 'sv_photo_type_version_ratio_dims_index';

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
		Schema::table('size_variants', function (Blueprint $table): void {
			$table->integer('version')->default(0)->after('type');
		});

		Schema::table('size_variants', function (Blueprint $table): void {
			$table->unique(['photo_id', 'type', 'version'], self::NEW_UNIQUE);
			$table->index(['photo_id', 'type', 'version', 'ratio', 'filesize', 'width', 'height'], self::NEW_WIDE);
		});

		Schema::table('size_variants', function (Blueprint $table): void {
			$this->optimize->dropUniqueIfExists($table, self::OLD_UNIQUE);
			$this->optimize->dropIndexIfExists($table, self::OLD_WIDE);
		});
	}

	/**
	 * Reverse the migrations.
	 *
	 * Older and pending versions are dropped: their files stay on disk for
	 * `lychee:ghostbuster` (NFR-134-06). Sold ones (referenced by an order
	 * item) keep their row but are detached from their photo, as a photo
	 * delete does (FR-112-10), so the order item still reaches its file and
	 * `unique(photo_id, type)` can be restored.
	 */
	public function down(): void
	{
		DB::table('size_variants')
			->where('version', '<>', 0)
			->whereExists(fn (Builder $query): Builder => $this->orderItemOf($query))
			->update(['photo_id' => null]);

		DB::table('size_variants')
			->where('version', '<>', 0)
			->whereNotExists(fn (Builder $query): Builder => $this->orderItemOf($query))
			->delete();

		Schema::table('size_variants', function (Blueprint $table): void {
			$table->unique(['photo_id', 'type'], self::OLD_UNIQUE);
			$table->index(['photo_id', 'type', 'ratio', 'filesize', 'width', 'height'], self::OLD_WIDE);
		});

		Schema::table('size_variants', function (Blueprint $table): void {
			$this->optimize->dropUniqueIfExists($table, self::NEW_UNIQUE);
			$this->optimize->dropIndexIfExists($table, self::NEW_WIDE);
		});

		Schema::table('size_variants', function (Blueprint $table): void {
			$table->dropColumn('version');
		});
	}

	/**
	 * Order items referencing the outer `size_variants` row. NULL-safe:
	 * order items delivered by URL have no size variant.
	 */
	private function orderItemOf(Builder $query): Builder
	{
		return $query->select(DB::raw(1))
			->from('order_items as oi')
			->whereColumn('oi.size_variant_id', '=', 'size_variants.id');
	}
};
