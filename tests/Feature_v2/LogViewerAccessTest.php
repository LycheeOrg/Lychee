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

namespace Tests\Feature_v2;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Facade;
use Opcodes\LogViewer\Http\Middleware\AuthorizeLogViewer;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Octane drops the scoped instances of the base application after every
 * request, and log-viewer binds its service as scoped: the access rule must
 * survive that (opcodesio/log-viewer#494).
 */
class LogViewerAccessTest extends BaseApiWithDataTest
{
	public function testGuestIsRefusedOnALaterOctaneRequest(): void
	{
		$this->simulateOctaneRequestBoundary();

		$this->expectException(AuthorizationException::class);
		$this->authorizeLogViewer();
	}

	public function testNonAdminIsRefusedOnALaterOctaneRequest(): void
	{
		$this->actingAs($this->userMayUpload1);
		$this->simulateOctaneRequestBoundary();

		$this->expectException(AuthorizationException::class);
		$this->authorizeLogViewer();
	}

	public function testGuestIsRefusedInProductionOnALaterOctaneRequest(): void
	{
		$this->app['env'] = 'production';
		$this->simulateOctaneRequestBoundary();

		$this->expectException(AuthorizationException::class);
		$this->authorizeLogViewer();
	}

	public function testAdminIsAllowedInProductionOnALaterOctaneRequest(): void
	{
		$this->app['env'] = 'production';
		$this->actingAs($this->admin);
		$this->simulateOctaneRequestBoundary();

		self::assertSame('passed', $this->authorizeLogViewer());
	}

	/**
	 * What Octane does between two requests on the same worker:
	 * FlushTemporaryContainerInstances forgets the scoped instances of the
	 * base application, and CurrentApplication::set() clears the facades.
	 */
	private function simulateOctaneRequestBoundary(): void
	{
		$this->app->forgetScopedInstances();
		Facade::clearResolvedInstances();
	}

	private function authorizeLogViewer(): mixed
	{
		return (new AuthorizeLogViewer())->handle(request(), fn (): string => 'passed');
	}
}
