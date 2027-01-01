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

use App\Enum\StorageDiskType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class GetAllSettingsTest extends BaseApiWithDataTest
{
	public function testGetAllSettingsGuest(): void
	{
		$response = $this->getJson('Settings');
		$this->assertUnauthorized($response);

		$response = $this->getJson('Settings::init');
		$this->assertUnauthorized($response);

		$response = $this->getJson('Settings::getLanguages');
		$this->assertUnauthorized($response);
	}

	public function testGetAllSettingUser(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJson('Settings');
		$this->assertForbidden($response);

		$response = $this->actingAs($this->userMayUpload1)->getJson('Settings::init');
		$this->assertForbidden($response);

		$response = $this->actingAs($this->userMayUpload1)->getJson('Settings::getLanguages');
		$this->assertForbidden($response);
	}

	/**
	 * Feature 146 (FR-146-10, S-146-13): site image keys carry their type and the preview of a marker.
	 */
	public function testSiteImageKeysCarryPreview(): void
	{
		$marker = 'site:abcdefghijklmnopqrstuvwx.png';
		DB::table('configs')->where('key', '=', 'landing_logo')->update(['value' => $marker]);

		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);

		$configs = collect($response->json())->pluck('configs')->flatten(1)->keyBy('key');
		self::assertSame('site_image', $configs['landing_logo']['type']);
		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url('site/abcdefghijklmnopqrstuvwx.png'), $configs['landing_logo']['preview_url']);
		self::assertSame('site_image', $configs['landing_background_landscape']['type']);
		self::assertNull($configs['landing_background_landscape']['preview_url']);
		self::assertSame('string', $configs['site_title']['type']);
		self::assertNull($configs['site_title']['preview_url']);
	}

	public function testGetAllSettingsAdmin(): void
	{
		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);
		$response->assertJson([
			[
				'cat' => 'config',
				'name' => 'Basics',
			],
			[
				'cat' => 'lychee SE',
				'name' => 'Lychee SE',
			],
			[
				'cat' => 'Gallery',
				'name' => 'Gallery',
			],
			[
				'cat' => 'Mod Welcome',
				'name' => 'Landing page',
			],
		]);

		// Mod Cache must be hidden by default (ENABLE_CACHING defaults to false).
		$response->assertJsonMissing(['cat' => 'Mod Cache']);

		$response = $this->actingAs($this->admin)->getJson('Settings::init');
		$this->assertOk($response);
		$response->assertJson([
			'default_old_settings' => '0',
			'default_expert_settings' => '0',
			'default_all_settings' => '0',
		]);

		$response = $this->actingAs($this->admin)->getJson('Settings::getLanguages');
		$this->assertOk($response);
	}

	public function testModCacheVisibleWhenFeatureEnabled(): void
	{
		config(['features.enable-caching' => true]);

		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);
		$response->assertJsonFragment(['cat' => 'Mod Cache']);
	}

	public function testModCacheHiddenWhenFeatureDisabled(): void
	{
		config(['features.enable-caching' => false]);

		$response = $this->actingAs($this->admin)->getJson('Settings');
		$this->assertOk($response);
		// The response-cache-specific keys (Feature 040) are hidden...
		$response->assertJsonMissing(['key' => 'cache_enabled']);
		// ...but the managed-cache keys (Feature 052/053) stay visible regardless,
		// since ManagedCacheService is fully independent of the response cache.
		$response->assertJsonMissing(['key' => 'managed_cache_enabled']);
		$response->assertJsonMissing(['key' => 'managed_cache_ttl']);
		$response->assertJsonMissing(['key' => 'managed_cache_albums_enabled']);
	}
}