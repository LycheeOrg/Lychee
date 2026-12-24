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

namespace Tests\Unit\Repositories;

use App\Models\Configs;
use App\Repositories\ConfigManager;
use function Safe\chmod;
use function Safe\file_put_contents;
use function Safe\mkdir;
use function Safe\rmdir;
use function Safe\unlink;
use Tests\AbstractTestCase;

/**
 * Feature 138, FR-138-02: how Lychee finds `c2patool`.
 */
class ConfigManagerC2patoolTest extends AbstractTestCase
{
	private string $bin_dir;
	private string|false $path_before;
	private int $has_before;
	private string $tool_path_before;

	protected function setUp(): void
	{
		parent::setUp();
		$this->bin_dir = sys_get_temp_dir() . '/lychee-c2patool-' . bin2hex(random_bytes(6));
		mkdir($this->bin_dir);
		$this->path_before = getenv('PATH');
		$config_manager = resolve(ConfigManager::class);
		$this->has_before = $config_manager->getValueAsInt('has_c2patool');
		$this->tool_path_before = $config_manager->getValueAsString('c2patool_path');
	}

	protected function tearDown(): void
	{
		putenv($this->path_before === false ? 'PATH' : 'PATH=' . $this->path_before);
		// AbstractTestCase does not wrap tests in a DB transaction, so restore explicitly.
		Configs::set('has_c2patool', $this->has_before);
		Configs::set('c2patool_path', $this->tool_path_before);
		resolve(ConfigManager::class)->invalidateCache();
		if (is_file($this->bin_dir . '/c2patool')) {
			unlink($this->bin_dir . '/c2patool');
		}
		rmdir($this->bin_dir);
		parent::tearDown();
	}

	public function testFoundOnPathIsRemembered(): void
	{
		$this->installFakeTool();
		putenv('PATH=' . $this->bin_dir);
		$config_manager = $this->untested();

		self::assertTrue($config_manager->hasC2patool());
		self::assertSame(1, $this->stored());
	}

	public function testNotFoundIsRemembered(): void
	{
		putenv('PATH=' . $this->bin_dir);
		$config_manager = $this->untested();

		self::assertFalse($config_manager->hasC2patool());
		self::assertSame(0, $this->stored());
	}

	public function testStoredAnswerIsNotTestedAgain(): void
	{
		// The tool is on the path, but the stored answer says it is not.
		$this->installFakeTool();
		putenv('PATH=' . $this->bin_dir);
		Configs::set('has_c2patool', 0);
		$config_manager = resolve(ConfigManager::class);
		$config_manager->invalidateCache();

		self::assertFalse($config_manager->hasC2patool());
	}

	public function testConfiguredPathWinsOverThePath(): void
	{
		// Nothing on the path, an executable at the configured path.
		$this->installFakeTool();
		putenv('PATH=' . sys_get_temp_dir() . '/does-not-exist');
		Configs::set('c2patool_path', $this->bin_dir . '/c2patool');
		$config_manager = $this->untested();

		self::assertTrue($config_manager->hasC2patool());
		self::assertSame($this->bin_dir . '/c2patool', $config_manager->c2patoolBinary());
	}

	public function testConfiguredPathThatIsNotExecutableIsNotFound(): void
	{
		$this->installFakeTool();
		putenv('PATH=' . $this->bin_dir);
		Configs::set('c2patool_path', $this->bin_dir . '/missing');
		$config_manager = $this->untested();

		self::assertFalse($config_manager->hasC2patool());
	}

	public function testBinaryDefaultsToTheBareName(): void
	{
		Configs::set('c2patool_path', '');
		$config_manager = resolve(ConfigManager::class);
		$config_manager->invalidateCache();

		self::assertSame('c2patool', $config_manager->c2patoolBinary());
	}

	private function installFakeTool(): void
	{
		file_put_contents($this->bin_dir . '/c2patool', "#!/bin/sh\necho 'c2patool 0.0.0'\n");
		chmod($this->bin_dir . '/c2patool', 0o755);
	}

	private function untested(): ConfigManager
	{
		Configs::set('has_c2patool', 2);
		$config_manager = resolve(ConfigManager::class);
		$config_manager->invalidateCache();

		return $config_manager;
	}

	private function stored(): int
	{
		return intval(Configs::query()->where('key', '=', 'has_c2patool')->value('value'));
	}
}
