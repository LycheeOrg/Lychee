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

namespace Tests\Unit\Middleware;

use App\Exceptions\Internal\LycheeInvalidArgumentException;
use App\Exceptions\UnauthenticatedException;
use App\Http\Middleware\LoginRequired;
use App\Models\Configs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Tests\AbstractTestCase;

class LoginRequiredTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testExceptionLoginRequired(): void
	{
		Config::set('features.populate-request-macros', true);
		Configs::set('login_required', '1');

		$request = $this->mock(Request::class);
		$middleware = new LoginRequired();
		$this->assertThrows(fn () => $middleware->handle($request, fn (): int => 1, 'root'), UnauthenticatedException::class);
	}

	public function testExceptionLoginNotRequired(): void
	{
		Config::set('features.populate-request-macros', true);
		Configs::set('login_required', '1');
		Configs::set('login_required_root_only', '1');

		$request = $this->mock(Request::class);
		$middleware = new LoginRequired();
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1, 'album'));
	}

	public function testExceptionWrongParam(): void
	{
		Config::set('features.populate-request-macros', true);
		Configs::set('login_required', '1');

		$request = $this->mock(Request::class);

		$middleware = new LoginRequired();
		$this->assertThrows(fn () => $middleware->handle($request, fn (): int => 1, 'nope'), LycheeInvalidArgumentException::class);
	}

	public function testAlwaysRedirectsAnonymousUsers(): void
	{
		$request = Request::create('/some/protected/route');
		$middleware = new LoginRequired();

		$response = $middleware->handle($request, fn (): int => 1, 'always');

		self::assertEquals(302, $response->getStatusCode());
	}
}