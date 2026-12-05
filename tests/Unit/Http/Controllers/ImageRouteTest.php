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

namespace Tests\Unit\Http\Controllers;

use App\Http\Controllers\SecurePathController;
use App\Http\Controllers\SecurePathControllerLegacy;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\AbstractTestCase;

/**
 * The `image` route picks its controller by `features.v8` (Feature 121, FR-121-07, S-121-20).
 */
class ImageRouteTest extends AbstractTestCase
{
	public function testV8UsesTheNewController(): void
	{
		self::assertSame(SecurePathController::class, $this->imageControllerFor(true));
	}

	public function testV8OffUsesTheLegacyController(): void
	{
		self::assertSame(SecurePathControllerLegacy::class, $this->imageControllerFor(false));
	}

	private function imageControllerFor(bool $v8): ?string
	{
		config(['features.v8' => $v8]);
		Route::setRoutes(new RouteCollection());
		Route::middleware('web')->group(base_path('routes/web_v2.php'));
		Route::getRoutes()->refreshNameLookups();

		return Route::getRoutes()->getByName('image')?->getControllerClass();
	}
}
