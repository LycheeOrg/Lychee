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

namespace Tests\Feature_v3\Lightroom;

use App\Events\PhotoListingCacheFlushRequested;
use App\Models\Configs;
use App\Models\PhotoLightroomEdit;
use Illuminate\Support\Facades\Event;
use LycheeVerify\Contract\Status;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 132, FR-132-18 (S-132-25): the details tier tells v8 which photos
 * have a Lightroom edit, while the edits are shown.
 */
class PhotoDetailsLightroomFlagTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1->id, 'settings' => ['ProcessVersion' => '15.4', 'Exposure2012' => '+0.47']]);
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1b->id, 'settings' => null]);
	}

	protected function tearDown(): void
	{
		Configs::set('lightroom_enabled', true);
		$this->resetSe();
		parent::tearDown();
	}

	public function testFlagsThePhotosWithAnEdit(): void
	{
		$this->requireSe();

		$response = $this->details();
		$this->assertOk($response);

		$flags = array_combine($response->json('ids'), $response->json('has_lightroom_edits'));
		self::assertTrue($flags[$this->photo1->id]);
		self::assertFalse($flags[$this->photo1b->id], 'checked, without an edit');
	}

	public function testAllFalseWithoutSupporterEdition(): void
	{
		// The free edition itself: a local licence must not turn the instance into SE.
		$this->requireSe(Status::FREE_EDITION);

		$response = $this->details();
		$this->assertOk($response);
		self::assertSame([false, false], $response->json('has_lightroom_edits'));
	}

	public function testAllFalseWithTheSwitchOff(): void
	{
		$this->requireSe();
		Configs::set('lightroom_enabled', false);

		$response = $this->details();
		$this->assertOk($response);
		self::assertSame([false, false], $response->json('has_lightroom_edits'));
	}

	public function testChangingTheSwitchFlushesThePhotoListings(): void
	{
		$this->requireSe();
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'lightroom_enabled', 'value' => '0']]]);
		$this->assertOk($response);

		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	private function details(): \Illuminate\Testing\TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/' . $this->album1->id . '/Photos/details', [
			'photo_ids' => [$this->photo1->id, $this->photo1b->id],
		]);
	}
}
