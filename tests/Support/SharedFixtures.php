<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Support;

use App\Constants\PhotoAlbum as PA;
use App\Enum\SmartAlbumType;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Process-wide holder of the shared Feature_v2 fixtures (Feature 120, ADR-120-02).
 *
 * The fixtures are built once per PHPUnit process and committed, before the first sharing test begins its
 * transaction. Every test still runs in its own rolled-back transaction and receives unserialised copies of
 * the fixture models. Before each sharing test, a signature of the guarded tables is compared with the one
 * taken after the build: a difference means a previous test's writes were committed, so the fixtures are
 * rebuilt and a notice names that test. Before every other test, the fixtures are released, so the
 * `RequiresEmpty*` checks hold as before.
 *
 * Every method must run outside a transaction.
 */
final class SharedFixtures
{
	/**
	 * The tables the fixture build writes to (spec Appendix D).
	 */
	public const GUARDED_TABLES = [
		'users',
		'user_groups',
		'users_user_groups',
		'tags',
		'base_albums',
		'albums',
		'tag_albums',
		'tag_albums_tags',
		'photos',
		PA::PHOTO_ALBUM,
		'photos_tags',
		'size_variants',
		'palettes',
		'statistics',
		'access_permissions',
	];

	private static ?string $snapshot = null;
	private static ?string $key = null;

	/** @var array<string,array{count:int,max_id:string|null,max_updated_at:string|null}> */
	private static array $signature = [];

	private static ?string $owner_id_before = null;
	private static ?string $last_test = null;
	private static string $last_notice = '';
	private static int $builds = 0;
	private static int $rebuilds_after_change = 0;

	/** @var array<string,bool> keyed by `table.column` */
	private static array $has_column = [];

	/**
	 * Builds the fixtures when they are absent or were built by another builder, or rebuilds them when a previous
	 * test changed the guarded tables.
	 *
	 * @param string                         $key       identifies the builder, for example the class declaring it
	 * @param callable():array<string,mixed> $builder   creates the fixture models and returns them by name
	 * @param string                         $test_name the test about to run, named in a later rebuild notice
	 *
	 * @return void
	 */
	public static function ensure(string $key, callable $builder, string $test_name): void
	{
		if (self::$snapshot !== null && self::$key === $key) {
			$changed = self::changedTables(self::$signature, self::signature());
			if ($changed === []) {
				self::$last_test = $test_name;

				return;
			}
			self::$rebuilds_after_change++;
			self::notify(sprintf('Shared fixtures rebuilt before %s: %s changed after %s.', $test_name, implode(', ', $changed), self::$last_test ?? 'an earlier test'));
		}
		self::build($key, $builder);
		self::$last_test = $test_name;
	}

	/**
	 * Fresh copies of the fixture models: no query, and no instance shared with another test.
	 *
	 * @return array<string,mixed>
	 */
	public static function restore(): array
	{
		if (self::$snapshot === null) {
			throw new \LogicException('The shared fixtures are not built: call ensure() first.');
		}

		/** @var array<string,mixed> */
		return unserialize(self::$snapshot);
	}

	/**
	 * Removes the shared fixtures when they are present.
	 *
	 * @return void
	 */
	public static function release(): void
	{
		if (self::$snapshot !== null) {
			self::wipe();
		}
	}

	/**
	 * Empties the guarded tables whatever the holder knows, for example after an interrupted run.
	 * Same filters and order as the `RequiresEmpty*` teardowns, which the foreign keys accept with the fixtures in place.
	 *
	 * @return void
	 */
	public static function wipe(): void
	{
		DB::table('tags')->delete();
		DB::table('photos_tags')->delete();
		DB::table('albums_tags')->delete();
		DB::table('colours')->delete();
		DB::table('palettes')->delete();
		DB::table(PA::PHOTO_ALBUM)->delete();
		DB::table('size_variants')->delete();
		DB::table('photos')->delete();
		DB::table('jobs_history')->delete();
		DB::table('statistics')->whereNotNull('photo_id')->delete();
		DB::table('person_albums')->delete();
		DB::table('tag_albums')->delete();
		DB::table('albums')->orderBy('_lft', 'desc')->delete();
		DB::table('base_albums')->delete();
		DB::table('access_permissions')->whereNotIn('base_album_id', SmartAlbumType::values())->delete();
		DB::table('statistics')->whereNotNull('album_id')->delete();
		DB::table('users')->where('id', '>', 0)->delete();
		DB::table('users_user_groups')->delete();
		DB::table('user_groups')->delete();
		self::restoreOwnerId();

		self::$snapshot = null;
		self::$key = null;
		self::$signature = [];
		self::$owner_id_before = null;
	}

