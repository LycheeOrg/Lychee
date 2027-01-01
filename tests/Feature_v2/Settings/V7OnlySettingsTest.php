<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

namespace Tests\Feature_v2\Settings;

use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Config;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * The settings only the v7 front end and its endpoints read are listed while
 * v7 is served, and left out of the settings page once v8 is.
 */
class V7OnlySettingsTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function tearDown(): void
	{
		$this->resetSe();
		parent::tearDown();
	}

	/**
	 * @return string[]
	 */
	private function settingsKeys(): array
	{
		// Some of the keys are Supporter Edition settings.
		$this->requireSe();

		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);

		return collect($response->json())
			->flatMap(fn (array $category): array => $category['configs'])
			->pluck('key')
			->all();
	}

	public function testHiddenWithV8(): void
	{
		Config::set('features.v8', true);

		$keys = $this->settingsKeys();
		self::assertNotEmpty(SettingsController::V7_CONFIGS);
		foreach (SettingsController::V7_CONFIGS as $key) {
			self::assertNotContains($key, $keys, $key);
		}
	}

	/**
	 * Also proves every key of the list is one the database holds.
	 */
	public function testListedWithoutV8(): void
	{
		Config::set('features.v8', false);

		$keys = $this->settingsKeys();
		foreach (SettingsController::V7_CONFIGS as $key) {
			self::assertContains($key, $keys, $key);
		}
	}

	/**
	 * A setting both front ends read stays listed whichever is served.
	 */
	public function testSharedSettingListedWithBoth(): void
	{
		Config::set('features.v8', true);
		self::assertContains('photos_pagination_ui_mode', $this->settingsKeys());

		Config::set('features.v8', false);
		self::assertContains('photos_pagination_ui_mode', $this->settingsKeys());
	}
}
