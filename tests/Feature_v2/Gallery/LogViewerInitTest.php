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

namespace Tests\Feature_v2\Gallery;

use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The menus link to the log viewer only when LOG_VIEWER_ENABLED turns it on.
 */
class LogViewerInitTest extends BaseApiWithDataTest
{
	public function testLogViewerDisabledByDefault(): void
	{
		$response = $this->actingAs($this->admin)->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_log_viewer_enabled' => false]);
	}

	public function testLogViewerEnabled(): void
	{
		config(['features.log-viewer' => true]);

		$response = $this->actingAs($this->admin)->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJson(['is_log_viewer_enabled' => true]);

		config(['features.log-viewer' => false]);
	}
}
