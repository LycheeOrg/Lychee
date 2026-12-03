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

namespace Tests\Mcp;

use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: endpoint gating (FR-125-01 … 04, FR-125-11, S-125-01 … 04).
 */
class McpEndpointTest extends BaseMcpTest
{
	public function testFlagOffAnswers501(): void
	{
		config(['features.mcp' => false]);
		$token = $this->tokenFor($this->admin);

		$response = $this->initialize($token);
		$response->assertStatus(501);
	}

	/**
	 * The read tools bridge the v3 listing requests, which need v8 (Q-125-09 A).
	 */
	public function testV8OffAnswers501(): void
	{
		config(['features.v8' => false]);
		$token = $this->tokenFor($this->admin);

		$response = $this->initialize($token);
		$response->assertStatus(501);
	}

	public function testNoTokenAnswers401WithChallenge(): void
	{
		$response = $this->initialize(null);
		$response->assertStatus(401);
		self::assertStringStartsWith('Bearer', (string) $response->headers->get('WWW-Authenticate'));
	}

	public function testUnknownBearerTokenAnswers400(): void
	{
		config(['auth.token_guard.fail_bearer_authenticable_not_found' => true]);

		$response = $this->initialize('not-a-real-token');
		$response->assertStatus(400);
	}

	public function testUserWithoutRightAnswers403(): void
	{
		$token = $this->tokenFor($this->userMayUpload1, may_use_mcp: false);

		$response = $this->initialize($token);
		$response->assertStatus(403);
	}

	public function testUserWithRightInitializes(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$response = $this->initialize($token);
		$this->assertOk($response);
		$response->assertJsonPath('result.serverInfo.name', 'Lychee');
		$response->assertJsonPath('result.protocolVersion', self::PROTOCOL_VERSION);
		self::assertNotEmpty($response->json('result.instructions'));
		self::assertNull($response->headers->get('Mcp-Session-Id'));
	}

	public function testAdminWithoutTheColumnInitializes(): void
	{
		$token = $this->tokenFor($this->admin, may_use_mcp: false);

		$response = $this->initialize($token);
		$this->assertOk($response);
	}

	public function testToolsListAnswers(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$response = $this->rpc('tools/list', [], $token);
		$this->assertOk($response);
		self::assertIsArray($response->json('result.tools'));
	}

	public function testToolsCarryTheirHints(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$response = $this->rpc('tools/list', [], $token);
		$this->assertOk($response);

		$hints = [];
		foreach ($response->json('result.tools') as $tool) {
			$annotations = $tool['annotations'] ?? [];
			unset($annotations['title']);
			ksort($annotations);
			$hints[$tool['name']] = $annotations;
		}
		ksort($hints);

		$read = ['readOnlyHint' => true];
		$additive = ['destructiveHint' => false];
		$overwrite = ['destructiveHint' => true, 'idempotentHint' => true];
		self::assertSame([
			'copy_photos' => $additive,
			'create_album' => $additive,
			'get_album' => $read,
			'get_photo' => $read,
			'get_photo_image' => $read,
			'list_albums' => $read,
			// list_people is only listed with AI vision faces on.
			'list_tags' => $read,
			'move_photos' => $overwrite,
			'rename_photo' => $overwrite,
			'search' => $read,
			'set_photo_description' => $overwrite,
			'set_photo_highlighted' => $overwrite,
			'set_photo_rating' => $overwrite,
			'set_photo_tags' => $overwrite,
		], $hints);
	}

	public function testGetAnswers405(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$response = $this->get(self::MCP_URI, ['Authorization' => 'Bearer ' . $token]);
		$response->assertStatus(405);
		$response->assertHeader('Allow', 'POST');

		$response = $this->delete(self::MCP_URI, [], ['Authorization' => 'Bearer ' . $token]);
		$response->assertStatus(405);
	}
}
