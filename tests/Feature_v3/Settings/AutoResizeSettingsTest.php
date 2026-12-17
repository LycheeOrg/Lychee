<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Settings;

use App\Http\Controllers\Admin\SettingsController;
use App\Http\Middleware\ConfigIntegrity;
use Illuminate\Support\Facades\Config;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 126: the auto-resize settings are Supporter Edition and v8 only,
 * and the four dependent settings require the main switch (FR-126-12 … 14).
 */
class AutoResizeSettingsTest extends BaseApiWithDataTest
{
	use RequireSE;

	private const ENABLED = 'auto_resize_original_enabled';

	private const DEPENDENT = [
		'auto_resize_original_max_long_edge',
		'auto_resize_original_max_short_edge',
		'auto_resize_original_update_checksum',
		'auto_resize_original_existing_enabled',
	];

	protected function tearDown(): void
	{
		$this->resetSe();
		parent::tearDown();
	}

	/**
	 * @return string[]
	 */
	private static function allKeys(): array
	{
		return [self::ENABLED, ...self::DEPENDENT];
	}

	/**
	 * @return array<string,array{key:string,required_keys:string[]}>
	 */
	private function listedConfigs(): array
	{
		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);

		return collect($response->json())
			->flatMap(fn ($category) => $category['configs'])
			->keyBy('key')
			->all();
	}

	public function testHiddenWithoutV8(): void
	{
		Config::set('features.v8', false);
		$this->requireSe();

		$configs = $this->listedConfigs();
		foreach (self::allKeys() as $key) {
			self::assertArrayNotHasKey($key, $configs);
		}
	}

	public function testListedWithV8AndSupporterEdition(): void
	{
		Config::set('features.v8', true);
		$this->requireSe();

		$configs = $this->listedConfigs();
		self::assertArrayHasKey(self::ENABLED, $configs);
		self::assertSame([], $configs[self::ENABLED]['required_keys']);
		foreach (self::DEPENDENT as $key) {
			self::assertArrayHasKey($key, $configs);
			self::assertSame([self::ENABLED], $configs[$key]['required_keys'], $key);
		}
	}

	public function testKeysAreV8OnlyAndSupporterEdition(): void
	{
		$keys = self::allKeys();
		self::assertEqualsCanonicalizing($keys, array_values(array_intersect(SettingsController::V8_CONFIGS, $keys)));
		self::assertEqualsCanonicalizing($keys, array_values(array_intersect(ConfigIntegrity::SE_FIELDS, $keys)));
	}
}