	/**
	 * Row count per guarded table, plus the highest `id` and the highest `updated_at` where the table has them.
	 * The highest `id` catches a committed replacement that keeps the count in a table without `updated_at`:
	 * a deleted row and a new one (CI run 46302962071, `photos_tags`).
	 *
	 * @return array<string,array{count:int,max_id:string|null,max_updated_at:string|null}>
	 */
	public static function signature(): array
	{
		$signature = [];
		foreach (self::GUARDED_TABLES as $table) {
			$rows = self::guardedRows($table);
			$signature[$table] = [
				'count' => $rows->count(),
				'max_id' => self::maxOf($rows, $table, 'id'),
				'max_updated_at' => self::maxOf($rows, $table, 'updated_at'),
			];
		}

		return $signature;
	}

	/**
	 * The guarded tables whose entry differs between two signatures.
	 *
	 * @param array<string,array{count:int,max_id:string|null,max_updated_at:string|null}> $expected
	 * @param array<string,array{count:int,max_id:string|null,max_updated_at:string|null}> $actual
	 *
	 * @return list<string>
	 */
	public static function changedTables(array $expected, array $actual): array
	{
		return array_values(array_filter(
			array_keys($expected),
			fn (string $table): bool => ($actual[$table] ?? null) !== $expected[$table]
		));
	}

	/**
	 * Whether the shared fixtures are currently committed in the database.
	 */
	public static function isBuilt(): bool
	{
		return self::$snapshot !== null;
	}

	public static function builds(): int
	{
		return self::$builds;
	}

	public static function rebuildsAfterChange(): int
	{
		return self::$rebuilds_after_change;
	}

	public static function lastNotice(): string
	{
		return self::$last_notice;
	}

	/**
	 * The line printed when the PHPUnit run finishes (FR-120-13).
	 */
	public static function summary(): string
	{
		return sprintf('Shared fixtures: %d builds, %d after changes', self::$builds, self::$rebuilds_after_change);
	}

	/**
	 * @param string                         $key
	 * @param callable():array<string,mixed> $builder
	 *
	 * @return void
	 */
	private static function build(string $key, callable $builder): void
	{
		self::wipe();
		self::$owner_id_before = self::ownerId();
		$test_now = Carbon::getTestNow();
		$test_now_immutable = CarbonImmutable::getTestNow();
		Carbon::setTestNow();
		CarbonImmutable::setTestNow();
		try {
			$models = DB::transaction(fn (): array => $builder());
			self::$snapshot = serialize($models);
			self::$key = $key;
			self::$signature = self::signature();
			self::$builds++;
		} catch (\Throwable $e) {
			self::wipe();
			throw $e;
		} finally {
			Carbon::setTestNow($test_now);
			CarbonImmutable::setTestNow($test_now_immutable);
		}
	}

	/**
	 * Puts back the `owner_id` from before the build. When it is unknown (the run that built the fixtures was
	 * interrupted) and points to a user that no longer exists, it goes back to the migration default `0`.
	 *
	 * @return void
	 */
	private static function restoreOwnerId(): void
	{
		$owner_id = self::$owner_id_before;
		if ($owner_id === null && !DB::table('users')->where('id', '=', self::ownerId())->exists()) {
			$owner_id = '0';
		}
		if ($owner_id !== null) {
			DB::table('configs')->where('key', '=', 'owner_id')->update(['value' => $owner_id]);
		}
	}

	private static function ownerId(): string
	{
		return (string) DB::table('configs')->where('key', '=', 'owner_id')->value('value');
	}

	private static function guardedRows(string $table): Builder
	{
		$rows = DB::table($table);

		return $table === 'access_permissions' ? $rows->whereNotIn('base_album_id', SmartAlbumType::values()) : $rows;
	}

	/**
	 * The highest value of a column, as a string, or null when the table has no such column or no rows.
	 */
	private static function maxOf(Builder $rows, string $table, string $column): ?string
	{
		if (!(self::$has_column[$table . '.' . $column] ??= Schema::hasColumn($table, $column))) {
			return null;
		}
		$max = $rows->max($column);

		return $max === null ? null : (string) $max;
	}

	private static function notify(string $message): void
	{
		self::$last_notice = $message;
		fwrite(STDERR, PHP_EOL . $message . PHP_EOL);
	}
}
