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

namespace Tests\Feature_v2\User;

use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 125: `UserResource::mcp_url` (FR-125-13, S-125-19).
 */
class McpUserResourceTest extends BaseApiWithDataTest
{
	public function testNullWhenTheFeatureIsOff(): void
	{
		config(['features.mcp' => false]);

		$response = $this->actingAs($this->admin)->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', null);
	}

	public function testNullWhenV8IsOff(): void
	{
		config(['features.mcp' => true, 'features.v8' => false]);

		$response = $this->actingAs($this->admin)->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', null);
	}

	public function testNullForAUserWithoutTheRight(): void
	{
		config(['features.mcp' => true]);

		$response = $this->actingAs($this->userMayUpload1)->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', null);
	}

	public function testUrlForAUserWithTheRight(): void
	{
		config(['features.mcp' => true]);
		$this->userMayUpload1->may_use_mcp = true;
		$this->userMayUpload1->save();

		$response = $this->actingAs($this->userMayUpload1)->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', url('/mcp'));
	}

	public function testUrlForAnAdmin(): void
	{
		config(['features.mcp' => true]);

		$response = $this->actingAs($this->admin)->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', url('/mcp'));
	}

	public function testNullForAGuest(): void
	{
		config(['features.mcp' => true]);

		$response = $this->getJson('Auth::user');
		$this->assertOk($response);
		$response->assertJsonPath('mcp_url', null);
	}
}
