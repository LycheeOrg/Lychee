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

namespace Tests\Unit\Config;

use App\Http\Middleware\ConfigIntegrity;
use Tests\AbstractTestCase;

/**
 * Feature 132, FR-132-06: which settings need the Supporter Edition.
 */
class LightroomSettingsTest extends AbstractTestCase
{
	/** Supporter Edition. */
	private const LIGHTROOM = ['lightroom_enabled', 'lightroom_visibility', 'lightroom_preset_export'];

	public function testLightroomSettingsAreSupporterEdition(): void
	{
		self::assertEqualsCanonicalizing(self::LIGHTROOM, array_values(array_intersect(ConfigIntegrity::SE_FIELDS, self::LIGHTROOM)));
	}

	/**
	 * The backfill runs on every edition.
	 */
	public function testBackfillRatingIsOnEveryEdition(): void
	{
		self::assertNotContains('xmp_backfill_rating', ConfigIntegrity::SE_FIELDS);
	}

	/**
	 * The import maps the rating and label whatever the edition.
	 */
	public function testImportSettingsAreOnEveryEdition(): void
	{
		foreach (['xmp_import_rating', 'xmp_import_colour_label'] as $key) {
			self::assertNotContains($key, ConfigIntegrity::SE_FIELDS, $key);
		}
	}
}
