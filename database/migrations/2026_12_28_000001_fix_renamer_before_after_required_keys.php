<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `renamer_enforced_before` and `renamer_enforced_after` apply the rules of the
 * owner next to those of the user. With `renamer_enforced` on, only the rules of
 * the owner are applied and both do nothing, so they must not require it: the
 * settings page locked them exactly when they had an effect.
 */
return new class() extends Migration {
	private const array KEYS = ['renamer_enforced_before', 'renamer_enforced_after'];

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		DB::table('configs')->whereIn('key', self::KEYS)->update(['required_keys' => 'renamer_enabled']);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		DB::table('configs')->whereIn('key', self::KEYS)->update(['required_keys' => 'renamer_enabled,renamer_enforced']);
	}
};
