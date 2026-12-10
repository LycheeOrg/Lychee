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

namespace Tests\Feature_v2\Album;

use App\Actions\Album\Merge;
use App\Actions\Album\Move;
use App\Actions\Album\Transfer;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Merging, moving and transferring albums either completes or leaves the albums as they were.
 */
class AlbumRestructureAtomicityTest extends BaseApiWithDataTest
{
	public function testMergeRollsBackWhenAStepFails(): void
	{
		$target = $this->rootAlbum();
		$source = $this->rootAlbum();
		$this->linkPhotos($source, 2);

		// Fail on the last pivot write: removing the links from the source albums.
		$this->failOnFirstQuery(fn (string $sql): bool => str_starts_with($sql, 'delete from photo_album') && str_contains($sql, 'album_id in'));

		$this->actingAs($this->userMayUpload1);
		$this->assertFails(fn () => resolve(Merge::class)->do($this->fresh($target), collect([$this->fresh($source)])));

		static::assertSame(0, $this->linkCount($target), 'The target must not keep half-merged photo links.');
		static::assertSame(2, $this->linkCount($source));
	}

	public function testMergeLinksAPhotoOfSeveralSourceAlbumsOnce(): void
	{
		$target = $this->rootAlbum();
		$source_a = $this->rootAlbum();
		$source_b = $this->rootAlbum();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->without_size_variants()->create();
		DB::table(PA::PHOTO_ALBUM)->insert([
			['photo_id' => $photo->id, 'album_id' => $source_a->id],
			['photo_id' => $photo->id, 'album_id' => $source_b->id],
		]);

		$this->actingAs($this->userMayUpload1);
		resolve(Merge::class)->do($this->fresh($target), collect([$this->fresh($source_a), $this->fresh($source_b)]));

		static::assertSame(1, $this->linkCount($target));
		static::assertNull(Album::query()->find($source_a->id));
		static::assertNull(Album::query()->find($source_b->id));
	}

	public function testMergeMovesMoreThanOneChunkOfPhotos(): void
	{
		$target = $this->rootAlbum();
		$source = $this->rootAlbum();
		$this->linkPhotos($source, QueryLimits::ID_CHUNK_SIZE + 1);

		$this->actingAs($this->userMayUpload1);
		resolve(Merge::class)->do($this->fresh($target), collect([$this->fresh($source)]));

		static::assertSame(QueryLimits::ID_CHUNK_SIZE + 1, $this->linkCount($target));
		static::assertSame(0, $this->linkCount($source));
	}

	public function testMoveRollsBackWhenAStepFails(): void
	{
		$target = $this->rootAlbum();
		$first = $this->rootAlbum();
		$second = $this->rootAlbum();

		// Fail while saving the second album, after the first one moved.
		$this->failOnFirstQuery(fn (string $sql, array $bindings): bool => str_starts_with($sql, 'update') && in_array($second->id, $bindings, true));

		$this->actingAs($this->userMayUpload1);
		$this->assertFails(fn () => new Move()->do($this->fresh($target), collect([$this->fresh($first), $this->fresh($second)])));

		static::assertNull($this->fresh($first)->parent_id, 'The first album must not stay moved when the move fails.');
		static::assertNull($this->fresh($second)->parent_id);
	}

	public function testTransferRollsBackWhenAStepFails(): void
	{
		// A nested album shared with the recipient: the transfer makes it a root and drops that permission.
		$parent = $this->rootAlbum();
		$album = Album::factory()->children_of($parent)->owned_by($this->userMayUpload1)->create();
		$sub_album = Album::factory()->children_of($album)->owned_by($this->userMayUpload1)->create();
		AccessPermission::factory()->for_user($this->userMayUpload2)->for_album($album)->visible()->create();

		// Fail on the last step: handing the sub-albums to the new owner.
		$this->failOnFirstQuery(fn (string $sql): bool => str_starts_with($sql, 'update base_albums') && str_contains($sql, 'exists'));

		$this->actingAs($this->admin);
		$this->assertFails(fn () => new Transfer()->do($this->fresh($album), $this->userMayUpload2->id));

		$this->assertTransferRolledBack($album, $parent);
		static::assertSame($this->userMayUpload1->id, $this->fresh($sub_album)->owner_id);
		static::assertTrue(
			AccessPermission::query()->where('base_album_id', '=', $album->id)->where('user_id', '=', $this->userMayUpload2->id)->exists(),
			'The recipient must keep their permission when the transfer fails.'
		);
	}

