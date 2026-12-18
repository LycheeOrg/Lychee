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

namespace Tests\Feature_v2\UserManagement;

use App\Models\Configs;
use App\Models\User;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 125 (FR-125-04, FR-125-05, ADR-125-02): the `may_use_mcp` right.
 */
class McpRightManagementTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('user_registration_enabled', '0');
		parent::tearDown();
	}

	private function createPayload(string $username, bool $may_use_mcp): array
	{
		return [
			'username' => $username,
			'password' => 'password',
			'may_upload' => false,
			'may_share' => false,
			'may_edit' => false,
			'may_edit_own_settings' => true,
			'may_use_mcp' => $may_use_mcp,
		];
	}

	public function testCreateWithMcpRight(): void
	{
		$response = $this->actingAs($this->admin)->postJson('UserManagement', $this->createPayload('assistant', true));
		$this->assertCreated($response);
		$response->assertJson(['may_use_mcp' => true]);

		$user = User::query()->where('username', '=', 'assistant')->firstOrFail();
		self::assertTrue($user->may_use_mcp);
	}

	public function testCreateWithoutMcpRight(): void
	{
		$response = $this->actingAs($this->admin)->postJson('UserManagement', $this->createPayload('plain', false));
		$this->assertCreated($response);
		$response->assertJson(['may_use_mcp' => false]);

		$user = User::query()->where('username', '=', 'plain')->firstOrFail();
		self::assertFalse($user->may_use_mcp);
	}

	public function testCreateWithoutTheFieldIsRefused(): void
	{
		$payload = $this->createPayload('incomplete', false);
		unset($payload['may_use_mcp']);

		$response = $this->actingAs($this->admin)->postJson('UserManagement', $payload);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['may_use_mcp']);
	}

	public function testEditGrantsAndRevokesTheRight(): void
	{
		$payload = [
			'id' => $this->userNoUpload->id,
			'username' => $this->userNoUpload->username,
			'may_upload' => false,
			'may_share' => false,
			'may_edit' => false,
			'may_edit_own_settings' => true,
			'may_use_mcp' => true,
		];
		$response = $this->actingAs($this->admin)->patchJson('UserManagement', $payload);
		$this->assertNoContent($response);
		self::assertTrue($this->userNoUpload->fresh()->may_use_mcp);

		$payload['may_use_mcp'] = false;
		$response = $this->actingAs($this->admin)->patchJson('UserManagement', $payload);
		$this->assertNoContent($response);
		self::assertFalse($this->userNoUpload->fresh()->may_use_mcp);
	}

	public function testEditWithoutTheFieldIsRefused(): void
	{
		$response = $this->actingAs($this->admin)->patchJson('UserManagement', [
			'id' => $this->userNoUpload->id,
			'username' => $this->userNoUpload->username,
			'may_upload' => false,
			'may_share' => false,
			'may_edit' => false,
			'may_edit_own_settings' => true,
		]);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['may_use_mcp']);
	}

	public function testNonAdminCannotGrantTheRight(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('UserManagement', $this->createPayload('sneaky', true));
		$this->assertForbidden($response);
	}

	public function testListShowsTheRightAndAdminsAlwaysHaveIt(): void
	{
		$response = $this->actingAs($this->admin)->getJson('UserManagement');
		$this->assertOk($response);
		$users = collect($response->json())->keyBy('id');
		self::assertTrue($users[$this->admin->id]['may_use_mcp']);
		self::assertFalse($users[$this->userNoUpload->id]['may_use_mcp']);
	}

	public function testRegistrationDoesNotGrantTheRight(): void
	{
		Configs::set('user_registration_enabled', '1');

		$response = $this->putJson('/Profile', [
			'username' => 'registered',
			'email' => 'registered@example.com',
			'password' => 'password123',
			'password_confirmation' => 'password123',
		]);
		$this->assertCreated($response);

		$user = User::query()->where('username', '=', 'registered')->firstOrFail();
		self::assertFalse($user->may_use_mcp);
	}
}
