<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

use App\Enum\StorageDiskType;
use App\Models\Configs;
use Illuminate\Support\Facades\Storage;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class ConfigTest extends BaseApiWithDataTest
{
	public function testGet(): void
	{
		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);

		$response = $this->getJson('Gallery::getLayout');
		$this->assertOk($response);

		$response = $this->getJson('Gallery::getUploadLimits');
		$this->assertOk($response);

		$response = $this->getJson('Gallery::Footer');
		$this->assertOk($response);
	}

	/** Feature 146 (FR-146-05): a site image marker in `site_logo` gives the URL of its file. */
	public function testSiteLogoMarkerGivesTheFileUrl(): void
	{
		$name = str_repeat('a', 24) . '.webp';
		Configs::set('site_logo', 'site:' . $name);

		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJsonPath('site_logo', Storage::disk(StorageDiskType::LOCAL->value)->url('site/' . $name));
	}
}
