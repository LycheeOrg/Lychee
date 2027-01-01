<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Settings;

use App\Models\Configs;
use App\Repositories\ConfigManager;
use Illuminate\Database\Migrations\Migration;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 145 (FR-145-01, S-145-14, S-145-15): `color_scheme` replaces
 * `dark_mode_enabled` and keeps the scheme of existing installs.
 */
class ColorSchemeMigrationTest extends BaseApiWithDataTest
{
	private const OLD = 'dark_mode_enabled';
	private const NEW = 'color_scheme';

	protected function tearDown(): void
	{
		resolve(ConfigManager::class)->invalidateCache();
		parent::tearDown();
	}

	private function migration(): Migration
	{
		/** @var Migration $migration */
		$migration = require base_path('database/migrations/2026_12_27_000001_replace_dark_mode_enabled_with_color_scheme.php');

		return $migration;
	}

	private function row(string $key): ?Configs
	{
		return Configs::query()->where('key', '=', $key)->first();
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function upProvider(): array
	{
		return [
			'dark mode on' => ['1', 'dark'],
			'dark mode off' => ['0', 'light'],
		];
	}

	#[DataProvider('upProvider')]
	public function testUpCarriesTheSchemeOver(string $old_value, string $new_value): void
	{
		$this->migration()->down();
		Configs::query()->where('key', '=', self::OLD)->update(['value' => $old_value]);

		$this->migration()->up();

		$row = $this->row(self::NEW);
		self::assertNotNull($row);
		self::assertSame($new_value, $row->value);
		self::assertSame('config', $row->cat);
		self::assertSame('light|dark|system', $row->type_range);
		self::assertEquals(0, $row->order);
		self::assertNull($this->row(self::OLD));
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function downProvider(): array
	{
		return [
			'dark' => ['dark', '1'],
			'system' => ['system', '1'],
			'light' => ['light', '0'],
		];
	}

	#[DataProvider('downProvider')]
	public function testDownRestoresTheBoolean(string $new_value, string $old_value): void
	{
		Configs::query()->where('key', '=', self::NEW)->update(['value' => $new_value]);

		$this->migration()->down();

		$row = $this->row(self::OLD);
		self::assertNotNull($row);
		self::assertSame($old_value, $row->value);
		self::assertSame('0|1', $row->type_range);
		self::assertNull($this->row(self::NEW));
	}
}
