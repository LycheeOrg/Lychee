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

namespace Tests\Feature_v3\Photo;

use App\Models\Configs;
use App\Repositories\ConfigManager;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 131 (FR-131-09, S-131-13): `Gallery::Init` tells the edit forms
 * whether coordinates are shown to this user, so they show the GPS row.
 */
class GpsCoordinateDisplayInitTest extends BaseApiWithDataTest
{
	private const KEYS = ['gps_coordinate_display', 'gps_coordinate_display_public', 'display_exif_data'];

	/** @var array<string,string> */
	private array $initial_values = [];

	public function setUp(): void
	{
		parent::setUp();
		foreach (self::KEYS as $key) {
			$this->initial_values[$key] = resolve(ConfigManager::class)->getValueAsString($key);
		}
	}

	public function tearDown(): void
	{
		foreach ($this->initial_values as $key => $value) {
			Configs::set($key, $value);
		}
		parent::tearDown();
	}

	public function testEnabledForUserWhenCoordinatesDisplayed(): void
	{
		Configs::set('gps_coordinate_display', '1');
		Configs::set('gps_coordinate_display_public', '0');
		Configs::set('display_exif_data', '1');

		$this->actingAs($this->userMayUpload1)->getJson('Gallery::Init')->assertOk()->assertJsonPath('is_gps_coordinate_display_enabled', true);
	}

	public function testDisabledForEveryoneWhenCoordinatesHidden(): void
	{
		Configs::set('gps_coordinate_display', '0');
		Configs::set('gps_coordinate_display_public', '1');

		$this->actingAs($this->admin)->getJson('Gallery::Init')->assertOk()->assertJsonPath('is_gps_coordinate_display_enabled', false);
	}

	/**
	 * Q-131-12 B: the v2 photo resource sends no coordinates while EXIF data
	 * is hidden, so a form would not know the position it saves.
	 */
	public function testDisabledWhenExifDataHidden(): void
	{
		Configs::set('gps_coordinate_display', '1');
		Configs::set('gps_coordinate_display_public', '1');
		Configs::set('display_exif_data', '0');

		$this->actingAs($this->admin)->getJson('Gallery::Init')->assertOk()->assertJsonPath('is_gps_coordinate_display_enabled', false);
	}

	public function testGuestFollowsThePublicSetting(): void
	{
		Configs::set('gps_coordinate_display', '1');
		Configs::set('gps_coordinate_display_public', '0');
		Configs::set('display_exif_data', '1');
		$this->getJson('Gallery::Init')->assertOk()->assertJsonPath('is_gps_coordinate_display_enabled', false);

		Configs::set('gps_coordinate_display_public', '1');
		$this->getJson('Gallery::Init')->assertOk()->assertJsonPath('is_gps_coordinate_display_enabled', true);
	}
}
