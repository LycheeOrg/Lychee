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

namespace Tests\Feature_v3\Settings;

use App\Http\Controllers\Admin\SettingsController;
use App\Http\Middleware\ConfigIntegrity;
use Tests\AbstractTestCase;

/**
 * Feature 131, FR-131-06: which settings are v8 only and which need the
 * Supporter Edition.
 */
class LightroomSettingsTest extends AbstractTestCase
{
	/** Shown and exported in v8 only, Supporter Edition. */
	private const LIGHTROOM = ['lightroom_enabled', 'lightroom_visibility', 'lightroom_preset_export'];

	public function testLightroomSettingsAreV8OnlyAndSupporterEdition(): void
	{
		self::assertEqualsCanonicalizing(self::LIGHTROOM, array_values(array_intersect(SettingsController::V8_CONFIGS, self::LIGHTROOM)));
		self::assertEqualsCanonicalizing(self::LIGHTROOM, array_values(array_intersect(ConfigIntegrity::SE_FIELDS, self::LIGHTROOM)));
	}

	/**
	 * Only the v8 maintenance card runs the backfill; every edition.
	 */
	public function testBackfillRatingIsV8OnlyOnEveryEdition(): void
	{
		self::assertContains('xmp_backfill_rating', SettingsController::V8_CONFIGS);
		self::assertNotContains('xmp_backfill_rating', ConfigIntegrity::SE_FIELDS);
	}

	/**
	 * The import maps the rating and label whatever the frontend and edition.
	 */
	public function testImportSettingsShowEverywhere(): void
	{
		foreach (['xmp_import_rating', 'xmp_import_colour_label'] as $key) {
			self::assertNotContains($key, SettingsController::V8_CONFIGS, $key);
			self::assertNotContains($key, ConfigIntegrity::SE_FIELDS, $key);
		}
	}
}