	public function testMergeRollsBackWhenTheNsfwSyncFails(): void
	{
		$target = $this->rootAlbum();
		$source = $this->rootAlbum();
		$this->linkPhotos($source, 2);

		$this->failOnNsfwSync();

		$this->actingAs($this->userMayUpload1);
		$this->assertFails(fn () => resolve(Merge::class)->do($this->fresh($target), collect([$this->fresh($source)])));

		static::assertSame(0, $this->linkCount($target), 'The merge must not be kept when the NSFW flags cannot follow it.');
		static::assertSame(2, $this->linkCount($source));
	}

	public function testMoveRollsBackWhenTheNsfwSyncFails(): void
	{
		$target = $this->rootAlbum();
		$album = $this->rootAlbum();

		$this->failOnNsfwSync();

		$this->actingAs($this->userMayUpload1);
		$this->assertFails(fn () => new Move()->do($this->fresh($target), collect([$this->fresh($album)])));

		static::assertNull($this->fresh($album)->parent_id, 'The move must not be kept when the NSFW flags cannot follow it.');
	}

	public function testTransferRollsBackWhenTheNsfwSyncFails(): void
	{
		$parent = $this->rootAlbum();
		$album = Album::factory()->children_of($parent)->owned_by($this->userMayUpload1)->create();

		$this->failOnNsfwSync();

		$this->actingAs($this->admin);
		$this->assertFails(fn () => new Transfer()->do($this->fresh($album), $this->userMayUpload2->id));

		$this->assertTransferRolledBack($album, $parent);
	}

	private function assertTransferRolledBack(Album $album, Album $parent): void
	{
		$album = $this->fresh($album);
		static::assertSame($this->userMayUpload1->id, $album->owner_id, 'The album must keep its owner when the transfer fails.');
		static::assertSame($parent->id, $album->parent_id, 'The album must stay where it was when the transfer fails.');
	}

	private function rootAlbum(): Album
	{
		return Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
	}

	/**
	 * Albums are re-read so their nested-set bounds reflect every album created since.
	 */
	private function fresh(Album $album): Album
	{
		return Album::query()->findOrFail($album->id);
	}

	private function linkPhotos(Album $album, int $count): void
	{
		$photos = Photo::factory()->count($count)->owned_by($this->userMayUpload1)->without_size_variants()->create();
		foreach ($photos->chunk(QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			DB::table(PA::PHOTO_ALBUM)->insert($chunk->map(fn (Photo $photo): array => ['photo_id' => $photo->id, 'album_id' => $album->id])->values()->all());
		}
	}

	private function linkCount(Album $album): int
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album->id)->count();
	}

	/**
	 * Throws from inside the first query that matches, as a failing database would.
	 *
	 * The matcher gets the SQL without identifier quotes (`"` on SQLite and PostgreSQL,
	 * backticks on MySQL/MariaDB), so one pattern fits every database the suite runs on.
	 *
	 * @param callable(string,array<int,mixed>):bool $matches
	 */
	private function failOnFirstQuery(callable $matches): void
	{
		$failed = false;
		DB::listen(function (QueryExecuted $query) use ($matches, &$failed): void {
			$sql = str_replace(['"', '`'], '', $query->sql);
			if (!$failed && $matches($sql, $query->bindings)) {
				$failed = true;
				throw new \RuntimeException('Injected failure');
			}
		});
	}

	/**
	 * Fails the update of `albums.is_recursive_nsfw` that follows every change to the album tree.
	 */
	private function failOnNsfwSync(): void
	{
		$this->failOnFirstQuery(fn (string $sql): bool => str_starts_with($sql, 'update albums set is_recursive_nsfw'));
	}

	/**
	 * The action must fail because of the injected failure, which models may wrap in their own exception.
	 */
	private function assertFails(callable $action): void
	{
		try {
			$action();
		} catch (\Throwable $e) {
			for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
				if ($cause->getMessage() === 'Injected failure') {
					return;
				}
			}
			throw $e;
		}
		static::fail('The injected failure did not happen.');
	}
}
