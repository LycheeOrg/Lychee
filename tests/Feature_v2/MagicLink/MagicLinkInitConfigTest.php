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

namespace Tests\Feature_v2\MagicLink;

use App\Models\Configs;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-01, DO-130-07, S-130-06: the flag and the lifetime reach the front end.
 */
class MagicLinkInitConfigTest extends BaseApiWithDataTest
{
	use ConfiguresMagicLink;

	protected function setUp(): void
	{
		parent::setUp();
		$this->configureMagicLink();
	}

	protected function tearDown(): void
	{
		Configs::set('magic_link_enabled', '0');
		$this->resetPro();
		parent::tearDown();
	}

	public function testActive(): void
	{
		Configs::set('magic_link_lifetime', '9');

		$response = $this->getJson('Gallery::Init');

		$this->assertOk($response);
		$response->assertJson(['is_magic_link_enabled' => true, 'magic_link_lifetime' => 9]);
	}

	public function testInactive(): void
	{
		config(['mail.mailers.smtp.host' => null]);

		$response = $this->getJson('Gallery::Init');

		$this->assertOk($response);
		$response->assertJson(['is_magic_link_enabled' => false]);
	}
}
