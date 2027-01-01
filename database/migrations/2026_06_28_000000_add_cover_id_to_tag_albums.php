<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
	private const int RANDOM_ID_LENGTH = 24;

	public function up(): void
	{
		Schema::table('tag_albums', function (Blueprint $table): void {
			$table->char('cover_id', self::RANDOM_ID_LENGTH)->nullable()->default(null)->after('id');
			$table->foreign('cover_id')->references('id')->on('photos')->nullOnDelete();
		});
	}

	public function down(): void
	{
		Schema::table('tag_albums', function (Blueprint $table): void {
			$table->dropForeign(['cover_id']);
			$table->dropColumn('cover_id');
		});
	}
};
