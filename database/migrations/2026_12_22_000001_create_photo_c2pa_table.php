<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 138 (DO-138-01): the verdict on the C2PA manifest ("Content
 * Credentials") of a file of a photo.
 *
 * One row per checked file, keyed by its size variant (D16, Q-138-09 B): the
 * RAW for a RAW upload Lychee converts, else the ORIGINAL; each version of a
 * photo keeps the verdict of its own file. A checked file has a row also
 * when it carries no manifest (`state = none`), so "no row" means "not
 * checked yet" (D4). A file that could not be checked has `failure` set and
 * `state` `NULL`. `is_upload_check` tells whether the file was checked as
 * uploaded or later, as stored; `is_file_modified` whether Lychee rewrote it
 * since (FR-138-05). `report` is the validator's JSON report (D7). The row
 * goes with its size variant (`ON DELETE CASCADE`).
 */
return new class() extends Migration {
	public function up(): void
	{
		if (Schema::hasTable('photo_c2pa')) {
			return;
		}

		Schema::create('photo_c2pa', function (Blueprint $table): void {
			$table->unsignedBigInteger('size_variant_id')->nullable(false);
			$table->string('state', 10)->nullable();
			$table->string('trust_list', 10)->nullable();
			$table->boolean('is_upload_check')->nullable(false)->default(false);
			$table->boolean('is_file_modified')->nullable(false)->default(false);
			$table->json('report')->nullable();
			$table->string('failure', 20)->nullable();
			$table->string('validator_version', 20)->nullable();
			$table->char('trust_revision', 16)->nullable();
			$table->dateTime('created_at')->nullable(false);
			$table->dateTime('updated_at')->nullable(false);

			$table->primary('size_variant_id');
			$table->index('state');
			$table->foreign('size_variant_id')->references('id')->on('size_variants')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('photo_c2pa');
	}
};
