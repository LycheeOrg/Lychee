<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every NSFW scan result replaces the photo's findings by photo_id.
 * MySQL already indexes that foreign key column, SQLite and PostgreSQL do not.
 */
return new class() extends Migration {
	private const string TABLE = 'nsfw_detections';
	private const string INDEX = 'nsfw_detections_photo_id_index';

	public function up(): void
	{
		if (Schema::hasIndex(self::TABLE, ['photo_id'])) {
			return;
		}

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$table->index('photo_id', self::INDEX);
		});
	}

	public function down(): void
	{
		// Only drop the index this migration added: on MySQL the foreign key relies on its own one.
		if (!Schema::hasIndex(self::TABLE, self::INDEX)) {
			return;
		}

		Schema::table(self::TABLE, function (Blueprint $table): void {
			$table->dropIndex(self::INDEX);
		});
	}
};
