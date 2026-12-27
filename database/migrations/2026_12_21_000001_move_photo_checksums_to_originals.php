<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/TemporaryModels/OptimizeTables.php';

/**
 * Feature 136 (FR-136-01, FR-136-02): the hashes of a photo's current file
 * move from `photos` into `photo_version_checksums`, under the photo's
 * current original, where the older versions' already are.
 */
return new class() extends Migration {
	private const string TABLE = 'photo_version_checksums';
	private const int ORIGINAL = 1;
	private const int CURRENT_VERSION = 0;
	private const array COLUMNS = ['checksum', 'original_checksum'];

	private readonly OptimizeTables $optimize;

	public function __construct()
	{
		$this->optimize = new OptimizeTables();
	}

	public function up(): void
	{
		DB::table(self::TABLE)->insertUsing(
			['size_variant_id', 'checksum', 'original_checksum'],
			DB::table('size_variants')
				->join('photos', 'photos.id', '=', 'size_variants.photo_id')
				->where('size_variants.type', '=', self::ORIGINAL)
				->where('size_variants.version', '=', self::CURRENT_VERSION)
				->whereNotExists(fn ($query) => $query->from(self::TABLE)->whereColumn(self::TABLE . '.size_variant_id', '=', 'size_variants.id'))
				->select(['size_variants.id', 'photos.checksum', 'photos.original_checksum'])
		);

		Schema::table('photos', function (Blueprint $table): void {
			foreach (self::COLUMNS as $column) {
				$this->optimize->dropIndexIfExists($table, [$column]);
			}
		});
		Schema::table('photos', function (Blueprint $table): void {
			$table->dropColumn(self::COLUMNS);
		});
	}

	public function down(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			foreach (self::COLUMNS as $column) {
				$table->string($column, 40)->nullable(false)->default('');
			}
		});

		foreach (self::COLUMNS as $column) {
			DB::table('photos')->update([$column => DB::raw('COALESCE((' . $this->currentRows()->select(self::TABLE . '.' . $column)->toSql() . "), '')")]);
		}
		DB::table(self::TABLE)->whereIn('size_variant_id', $this->currentOriginals())->delete();

		Schema::table('photos', function (Blueprint $table): void {
			foreach (self::COLUMNS as $column) {
				$table->index($column);
			}
		});
	}

	/**
	 * The row of the current original of the photo of the outer query; no bindings, so its SQL can be inlined.
	 */
	private function currentRows(): Builder
	{
		return DB::table(self::TABLE)
			->join('size_variants', 'size_variants.id', '=', self::TABLE . '.size_variant_id')
			->whereColumn('size_variants.photo_id', '=', 'photos.id')
			->whereRaw('size_variants.type = ' . self::ORIGINAL)
			->whereRaw('size_variants.version = ' . self::CURRENT_VERSION)
			->limit(1);
	}

	private function currentOriginals(): Builder
	{
		return DB::table('size_variants')
			->whereNotNull('photo_id')
			->where('type', '=', self::ORIGINAL)
			->where('version', '=', self::CURRENT_VERSION)
			->select('id');
	}
};
