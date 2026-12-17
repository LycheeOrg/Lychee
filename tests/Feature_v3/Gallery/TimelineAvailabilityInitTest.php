<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Gallery;

use App\Models\Configs;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * The timeline flag of Gallery::Init drives the Timeline entry of the left menu,
 * so it must match the authorization of the timeline endpoints for the current user.
 */
class TimelineAvailabilityInitTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('timeline_page_enabled', '1');
		Configs::set('timeline_photos_public', '0');
		parent::tearDown();
	}

	public function testGuestWithPrivateTimeline(): void
	{
		Configs::set('timeline_page_enabled', '1');
		Configs::set('timeline_photos_public', '0');

		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_timeline_page_enabled' => false]);
	}

	public function testGuestWithPublicTimeline(): void
	{
		Configs::set('timeline_page_enabled', '1');
		Configs::set('timeline_photos_public', '1');

		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_timeline_page_enabled' => true]);
	}

	public function testUserWithPrivateTimeline(): void
	{
		Configs::set('timeline_page_enabled', '1');
		Configs::set('timeline_photos_public', '0');

		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_timeline_page_enabled' => true]);
	}

	public function testUserWithDisabledTimeline(): void
	{
		Configs::set('timeline_page_enabled', '0');
		Configs::set('timeline_photos_public', '1');

		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_timeline_page_enabled' => false]);
	}
}
