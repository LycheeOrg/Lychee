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
 * Feature 140 (FR-140-09, ADR-140-01): the watermark tone of a photo,
 * `auto`, `light` or `dark` (`App\Enum\WatermarkTone`). Existing photos read
 * `auto` through the default; `down()` drops the column with its values.
 */
return new class() extends Migration {
	public function up(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			$table->string('watermark_tone', 5)->default('auto')->comment('auto, light or dark (Feature 140)');
		});
	}

	public function down(): void
	{
		Schema::table('photos', function (Blueprint $table): void {
			$table->dropColumn('watermark_tone');
		});
	}
};
