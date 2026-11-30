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
 * Feature 125 (FR-125-04, ADR-125-02): right to use the MCP server.
 * Nobody gets it on upgrade; admins may always use MCP regardless.
 */
return new class() extends Migration {
	public function up(): void
	{
		Schema::table('users', function (Blueprint $table): void {
			$table->boolean('may_use_mcp')->nullable(false)->default(false)->after('may_edit');
		});
	}

	public function down(): void
	{
		Schema::table('users', function (Blueprint $table): void {
			$table->dropColumn('may_use_mcp');
		});
	}
};
