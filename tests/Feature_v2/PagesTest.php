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

use Tests\Feature_v2\Base\BaseApiWithDataTest;

class PagesTest extends BaseApiWithDataTest
{
	public function testIndex(): void
	{
		collect([
			'/',
			'/diagnostics',
			'/gallery',
			'/gallery/' . $this->album4->id,
			'/gallery/' . $this->album4->id . '/' . $this->photo4->id,
			'/frame',
			'/frame/' . $this->album4->id,
			'/map',
			'/map/' . $this->album4->id,
			'/search',
			'/search/' . $this->album4->id,
			'/search/' . $this->album4->id . '/' . $this->photo4->id,
		])->each(function ($addr): void {
			$response = $this->get($addr);
			$this->assertOk($response);
			$response->assertViewIs('vueapp');
		});
	}

	public function testRedirect(): void
	{
		collect([
			'/admin/settings',
			'/admin/jobs',
			'/admin/users',
			'/admin/maintenance',
			'/admin/site-images',
			'/profile',
			'/sharing',
		])->each(function ($addr): void {
			$response = $this->get($addr);
			$this->assertRedirect($response);
		});
	}

	public function testVueCrash(): void
	{
		$response = $this->get('/gallery/1234567890');
		self::assertNotFound($response);
	}
}