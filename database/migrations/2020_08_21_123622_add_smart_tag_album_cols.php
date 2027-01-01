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
	private const string ALBUM = 'albums';
	private const string SMART_COLUMN_NAME = 'smart';
	private const string SHOWTAGS_COLUMN_NAME = 'showtags';

	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		Schema::table(self::ALBUM, function ($table): void {
			$table->boolean(self::SMART_COLUMN_NAME)->default(false)->after('license');
		});
		Schema::table(self::ALBUM, function ($table): void {
			$table->text(self::SHOWTAGS_COLUMN_NAME)->after(self::SMART_COLUMN_NAME)->nullable();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table(self::ALBUM, function (Blueprint $table): void {
			$table->dropColumn(self::SMART_COLUMN_NAME);
		});
		Schema::table(self::ALBUM, function (Blueprint $table): void {
			$table->dropColumn(self::SHOWTAGS_COLUMN_NAME);
		});
	}
};