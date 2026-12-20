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

namespace Tests\Feature_v2\Comments;

use App\Constants\PhotoAlbum as PA;
use App\Events\PhotoSaved;
use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 133, FR-133-06, D9, D19, NFR-133-07, T-133-15: what happens to
 * comments when photos leave an album, albums are merged or deleted, and
 * users are deleted. These rules hold whatever the edition and switches:
 * they keep stored data consistent.
 */
class CommentReferenceLifecycleTest extends BaseApiWithDataTest
{
	/**
	 * Photo deleted from one album, still in another: the reference goes in
	 * that album only.
	 */
	public function testPhotoDeletedFromOneAlbum(): void
	{
		$this->link($this->photo1, $this->subAlbum1);
		$in_album1 = $this->commentAbout($this->album1, $this->photo1);
		$in_sub = $this->commentAbout($this->subAlbum1, $this->photo1);
		$other = $this->commentAbout($this->album1, $this->photo1b);

		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Photo', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id]);
		$this->assertNoContent($response);

		$this->assertCleared($in_album1);
		$this->assertReferences($in_sub, $this->photo1);
		$this->assertReferences($other, $this->photo1b);
	}

	/**
	 * Photo deleted from its only album: trashed, the reference goes; the
	 * comment stays (Q-133-08 A).
	 */
	public function testPhotoDeletedFromItsOnlyAlbum(): void
	{
		$comment = $this->commentAbout($this->album1, $this->photo1);

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id]));

		$this->assertCleared($comment);
	}

	/**
	 * Photo deleted everywhere (Moderation): every reference goes.
	 */
	public function testPhotoDeletedEverywhere(): void
	{
		$this->link($this->photo1, $this->subAlbum1);
		$in_album1 = $this->commentAbout($this->album1, $this->photo1);
		$in_sub = $this->commentAbout($this->subAlbum1, $this->photo1);

		$this->assertNoContent($this->actingAs($this->admin)->deleteJson('Moderation', ['photo_ids' => [$this->photo1->id]]));

		$this->assertCleared($in_album1);
		$this->assertCleared($in_sub);
	}

	/**
	 * A photo deleted as a model (Ghostbuster, a live photo's video
	 * partner) leaves every album: every reference goes.
	 */
	public function testPhotoModelDeleted(): void
	{
		$this->link($this->photo1, $this->subAlbum1);
		$in_album1 = $this->commentAbout($this->album1, $this->photo1);
		$in_sub = $this->commentAbout($this->subAlbum1, $this->photo1);

		$this->photo1->delete();

		$this->assertCleared($in_album1);
		$this->assertCleared($in_sub);
	}

	public function testPhotoMovedOut(): void
	{
		$in_origin = $this->commentAbout($this->album1, $this->photo1);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::move', ['photo_ids' => [$this->photo1->id], 'album_id' => $this->subAlbum1->id, 'from_id' => $this->album1->id]);
		$this->assertNoContent($response);

		$this->assertCleared($in_origin);
	}

	public function testPhotoCopiedKeepsTheReference(): void
	{
		$comment = $this->commentAbout($this->album1, $this->photo1);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::copy', ['photo_ids' => [$this->photo1->id], 'album_id' => $this->subAlbum1->id, 'from_id' => $this->album1->id]);
		self::assertLessThan(300, $response->getStatusCode(), $response->getContent());

		$this->assertReferences($comment, $this->photo1);
	}

	/**
	 * D19: merged albums' comments move to the target, references kept.
	 */
	public function testMergeMovesTheComments(): void
	{
		$target = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$about_photo = $this->commentAbout($this->album1, $this->photo1);
		$plain = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::merge', ['album_id' => $target->id, 'album_ids' => [$this->album1->id]]);
		self::assertLessThan(300, $response->getStatusCode(), $response->getContent());

		self::assertSame($target->id, $about_photo->fresh()->album_id);
		self::assertSame($target->id, $plain->fresh()->album_id);
		$this->assertReferences($about_photo, $this->photo1);
	}

	/**
	 * D19: a comment written to a merged album while the merge finishes (its
	 * listeners run before the albums are deleted) still reaches the target.
	 */
	public function testCommentWrittenDuringTheMergeFollows(): void
	{
		$target = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$late = null;
		Event::listen(PhotoSaved::class, function () use (&$late): void {
			$late ??= AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		});

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::merge', ['album_id' => $target->id, 'album_ids' => [$this->album1->id]]);
		self::assertLessThan(300, $response->getStatusCode(), $response->getContent());

		self::assertNotNull($late, 'the comment was written during the merge');
		self::assertSame($target->id, $late->fresh()?->album_id);
	}

	/**
	 * D9: an album's comments go with it.
	 */
	public function testAlbumDeletedDeletesItsComments(): void
	{
		$in_sub = AlbumComment::factory()->in($this->subAlbum1)->by($this->userMayUpload2)->create();
		$in_album1 = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Album', ['album_ids' => [$this->subAlbum1->id]]));

		self::assertNull($in_sub->fresh());
		self::assertNotNull($in_album1->fresh());
	}

	/**
	 * D9: a user's comments go with the user.
	 */
	public function testUserDeletedDeletesTheirComments(): void
	{
		$user = User::factory()->create();
		$theirs = AlbumComment::factory()->in($this->album1)->by($user)->create();
		$other = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();

		$response = $this->actingAs($this->admin)->deleteJson('UserManagement', ['id' => $user->id]);
		self::assertLessThan(300, $response->getStatusCode(), $response->getContent());

		self::assertNull($theirs->fresh());
		self::assertNotNull($other->fresh());
	}

	/**
	 * NFR-133-07: clearing costs one query per album touched, not per comment.
	 */
	public function testClearingDoesNotGrowWithComments(): void
	{
		$few = $this->countDeleteQueries($this->photo1, 2);
		$many = $this->countDeleteQueries($this->photo1b, 40);
		self::assertSame($few, $many);
	}

	private function countDeleteQueries(Photo $photo, int $comments): int
	{
		for ($i = 0; $i < $comments; $i++) {
			$this->commentAbout($this->album1, $photo);
		}
		$this->actingAs($this->userMayUpload1);
		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->assertNoContent($this->deleteJson('Photo', ['photo_ids' => [$photo->id], 'from_id' => $this->album1->id]));
		$count = count(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'album_comments')));
		DB::disableQueryLog();

		return $count;
	}

	private function link(Photo $photo, Album $album): void
	{
		DB::table(PA::PHOTO_ALBUM)->insert(['photo_id' => $photo->id, 'album_id' => $album->id]);
	}

	private function commentAbout(Album $album, Photo $photo): AlbumComment
	{
		return AlbumComment::factory()->in($album)->about($photo)->by($this->userMayUpload2)->create();
	}

	private function assertCleared(AlbumComment $comment): void
	{
		$fresh = $comment->fresh();
		self::assertNotNull($fresh, 'the comment is kept');
		self::assertNull($fresh->photo_id, 'the reference is cleared');
	}

	private function assertReferences(AlbumComment $comment, Photo $photo): void
	{
		self::assertSame($photo->id, $comment->fresh()?->photo_id);
	}
}
