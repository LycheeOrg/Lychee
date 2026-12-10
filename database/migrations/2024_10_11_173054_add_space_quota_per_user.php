<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		Schema::table('users', function (Blueprint $table): void {
			$table->bigInteger('quota_kb')->nullable(true)->default(null);
			$table->text('description')->nullable(true)->default(null);
			$table->text('note')->nullable(true)->default(null);
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::table('users', function (Blueprint $table): void {
			$table->dropColumn('quota_kb');
		});

		Schema::table('users', function (Blueprint $table): void {
			$table->dropColumn('description');
		});
		Schema::table('users', function (Blueprint $table): void {
			$table->dropColumn('note');
		});
	}
};
