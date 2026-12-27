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
 * Feature 137 (FR-137-02, FR-137-03, DO-137-02, DO-137-03): the video of a
 * live photo becomes a `size_variants` row of type `LIVE`, its hash a row of
 * `photo_version_checksums`. No file is read: the rows start with a file
 * size of 0, filled later by the maintenance for missing file sizes.
 */
return new class() extends Migration {
	private const string HASHES = 'photo_version_checksums';
	private const int ORIGINAL = 1;
	private const int LIVE = 9;
	private const int CURRENT_VERSION = 0;
	private const string LOCAL_DISK = 'images';

	private readonly OptimizeTables $optimize;

	public function __construct()
	{
		$this->optimize = new OptimizeTables();
	}

	public function up(): void
	{
		Schema::table('album_size_statistics', function (Blueprint $table): void {
			$table->unsignedBigInteger('size_live')->default(0)->after('size_raw');
		});

		DB::table('size_variants')->insertUsing(
			['photo_id', 'type', 'version', 'short_path', 'storage_disk', 'width', 'height', 'ratio', 'filesize'],
			DB::table('photos')
				->leftJoin('size_variants as original', fn ($join) => $join
					->on('original.photo_id', '=', 'photos.id')
					->where('original.type', '=', self::ORIGINAL)
					->where('original.version', '=', self::CURRENT_VERSION))
				->whereNotNull('photos.live_photo_short_path')
				->where('photos.live_photo_short_path', '<>', '')
				->select([
					'photos.id',
					DB::raw(self::LIVE),
					DB::raw(self::CURRENT_VERSION),
					'photos.live_photo_short_path',
					DB::raw("COALESCE(original.storage_disk, '" . self::LOCAL_DISK . "')"),
					DB::raw('COALESCE(original.width, 0)'),
					DB::raw('COALESCE(original.height, 0)'),
					DB::raw('COALESCE(original.ratio, 1)'),
					DB::raw('0'),
				])
		);

		DB::table(self::HASHES)->insertUsing(
			['size_variant_id', 'checksum', 'original_checksum'],
			$this->liveRows()
				->join('photos', 'photos.id', '=', 'size_variants.photo_id')
				->whereNotNull('photos.live_photo_checksum')
				->select(['size_variants.id', 'photos.live_photo_checksum', 'photos.live_photo_checksum as original_checksum'])
		);

		Schema::table('photos', function (Blueprint $table): void {
			$this->optimize->dropIndexIfExists($table, ['live_photo_checksum']);
		});
		Schema::table('photos', function (Blueprint $table): void {
			$table->dropColumn(['live_photo_short_path', 'live_photo_checksum']);
		});
	}

	public function down(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			$table->string('live_photo_short_path')->nullable()->default(null);
			$table->string('live_photo_checksum', 40)->nullable()->default(null);
		});

		DB::table('photos')->update([
			'live_photo_short_path' => DB::raw('(' . $this->ofThePhoto('size_variants.short_path') . ')'),
			'live_photo_checksum' => DB::raw('(' . $this->ofThePhoto(self::HASHES . '.checksum') . ')'),
		]);

		DB::table(self::HASHES)->whereIn('size_variant_id', $this->liveRows()->select('size_variants.id'))->delete();
		DB::table('size_variants')->where('type', '=', self::LIVE)->delete();

		Schema::table('photos', function (Blueprint $table): void {
			$table->index('live_photo_checksum');
		});
		Schema::table('album_size_statistics', function (Blueprint $table): void {
			$table->dropColumn('size_live');
		});
	}

	private function liveRows(): Builder
	{
		return DB::table('size_variants')
			->where('size_variants.type', '=', self::LIVE)
			->where('size_variants.version', '=', self::CURRENT_VERSION);
	}

	/**
	 * A column of the LIVE row (or of its hash row) of the photo of the outer query; no bindings, so its SQL can be inlined.
	 */
	private function ofThePhoto(string $column): string
	{
		return DB::table('size_variants')
			->leftJoin(self::HASHES, self::HASHES . '.size_variant_id', '=', 'size_variants.id')
			->whereColumn('size_variants.photo_id', '=', 'photos.id')
			->whereRaw('size_variants.type = ' . self::LIVE)
			->whereRaw('size_variants.version = ' . self::CURRENT_VERSION)
			->limit(1)
			->select($column)
			->toSql();
	}
};
