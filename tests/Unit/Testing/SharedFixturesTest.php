<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Testing;

use App\Models\Album;
use App\Models\Configs;
use App\Models\Tag;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;
use Tests\Support\SharedFixtures;

/**
 * The process-wide holder of the shared Feature_v2 fixtures (Feature 120, FR-120-07, FR-120-09..11, FR-120-13).
 *
 * No DatabaseTransactions: the holder works on committed rows. Every test starts and ends with the fixtures released.
 */
class SharedFixturesTest extends AbstractTestCase
{
	private string $owner_id_before;

	protected function setUp(): void
	{
		parent::setUp();
		SharedFixtures::release();
		$this->owner_id_before = (string) DB::table('configs')->where('key', '=', 'owner_id')->value('value');
	}

	protected function tearDown(): void
	{
		SharedFixtures::release();
		parent::tearDown();
	}

	/**
	 * S-120-11: the first ensure() builds, the next one reuses.
	 */
	public function testEnsureBuildsOnce(): void
	{
		$builds_before = SharedFixtures::builds();

		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		SharedFixtures::ensure(self::class, self::builder(...), 'second');

		self::assertSame(1, SharedFixtures::builds() - $builds_before);
		self::assertSame(2, DB::table('users')->count());
		self::assertSame(1, DB::table('albums')->count());
	}

	/**
	 * S-120-13: each restore() gives new instances, without a query.
	 */
	public function testRestoreGivesIndependentCopies(): void
	{
		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		$queries = 0;
		DB::listen(function () use (&$queries): void {
			$queries++;
		});

		$first = SharedFixtures::restore();
		$second = SharedFixtures::restore();
		$first['album']->title = 'mutated';

		self::assertSame(0, $queries);
		self::assertNotSame($first['album'], $second['album']);
		self::assertNotSame('mutated', $second['album']->title);
		self::assertTrue($second['album']->exists);
		self::assertFalse($second['album']->isDirty());
	}

	/**
	 * S-120-14: a committed change to a guarded table triggers a rebuild and a notice naming the previous test.
	 */
	public function testCommittedChangeTriggersRebuild(): void
	{
		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		$rebuilds_before = SharedFixtures::rebuildsAfterChange();
		User::factory()->create();

		SharedFixtures::ensure(self::class, self::builder(...), 'second');

		self::assertSame(1, SharedFixtures::rebuildsAfterChange() - $rebuilds_before);
		self::assertSame(2, DB::table('users')->count());
		self::assertStringContainsString('second', SharedFixtures::lastNotice());
		self::assertStringContainsString('first', SharedFixtures::lastNotice());
		self::assertStringContainsString('users', SharedFixtures::lastNotice());
	}

	/**
	 * S-120-14: a committed replacement keeps the row count of a table without `updated_at` (here `tags`),
	 * so only the highest id tells it apart. Found on CI (run 46302962071): `photos_tags` lost one link and
	 * gained another.
	 */
	public function testReplacedRowWithSameCountTriggersRebuild(): void
	{
		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		$rebuilds_before = SharedFixtures::rebuildsAfterChange();
		DB::table('tags')->delete();
		Tag::factory()->with_name('replacement')->create();

		SharedFixtures::ensure(self::class, self::builder(...), 'second');

		self::assertSame(1, SharedFixtures::rebuildsAfterChange() - $rebuilds_before);
		self::assertStringContainsString('tags', SharedFixtures::lastNotice());
		self::assertSame(['shared'], DB::table('tags')->pluck('name')->all());
	}

	/**
	 * S-120-15: release() empties the guarded tables and restores owner_id.
	 */
	public function testReleaseEmptiesTablesAndRestoresOwnerId(): void
	{
		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		self::assertNotSame($this->owner_id_before, (string) DB::table('configs')->where('key', '=', 'owner_id')->value('value'));

		SharedFixtures::release();

		foreach (SharedFixtures::signature() as $table => $entry) {
			self::assertSame(0, $entry['count'], $table);
		}
		self::assertSame($this->owner_id_before, (string) DB::table('configs')->where('key', '=', 'owner_id')->value('value'));
	}

	/**
	 * S-120-19: the build runs on the real clock, and the fake clock comes back afterwards.
	 */
	public function testBuildsOnTheRealClock(): void
	{
		Carbon::setTestNow('2000-01-01 00:00:00');

		SharedFixtures::ensure(self::class, self::builder(...), 'first');

		self::assertGreaterThan(2000, SharedFixtures::restore()['user1']->created_at->year);
		self::assertSame(2000, Carbon::now()->year);
	}

	/**
	 * FR-120-07 failure path: a failed build leaves nothing behind, and the next ensure() tries again.
	 */
	public function testFailedBuildLeavesNothing(): void
	{
		$failing = function (): array {
			User::factory()->create();
			throw new \RuntimeException('build failed');
		};

		try {
			SharedFixtures::ensure(self::class, $failing, 'first');
			self::fail('The build exception must reach the test.');
		} catch (\RuntimeException $e) {
			self::assertSame('build failed', $e->getMessage());
		}

		self::assertSame(0, DB::table('users')->count());
		SharedFixtures::ensure(self::class, self::builder(...), 'second');
		self::assertSame(2, DB::table('users')->count());
	}

	/**
	 * Fixtures from another builder are never reused: a different key rebuilds.
	 */
	public function testDifferentBuilderRebuilds(): void
	{
		SharedFixtures::ensure(self::class, self::builder(...), 'first');
		$builds_before = SharedFixtures::builds();

		SharedFixtures::ensure('another builder', fn (): array => ['user' => User::factory()->create()], 'second');

		self::assertSame(1, SharedFixtures::builds() - $builds_before);
		self::assertSame(1, DB::table('users')->count());
		self::assertSame(0, DB::table('albums')->count());
	}

	/**
	 * S-120-17: wipe(), run on suite load, removes fixtures an interrupted run left committed, and puts a dangling
	 * owner_id back to the migration default.
	 */
	public function testWipeRemovesLeftoversOfAnInterruptedRun(): void
	{
		DB::transaction(fn (): array => self::builder());

		SharedFixtures::wipe();

		foreach (SharedFixtures::signature() as $table => $entry) {
			self::assertSame(0, $entry['count'], $table);
		}
		self::assertSame('0', (string) DB::table('configs')->where('key', '=', 'owner_id')->value('value'));
	}

	/**
	 * S-120-18: the summary line printed at the end of the run.
	 */
	public function testSummary(): void
	{
		self::assertSame(
			sprintf('Shared fixtures: %d builds, %d after changes', SharedFixtures::builds(), SharedFixtures::rebuildsAfterChange()),
			SharedFixtures::summary()
		);
	}

	/**
	 * A small fixture set touching users, albums and the owner_id config.
	 *
	 * @return array<string,User|Album|Tag>
	 */
	private static function builder(): array
	{
		$user1 = User::factory()->may_administrate()->create();
		$user2 = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user1)->create();
		$tag = Tag::factory()->with_name('shared')->create();
		Configs::set('owner_id', $user1->id);

		return ['user1' => $user1, 'user2' => $user2, 'album' => $album, 'tag' => $tag];
	}
}
