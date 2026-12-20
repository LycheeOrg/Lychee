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

namespace Tests\Install;

use App\Http\Middleware\AdminUserStatus;
use App\Http\Middleware\InstallationStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;

class AdminTest extends AbstractTestCase
{
	use DatabaseTransactions;

	protected function setUp(): void
	{
		parent::setUp();
	}

	protected function tearDown(): void
	{
		parent::tearDown();
	}

	public function testGet(): void
	{
		$response = $this->get('install/admin');
		$this->assertOk($response);

		$response = $this->withoutMiddleware(InstallationStatus::class)->get('install/admin');
		$this->assertOk($response);

		$response = $this->withoutMiddleware([InstallationStatus::class, AdminUserStatus::class])->get('install/admin');
		$this->assertOk($response);
	}

	public function testPost(): void
	{
		$response = $this->post('install/admin');
		/** @disregard */
		self::assertEquals(422, $response->baseResponse->exception->status);
		$this->assertRedirect($response);

		$response = $this->withoutMiddleware([InstallationStatus::class, AdminUserStatus::class])->post('install/admin', [
			'username' => 'admin',
			'password' => 'admin',
			'password_confirmation' => 'admin',
		]);
		$this->assertOk($response);
		// $response->assertViewIs('install.setup-success');
		// Feature 115 (FR-115-14): the first admin may import from the whole server.
		self::assertSame('/', DB::table('users')->where('username', '=', 'admin')->value('server_path'));

		$response = $this->withoutMiddleware([InstallationStatus::class, AdminUserStatus::class])->post('install/admin', [
			'username' => 'admin',
			'password' => 'admin',
			'password_confirmation' => 'admin',
		]);
		$this->assertOk($response);
		// The response is rendered from AdminSetterHandler (exception-handling
		// pipeline), which flattens it to raw content before it reaches the test
		// client - Laravel's toIlluminateResponse() discards the View object, so
		// assertViewIs() cannot be used here; assert on the rendered error instead.
		$response->assertSee('Admin User has already been set', false);
	}
}