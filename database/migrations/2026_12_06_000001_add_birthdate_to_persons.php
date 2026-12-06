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
 * Feature 128 (FR-128-01): optional birthdate of a person and its privacy switches.
 * A year-only birthdate is stored as 1 January of that year with is_birthdate_year_only set.
 */
return new class() extends Migration {
	public function up(): void
	{
		Schema::table('persons', function (Blueprint $table): void {
			$table->date('birthdate')->nullable()->after('is_searchable');
			$table->boolean('is_birthdate_year_only')->default(false)->after('birthdate');
			$table->boolean('is_birthdate_hidden')->default(false)->after('is_birthdate_year_only');
			$table->boolean('is_age_hidden')->default(false)->after('is_birthdate_hidden');
		});
	}

	public function down(): void
	{
		Schema::table('persons', function (Blueprint $table): void {
			$table->dropColumn(['birthdate', 'is_birthdate_year_only', 'is_birthdate_hidden', 'is_age_hidden']);
		});
	}
};
