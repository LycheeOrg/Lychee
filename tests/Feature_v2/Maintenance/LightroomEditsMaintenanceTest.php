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

namespace Tests\Feature_v2\Maintenance;

use App\Enum\XmpReadFailure;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 132, FR-132-12 (S-132-19): `Maintenance::lightroomEdits` counts
 * the photos never checked for XMP data and checks a batch of them, on
 * every edition.
 */
class LightroomEditsMaintenanceTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('maintenance_processing_limit', 1000);
		parent::tearDown();
	}

	public function testGuest(): void
	{
		$this->assertUnauthorized($this->getJsonWithData('Maintenance::lightroomEdits'));
		$this->assertUnauthorized($this->postJson('Maintenance::lightroomEdits'));
		$this->assertUnauthorized($this->postJson('Maintenance::lightroomEditsRetry'));
	}

	public function testUser(): void
	{
		$this->assertForbidden($this->actingAs($this->userLocked)->getJsonWithData('Maintenance::lightroomEdits'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::lightroomEdits'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::lightroomEditsRetry'));
	}

	public function testCountsThePhotosNotCheckedYetOnEveryEdition(): void
	{
		$total = Photo::query()->count();

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::lightroomEdits');
		$this->assertOk($response);
		self::assertSame(['unchecked' => $total, 'failed' => 0], $response->json());

		// Checked without an edit: no longer counted. Could not be read: counted apart (Q-132-11 A).
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1->id, 'settings' => null]);
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1b->id, 'settings' => null, 'failure' => XmpReadFailure::MISSING_FILE]);
		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::lightroomEdits');
		self::assertSame(['unchecked' => $total - 2, 'failed' => 1], $response->json());
	}

	public function testChecksABatchOfPhotos(): void
	{
		Queue::fake([ExtractXmpDataJob::class]);
		Configs::set('maintenance_processing_limit', 2);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::lightroomEdits');
		$this->assertNoContent($response);

		Queue::assertPushed(ExtractXmpDataJob::class, 2);
	}

	/**
	 * Q-132-11 A, S-132-26: "Retry failed" queues the photos that could not be read.
	 */
	public function testRetryQueuesTheFailedPhotos(): void
	{
		Queue::fake([ExtractXmpDataJob::class]);
		foreach ([$this->photo1, $this->photo1b, $this->photo2] as $photo) {
			PhotoLightroomEdit::query()->create(['photo_id' => $photo->id, 'settings' => null, 'failure' => XmpReadFailure::UNREADABLE]);
		}
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo3->id, 'settings' => null]);
		Configs::set('maintenance_processing_limit', 2);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::lightroomEditsRetry');
		$this->assertNoContent($response);

		Queue::assertPushed(ExtractXmpDataJob::class, 2);
		Queue::assertNotPushed(ExtractXmpDataJob::class, fn (ExtractXmpDataJob $job) => $job->photo_id === $this->photo3->id);
	}

	/**
	 * A failed photo moved to the trash is out of reach of "Retry failed":
	 * it is not counted either.
	 */
	public function testTheFailedCountLeavesOutTrashedPhotos(): void
	{
		foreach ([$this->photo1, $this->photo1b] as $photo) {
			PhotoLightroomEdit::query()->create(['photo_id' => $photo->id, 'settings' => null, 'failure' => XmpReadFailure::MISSING_FILE]);
		}
		DB::table('trashed_photos')->insert(['photo_id' => $this->photo1b->id, 'trashed_at' => now()]);

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::lightroomEdits');
		$this->assertOk($response);
		self::assertSame(1, $response->json('failed'));
	}

	/**
	 * "Retry failed" takes the photos tried least recently first, so photos
	 * that keep failing never hold back the others.
	 */
	public function testRetryTakesThePhotosTriedLeastRecentlyFirst(): void
	{
		Queue::fake([ExtractXmpDataJob::class]);
		Configs::set('maintenance_processing_limit', 2);
		$ids = [$this->photo1->id, $this->photo1b->id, $this->photo2->id];
		sort($ids);
		// The smallest id was tried last: ordered by id it would be retried first.
		foreach ($ids as $i => $photo_id) {
			$edit = PhotoLightroomEdit::query()->create(['photo_id' => $photo_id, 'settings' => null, 'failure' => XmpReadFailure::UNREADABLE]);
			$edit->updated_at = Carbon::now()->subDays($i + 1);
			$edit->save();
		}

		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::lightroomEditsRetry'));

		Queue::assertPushed(ExtractXmpDataJob::class, 2);
		Queue::assertNotPushed(ExtractXmpDataJob::class, fn (ExtractXmpDataJob $job) => $job->photo_id === $ids[0]);
	}
}
