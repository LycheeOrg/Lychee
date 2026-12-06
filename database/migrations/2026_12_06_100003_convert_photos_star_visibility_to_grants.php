<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Feature 129 (FR-129-20, ADR-129-02): `photos_star_visibility` is replaced by
 * the `grants_highlight` album permission. Its value is converted once:
 * - `anonymous`     → `grants_highlight` on every permission, public included;
 * - `authenticated` → on every user and group permission, not on public ones;
 * - `editor`, or no row → nothing (editors highlight through edit).
 * Then the config row is removed. `down()` recreates it at `editor`; the
 * granted values stay (the grant columns go with the previous migration).
 */
return new class() extends Migration {
	private const KEY = 'photos_star_visibility';

	public function up(): void
	{
		$value = DB::table('configs')->where('key', '=', self::KEY)->value('value') ?? 'editor';

		match ($value) {
			'anonymous' => DB::table('access_permissions')->update(['grants_highlight' => true]),
			'authenticated' => DB::table('access_permissions')
				->where(fn (Builder $q) => $q->whereNotNull('user_id')->orWhereNotNull('user_group_id'))
				->update(['grants_highlight' => true]),
			default => 0,
		};

		DB::table('configs')->where('key', '=', self::KEY)->delete();
	}

	public function down(): void
	{
		if (DB::table('configs')->where('key', '=', self::KEY)->exists()) {
			return;
		}

		DB::table('configs')->insert([
			'key' => self::KEY,
			'value' => 'editor',
			'cat' => 'Gallery',
			'type_range' => 'anonymous|authenticated|editor',
			'description' => 'Who can see and star photos.',
			'details' => 'Option to configure who can see star flag on a photo and star/unstar.',
			'is_secret' => false,
			'is_expert' => false,
			'order' => 10,
			'not_on_docker' => false,
			'level' => 2,
		]);
	}
};
