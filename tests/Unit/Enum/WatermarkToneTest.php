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

use App\Enum\WatermarkTone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 140 (FR-140-05, FR-140-06, T-140-04): the light/dark decision,
 * tested without images (S-140-01, S-140-02, S-140-05, S-140-06, S-140-12).
 */
class WatermarkToneTest extends AbstractTestCase
{
	private int $calls = 0;

	public function testValues(): void
	{
		$this->assertSame(['auto', 'light', 'dark'], array_map(fn (WatermarkTone $t) => $t->value, WatermarkTone::cases()));
	}

	public function testAutoColourOffIsLightWithoutMeasuring(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::AUTO, false, true, 55, $this->luma(100.0));

		$this->assertSame(WatermarkTone::LIGHT, $tone);
		$this->assertSame(0, $this->calls);
	}

	public function testNoDarkWatermarkIsLightWithoutMeasuring(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::AUTO, true, false, 55, $this->luma(100.0));

		$this->assertSame(WatermarkTone::LIGHT, $tone);
		$this->assertSame(0, $this->calls);
	}

	/**
	 * @return array<string,array{float|null,int,WatermarkTone}>
	 */
	public static function measured(): array
	{
		return [
			'luma equal to the threshold' => [55.0, 55, WatermarkTone::LIGHT],
			'threshold 100, luma 100' => [100.0, 100, WatermarkTone::LIGHT],
			'threshold 0, luma 0' => [0.0, 0, WatermarkTone::LIGHT],
			'threshold 0, luma 0.1' => [0.1, 0, WatermarkTone::DARK],
			'luma 80, threshold 55' => [80.0, 55, WatermarkTone::DARK],
			'luma 54.9, threshold 55' => [54.9, 55, WatermarkTone::LIGHT],
			'measurement failed' => [null, 55, WatermarkTone::LIGHT],
			'measurement failed, threshold 0' => [null, 0, WatermarkTone::LIGHT],
		];
	}

	#[DataProvider('measured')]
	public function testAutoFollowsTheBrightness(?float $luma, int $threshold, WatermarkTone $expected): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::AUTO, true, true, $threshold, $this->luma($luma));

		$this->assertSame($expected, $tone);
		$this->assertSame(1, $this->calls);
	}

	public function testPhotoSetToLightIsNotMeasured(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::LIGHT, true, true, 55, $this->luma(100.0));

		$this->assertSame(WatermarkTone::LIGHT, $tone);
		$this->assertSame(0, $this->calls);
	}

	public function testPhotoSetToDarkIsNotMeasured(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::DARK, true, true, 55, $this->luma(0.0));

		$this->assertSame(WatermarkTone::DARK, $tone);
		$this->assertSame(0, $this->calls);
	}

	public function testPhotoSetToDarkWithAutoColourOffIsLight(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::DARK, false, true, 55, $this->luma(0.0));

		$this->assertSame(WatermarkTone::LIGHT, $tone);
		$this->assertSame(0, $this->calls);
	}

	public function testPhotoSetToDarkWithoutDarkWatermarkIsLight(): void
	{
		$tone = WatermarkTone::choose(WatermarkTone::DARK, true, false, 55, $this->luma(0.0));

		$this->assertSame(WatermarkTone::LIGHT, $tone);
		$this->assertSame(0, $this->calls);
	}

	public function testNeverReturnsAuto(): void
	{
		foreach (WatermarkTone::cases() as $photo_tone) {
			foreach ([true, false] as $auto_color) {
				foreach ([true, false] as $has_dark) {
					foreach ([null, 0.0, 55.0, 100.0] as $luma) {
						foreach ([0, 55, 100] as $threshold) {
							$tone = WatermarkTone::choose($photo_tone, $auto_color, $has_dark, $threshold, fn (): ?float => $luma);
							$this->assertNotSame(WatermarkTone::AUTO, $tone);
						}
					}
				}
			}
		}
	}

	/**
	 * A measuring closure that counts its calls.
	 */
	private function luma(?float $value): \Closure
	{
		return function () use ($value): ?float {
			$this->calls++;

			return $value;
		};
	}
}
