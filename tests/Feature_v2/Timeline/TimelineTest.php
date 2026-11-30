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

namespace Tests\Feature_v2\Timeline;

use App\Models\Configs;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class TimelineTest extends BaseApiWithDataTest
{
	public function testUnauthorized(): void
	{
		$response = $this->getJson('Timeline');
		$this->assertUnauthorized($response);

		$response = $this->getJson('Timeline::dates');
		$this->assertUnauthorized($response);

		$response = $this->getJson('Timeline::init');
		$this->assertOk($response);
		$response->assertJson([
			'photo_layout' => 'square',
			'is_timeline_page_enabled' => true,
			'config' => [],
			'rights' => [],
		]);
	}

	public function testAuthorizedPublic(): void
	{
		Configs::set('timeline_photos_public', '1');

		$response = $this->getJson('Timeline');
		$this->assertOk($response);

		$response = $this->getJson('Timeline::dates');
		$this->assertOk($response);

		$response = $this->getJsonWithData('Timeline::dates', ['date' => '2021-01-01']);
		$this->assertOk($response);

		$response = $this->getJsonWithData('Timeline::dates', ['photoId' => $this->photo1->id]);
		$this->assertOk($response);

		// Opening the timeline at a date pages through countYoungerFromDate().
		$response = $this->getJsonWithData('Timeline', ['date' => '2021-01-01']);
		$this->assertOk($response);

		$response = $this->getJson('Timeline::init');
		$this->assertOk($response);
		$response->assertJson([
			'photo_layout' => 'square',
			'is_timeline_page_enabled' => true,
			'config' => [],
			'rights' => [],
		]);

		Configs::set('timeline_photos_public', '0');
	}
}