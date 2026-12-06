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
 * Feature 129 (FR-129-07, ADR-129-02): highlight and cull become album
 * permissions. Both default to false; edit implies them in the policy, so
 * existing editors need no backfill. The conversion of the former
 * `photos_star_visibility` setting runs in the next migration.
 */
return new class() extends Migration {
	public function up(): void
	{
		if (Schema::hasColumn('access_permissions', 'grants_highlight')) {
			return;
		}

		Schema::table('access_permissions', function (Blueprint $table): void {
			$table->boolean('grants_highlight')->nullable(false)->default(false)->after('grants_move');
			$table->boolean('grants_cull')->nullable(false)->default(false)->after('grants_highlight');
		});
	}

	public function down(): void
	{
		Schema::table('access_permissions', function (Blueprint $table): void {
			$table->dropColumn(['grants_highlight', 'grants_cull']);
		});
	}
};
