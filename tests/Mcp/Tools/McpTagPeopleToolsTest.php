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

namespace Tests\Mcp\Tools;

use App\Models\Configs;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: `list_tags` and `list_people` (FR-125-06, FR-125-09, S-125-05, S-125-11).
 */
class McpTagPeopleToolsTest extends BaseMcpTest
{
	protected function tearDown(): void
	{
		Configs::set('ai_vision_enabled', '0');
		Configs::set('ai_vision_face_enabled', '0');
		parent::tearDown();
	}

	public function testListTags(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'list_tags');

		self::assertContains('test', array_column($result['tags'], 'name'));
	}

	public function testListPeopleIsHiddenWhenFaceRecognitionIsOff(): void
	{
		Configs::set('ai_vision_enabled', '0');

		self::assertNotContains('list_people', $this->listToolNames($this->tokenFor($this->userMayUpload1)));
	}

	public function testListPeopleWhenFaceRecognitionIsOn(): void
	{
		config(['features.ai-vision' => true, 'features.v8' => true]);
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		$token = $this->tokenFor($this->admin);

		self::assertContains('list_people', $this->listToolNames($token));
		$result = $this->callToolOk($token, 'list_people');
		self::assertIsArray($result['people']);
	}
}
