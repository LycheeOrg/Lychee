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
 * Credentials") of a photo's file.
 *
 * Every photo that was checked has a row, also when its file carries no
 * manifest (`state = none`), so "no row" means "not checked yet" (D4). A
 * file that could not be checked has `failure` set and `state` `NULL`.
 * `is_upload_check` tells whether the file was checked as uploaded or later,
 * as stored; `is_file_modified` whether Lychee rewrote the checked file
 * since (FR-138-05). `report` is the validator's JSON report (D7). The row
 * goes with the photo (`ON DELETE CASCADE`).
 */
return new class() extends Migration {
	private const RANDOM_ID_LENGTH = 24;

	public function up(): void
	{
		if (Schema::hasTable('photo_c2pa')) {
			return;
		}

		Schema::create('photo_c2pa', function (Blueprint $table): void {
			$table->char('photo_id', self::RANDOM_ID_LENGTH)->nullable(false);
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

			$table->primary('photo_id');
			$table->index('state');
			$table->foreign('photo_id')->references('id')->on('photos')->cascadeOnDelete();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('photo_c2pa');
	}
};
