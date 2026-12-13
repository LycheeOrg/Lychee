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

use App\Jobs\ExtractXmpDataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 131, FR-131-12 (S-131-19): `Maintenance::lightroomEdits` counts
 * the photos never checked for XMP data and checks a batch of them, on
 * every edition.
 */
class LightroomEditsMaintenanceTest extends BaseApiWithDataTest
{
	public function tearDown(): void
	{
		Configs::set('maintenance_processing_limit', 1000);
		parent::tearDown();
	}

	public function testGuest(): void
	{
		$this->assertUnauthorized($this->getJsonWithData('Maintenance::lightroomEdits'));
		$this->assertUnauthorized($this->postJson('Maintenance::lightroomEdits'));
	}

	public function testUser(): void
	{
		$this->assertForbidden($this->actingAs($this->userLocked)->getJsonWithData('Maintenance::lightroomEdits'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::lightroomEdits'));
	}

	public function testCountsThePhotosNotCheckedYetOnEveryEdition(): void
	{
		$total = Photo::query()->count();

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::lightroomEdits');
		$this->assertOk($response);
		self::assertSame($total, $response->json());

		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1->id, 'settings' => null]);
		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::lightroomEdits');
		self::assertSame($total - 1, $response->json());
	}

	public function testChecksABatchOfPhotos(): void
	{
		Queue::fake([ExtractXmpDataJob::class]);
		Configs::set('maintenance_processing_limit', 2);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::lightroomEdits');
		$this->assertNoContent($response);

		Queue::assertPushed(ExtractXmpDataJob::class, 2);
	}
}
