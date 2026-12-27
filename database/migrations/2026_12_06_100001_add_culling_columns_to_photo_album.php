<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 129 (FR-129-01 … 04, ADR-129-01): highlight, cull status and
 * colour label belong to the photo-in-album.
 *
 * 1. `photo_album` gains `is_highlighted`, `cull_status` (-1 rejected, 0
 *    unflagged, 1 picked; Q-129-23) and `colour_label`.
 * 2. Every row of a photo highlighted so far gets `is_highlighted = true`.
 * 3. `photos.is_highlighted` becomes derived ("highlighted in at least one
 *    album"): it is cleared where no row is highlighted, which only touches
 *    highlighted unsorted photos.
 *
 * `down()` drops the columns; `photos.is_highlighted` keeps its derived values.
 */
return new class() extends Migration {
	private const int CHUNK = 500;

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		if (!Schema::hasColumn('photo_album', 'is_highlighted')) {
			Schema::table('photo_album', function (Blueprint $table): void {
				$table->boolean('is_highlighted')->nullable(false)->default(false);
				$table->tinyInteger('cull_status')->nullable(false)->default(0);
				$table->string('colour_label', 8)->nullable()->default(null);
			});
		}

		DB::table('photos')
			->select('id')
			->where('is_highlighted', '=', true)
			->orderBy('id')
			->chunk(self::CHUNK, function ($photos): void {
				DB::table('photo_album')
					->whereIn('photo_id', $photos->pluck('id')->all())
					->update(['is_highlighted' => true]);
			});

		DB::table('photos')
			->where('is_highlighted', '=', true)
			->whereNotExists(fn (Builder $query) => $query
				->select(DB::raw(1))
				->from('photo_album')
				->whereColumn('photo_album.photo_id', 'photos.id')
				->where('photo_album.is_highlighted', '=', true))
			->update(['is_highlighted' => false]);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('photo_album', function (Blueprint $table): void {
			$table->dropColumn(['is_highlighted', 'cull_status', 'colour_label']);
		});
	}
};
