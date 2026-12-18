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

namespace Tests\Unit\Services;

use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Events\PhotoHighlightToggled;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoHighlightSync;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\AbstractTestCase;

/**
 * Feature 129, FR-129-09, NFR-129-02, T-129-03: `photos.is_highlighted` is
 * derived from the `photo_album` rows of the photo.
 */
class PhotoHighlightSyncTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private User $owner;
	private PhotoHighlightSync $sync;

	protected function setUp(): void
	{
		parent::setUp();
		$this->owner = User::factory()->create();
		$this->sync = resolve(PhotoHighlightSync::class);
	}

	public function testPhotoWithoutRowsIsNotHighlighted(): void
	{
		$photo = Photo::factory()->owned_by($this->owner)->create(['is_highlighted' => true]);

		$changed = $this->sync->recompute([$photo->id]);

		self::assertSame([$photo->id], $changed);
		self::assertFalse($this->derived($photo));
	}

	public function testOneHighlightedRowHighlightsThePhoto(): void
	{
		$x = $this->album();
		$photo = $this->photoIn($x);
		$this->setRow($photo, $x, true);

		$changed = $this->sync->recompute([$photo->id]);

		self::assertSame([$photo->id], $changed);
		self::assertTrue($this->derived($photo));
	}

	public function testOneOfTwoRowsHighlightedKeepsThePhotoHighlighted(): void
	{
		$x = $this->album();
		$y = $this->album();
		$photo = $this->photoIn($x, $y);
		$this->setRow($photo, $x, true);
		$this->sync->recompute([$photo->id]);

		$changed = $this->sync->recompute([$photo->id]);

		self::assertSame([], $changed);
		self::assertTrue($this->derived($photo));
	}

	public function testUnhighlightingTheLastRowClearsThePhoto(): void
	{
		$x = $this->album();
		$photo = $this->photoIn($x);
		$this->setRow($photo, $x, true);
		$this->sync->recompute([$photo->id]);

		$this->setRow($photo, $x, false);
		$changed = $this->sync->recompute([$photo->id]);

		self::assertSame([$photo->id], $changed);
		self::assertFalse($this->derived($photo));
	}

	public function testOnlyChangedPhotosAreReported(): void
	{
		$x = $this->album();
		$unchanged = $this->photoIn($x);
		$changed_photo = $this->photoIn($x);
		$this->setRow($changed_photo, $x, true);

		$changed = $this->sync->recompute([$unchanged->id, $changed_photo->id]);

		self::assertSame([$changed_photo->id], $changed);
		self::assertFalse($this->derived($unchanged));
	}

	public function testMoreIdsThanOneChunk(): void
	{
		$x = $this->album();
		$photo = $this->photoIn($x);
		$this->setRow($photo, $x, true);
		$ids = array_map(fn (int $i): string => 'missing' . str_pad((string) $i, 17, '0', STR_PAD_LEFT), range(1, QueryLimits::ID_CHUNK_SIZE));
		$ids[] = $photo->id;

		$changed = $this->sync->recompute($ids);

		self::assertSame([$photo->id], $changed);
		self::assertTrue($this->derived($photo));
	}

	public function testRecomputeAndNotifyDispatchesForChangedPhotosOnly(): void
	{
		Event::fake([PhotoHighlightToggled::class]);
		$x = $this->album();
		$unchanged = $this->photoIn($x);
		$changed_photo = $this->photoIn($x);
		$this->setRow($changed_photo, $x, true);

		$this->sync->recomputeAndNotify([$unchanged->id, $changed_photo->id]);

		Event::assertDispatched(PhotoHighlightToggled::class, fn (PhotoHighlightToggled $e): bool => $e->photo_ids === [$changed_photo->id]);
	}

	public function testRecomputeAndNotifyStaysSilentWithoutChange(): void
	{
		Event::fake([PhotoHighlightToggled::class]);
		$photo = $this->photoIn($this->album());

		$this->sync->recomputeAndNotify([$photo->id]);

		Event::assertNotDispatched(PhotoHighlightToggled::class);
	}

	private function album(): Album
	{
		return Album::factory()->as_root()->owned_by($this->owner)->create();
	}

	private function photoIn(Album ...$albums): Photo
	{
		$photo = Photo::factory()->owned_by($this->owner)->create();
		$photo->albums()->attach(array_map(fn (Album $album) => $album->id, $albums));

		return $photo;
	}

	private function setRow(Photo $photo, Album $album, bool $is_highlighted): void
	{
		DB::table(PA::PHOTO_ALBUM)
			->where(PA::PHOTO_ID, '=', $photo->id)
			->where(PA::ALBUM_ID, '=', $album->id)
			->update(['is_highlighted' => $is_highlighted]);
	}

	private function derived(Photo $photo): bool
	{
		return (bool) DB::table('photos')->where('id', '=', $photo->id)->value('is_highlighted');
	}
}
