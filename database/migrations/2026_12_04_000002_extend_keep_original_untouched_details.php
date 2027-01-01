<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature 126 (FR-126-11, Q-126-04): `keep_original_untouched` is only about
 * auto-rotation; warn that auto-resize rewrites originals anyway.
 */
return new class() extends Migration {
	private const string KEY = 'keep_original_untouched';
	private const string OLD_DETAILS = 'In case of auto rotation, the original image will be kept untouched.';
	private const string NEW_DETAILS = 'In case of auto rotation, the original image will be kept untouched. <span class="pi pi-exclamation-triangle text-orange-500 mr-1"></span> Only about auto-rotation: with v8, when "Resize the original image at upload" is on, originals larger than its limits are rewritten anyway.';

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		DB::table('configs')->where('key', '=', self::KEY)->update(['details' => self::NEW_DETAILS]);
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		DB::table('configs')->where('key', '=', self::KEY)->update(['details' => self::OLD_DETAILS]);
	}
};
