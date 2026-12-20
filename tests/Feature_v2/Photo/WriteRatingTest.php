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

namespace Tests\Feature_v2\Photo;

use App\Actions\Photo\WriteRating;
use App\Events\PhotoRatingChanged;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Photo;
use App\Models\PhotoRating;
use App\Models\Statistics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The shared rating write (Feature 009, Feature 132 FR-132-03, D6).
 */
class WriteRatingTest extends BaseApiWithDataTest
{
	/**
	 * The average is written against the database, not against the model the
	 * caller holds: a model loaded before another user's change must not hide
	 * the new average (the backfill holds its photo while reading the file).
	 */
	public function testTheAverageFollowsTheDatabaseNotAStaleModel(): void
	{
		$write = resolve(WriteRating::class);
		$write->do(Photo::query()->findOrFail($this->photo1->id), $this->userMayUpload2->id, 3);

		$stale = Photo::query()->findOrFail($this->photo1->id);
		self::assertSame('3.0000', $stale->rating_avg);
		$write->do(Photo::query()->findOrFail($this->photo1->id), $this->userMayUpload2->id, 1);

		Queue::fake([RecomputePhotoBucketsJob::class]);
		$changed = $write->fill($stale, $this->userMayUpload1->id, 5);

		self::assertTrue($changed, 'the stored average went from 1 to 3');
		self::assertEquals(3, DB::table('photos')->where('id', '=', $this->photo1->id)->value('rating_avg'));
		self::assertSame('3.0000', $stale->rating_avg);
		Queue::assertPushed(RecomputePhotoBucketsJob::class);
	}

	/**
	 * D6: the fill-only write keeps a rating the user already gave, decided
	 * under the statistics lock, and changes nothing else.
	 */
	public function testFillKeepsAnExistingRating(): void
	{
		$write = resolve(WriteRating::class);
		$write->do($this->photo1, $this->userMayUpload1->id, 2);
		Event::fake([PhotoRatingChanged::class]);
		Queue::fake([RecomputePhotoBucketsJob::class]);

		self::assertFalse($write->fill($this->photo1, $this->userMayUpload1->id, 5));

		self::assertSame(2, PhotoRating::query()->where('photo_id', '=', $this->photo1->id)->where('user_id', '=', $this->userMayUpload1->id)->value('rating'));
		$statistics = Statistics::query()->where('photo_id', '=', $this->photo1->id)->sole();
		self::assertSame(2, $statistics->rating_sum);
		self::assertSame(1, $statistics->rating_count);
		Event::assertNotDispatched(PhotoRatingChanged::class);
		Queue::assertNotPushed(RecomputePhotoBucketsJob::class);
	}

	public function testFillGivesTheFirstRating(): void
	{
		self::assertTrue(resolve(WriteRating::class)->fill($this->photo1, $this->userMayUpload1->id, 4));

		self::assertSame(4, PhotoRating::query()->where('photo_id', '=', $this->photo1->id)->where('user_id', '=', $this->userMayUpload1->id)->value('rating'));
		self::assertEquals(4, DB::table('photos')->where('id', '=', $this->photo1->id)->value('rating_avg'));
	}

	/**
	 * Interactive ratings still replace (`do`).
	 */
	public function testDoReplacesAnExistingRating(): void
	{
		$write = resolve(WriteRating::class);
		$write->do($this->photo1, $this->userMayUpload1->id, 2);

		self::assertTrue($write->do($this->photo1, $this->userMayUpload1->id, 5));
		self::assertSame(5, PhotoRating::query()->where('photo_id', '=', $this->photo1->id)->where('user_id', '=', $this->userMayUpload1->id)->value('rating'));
		self::assertFalse($write->do($this->photo1, $this->userMayUpload1->id, 5), 'same rating, same average');
	}
}
