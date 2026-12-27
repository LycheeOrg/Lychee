<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 129 (FR-129-07, FR-129-20, ADR-129-02): highlight and cull become
 * album permissions, and `photos_star_visibility` splits into them.
 *
 * The grant columns default to false; edit implies them in the policy, so
 * existing editors need no backfill. Who could highlight converts once:
 * - `anonymous`     → `grants_highlight` on every permission, public included;
 * - `authenticated` → on every user and group permission, not on public ones;
 * - `editor`        → nothing (editors highlight through edit).
 * Who sees highlights stays: the row becomes `highlight_visibility`, same
 * values and level, its value kept (Q-129-36, Q-129-38).
 */
return new class() extends Migration {
	private const string OLD_KEY = 'photos_star_visibility';
	private const string NEW_KEY = 'highlight_visibility';

	public function up(): void
	{
		if (!Schema::hasColumn('access_permissions', 'grants_highlight')) {
			Schema::table('access_permissions', function (Blueprint $table): void {
				$table->boolean('grants_highlight')->nullable(false)->default(false)->after('grants_move');
				$table->boolean('grants_cull')->nullable(false)->default(false)->after('grants_highlight');
			});
		}
		if (DB::table('configs')->where('key', '=', self::NEW_KEY)->exists()) {
			return;
		}

		$value = DB::table('configs')->where('key', '=', self::OLD_KEY)->value('value') ?? 'editor';
		match ($value) {
			'anonymous' => DB::table('access_permissions')->update(['grants_highlight' => true]),
			'authenticated' => DB::table('access_permissions')
				->where(fn (Builder $q) => $q->whereNotNull('user_id')->orWhereNotNull('user_group_id'))
				->update(['grants_highlight' => true]),
			default => 0,
		};

		DB::table('configs')->where('key', '=', self::OLD_KEY)->delete();
		DB::table('configs')->insert($this->row(self::NEW_KEY, $value, 'Who sees highlighted photos', 'Applies to every album: anonymous, everyone who can open the album; authenticated, logged-in users who can open it; editor, users who may edit it. Administrators always see them. Users with the highlight right still see the state of the photo they toggle.'));
	}

	public function down(): void
	{
		$value = DB::table('configs')->where('key', '=', self::NEW_KEY)->value('value') ?? 'editor';
		DB::table('configs')->where('key', '=', self::NEW_KEY)->delete();
		DB::table('configs')->insert($this->row(self::OLD_KEY, $value, 'Who can see and star photos.', 'Option to configure who can see star flag on a photo and star/unstar.'));

		Schema::table('access_permissions', function (Blueprint $table): void {
			$table->dropColumn(['grants_highlight', 'grants_cull']);
		});
	}

	/**
	 * @return array<string,string|int|bool>
	 */
	private function row(string $key, string $value, string $description, string $details): array
	{
		return [
			'key' => $key,
			'value' => $value,
			'cat' => 'Gallery',
			'type_range' => 'anonymous|authenticated|editor',
			'description' => $description,
			'details' => $details,
			'is_secret' => false,
			'is_expert' => false,
			'order' => 10,
			'not_on_docker' => false,
			'level' => 2,
		];
	}
};
