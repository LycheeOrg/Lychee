<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 134 (DO-134-09, Q-134-24 A, ADR-134-01 decision 7): the hashes a
 * photo row held while an older version was current, the file as stored
 * (`checksum`) and as received (`original_checksum`), keyed by that
 * version's original. One row per older version, none for the current one.
 */
return new class() extends Migration {
	private const string TABLE = 'photo_version_checksums';

	public function up(): void
	{
		Schema::create(self::TABLE, function (Blueprint $table): void {
			$table->unsignedBigInteger('size_variant_id')->primary();
			$table->string('checksum', 40)->nullable(false);
			$table->string('original_checksum', 40)->nullable(false);
			$table->index('checksum');
			$table->index('original_checksum');
			$table->foreign('size_variant_id')->references('id')->on('size_variants')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists(self::TABLE);
	}
};
