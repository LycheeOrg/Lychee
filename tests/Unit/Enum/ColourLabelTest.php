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

namespace Tests\Unit\Enum;

use App\Enum\ColourLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Unit tests for the ColourLabel enum (Feature 129, FR-129-03, T-129-01;
 * Feature 131, FR-131-04, FR-131-17: purple and XMP label names).
 */
class ColourLabelTest extends AbstractTestCase
{
	public function testValues(): void
	{
		$this->assertSame(['red', 'yellow', 'green', 'blue', 'purple'], array_map(fn (ColourLabel $l) => $l->value, ColourLabel::cases()));
	}

	public function testFromValue(): void
	{
		$this->assertSame(ColourLabel::RED, ColourLabel::from('red'));
		$this->assertSame(ColourLabel::BLUE, ColourLabel::from('blue'));
	}

	public function testUnknownValueReturnsNull(): void
	{
		$this->assertNull(ColourLabel::tryFrom('orange'));
		$this->assertNull(ColourLabel::tryFrom('Red'));
	}

	/**
	 * @return array<string,array{string,ColourLabel|null}>
	 */
	public static function xmpLabels(): array
	{
		return [
			'English' => ['Red', ColourLabel::RED],
			'lower case' => ['yellow', ColourLabel::YELLOW],
			'upper case' => ['GREEN', ColourLabel::GREEN],
			'trimmed' => ["  Blue \n", ColourLabel::BLUE],
			'purple' => ['Purple', ColourLabel::PURPLE],
			'German' => ['Rot', ColourLabel::RED],
			'German umlaut' => ['Grün', ColourLabel::GREEN],
			'German upper umlaut' => ['GRÜN', ColourLabel::GREEN],
			'French' => ['Violet', ColourLabel::PURPLE],
			'Spanish' => ['Amarillo', ColourLabel::YELLOW],
			'Dutch' => ['Blauw', ColourLabel::BLUE],
			'Russian' => ['Красный', ColourLabel::RED],
			'Japanese' => ['紫', ColourLabel::PURPLE],
			'Simplified Chinese' => ['绿色', ColourLabel::GREEN],
			'custom label set' => ['To Do', null],
			'unknown colour' => ['Orange', null],
			'empty' => ['', null],
			'blank' => ['   ', null],
		];
	}

	#[DataProvider('xmpLabels')]
	public function testFromXmpLabel(string $label, ?ColourLabel $expected): void
	{
		$this->assertSame($expected, ColourLabel::fromXmpLabel($label));
	}

	/**
	 * The names come from Lychee's translations, not from a table in code:
	 * a language Lychee ships later is matched as soon as it exists.
	 */
	public function testALanguageAddedLaterIsMatched(): void
	{
		self::assertNull(ColourLabel::fromXmpLabel('Punane'));

		config(['app.supported_locale' => [...config()->array('app.supported_locale'), 'et']]);
		app('translator')->addLines(['gallery.filter.colour_red' => 'Punane'], 'et');

		self::assertSame(ColourLabel::RED, ColourLabel::fromXmpLabel('Punane'));
	}

	public function testValuesFitTheColumn(): void
	{
		foreach (ColourLabel::cases() as $case) {
			$this->assertLessThanOrEqual(8, strlen($case->value));
		}
	}
}
