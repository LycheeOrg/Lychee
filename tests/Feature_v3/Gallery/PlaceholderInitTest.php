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

namespace Tests\Feature_v3\Gallery;

use App\Models\Configs;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * `Gallery::Init` exposes `low_quality_image_placeholder` so the v8 stores
 * skip `Photos/placeholders` when it is off (Feature 124, FR-124-08,
 * S-124-17).
 */
class PlaceholderInitTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('low_quality_image_placeholder', '1');
		parent::tearDown();
	}

	public function testFlagOnByDefault(): void
	{
		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_low_quality_image_placeholder_enabled' => true]);
	}

	public function testFlagFollowsTheSetting(): void
	{
		Configs::set('low_quality_image_placeholder', '0');

		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_low_quality_image_placeholder_enabled' => false]);
	}
}
