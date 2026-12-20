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

namespace Tests\Unit\Actions\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\ExiftoolVersionCheck;
use App\DTO\DiagnosticData;
use App\Enum\MessageType;
use App\Models\Configs;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Exception\RuntimeException;
use Tests\AbstractTestCase;

/**
 * Warning about an exiftool affected by CVE-2026-151084 (ExifTool 13.20 to 13.67).
 */
class ExiftoolVersionCheckTest extends AbstractTestCase
{
	use DatabaseTransactions;

	protected function setUp(): void
	{
		parent::setUp();

		Configs::set('has_exiftool', 1);
		Configs::set('exiftool_path', '');
	}

	protected function tearDown(): void
	{
		\Mockery::close();
		parent::tearDown();
	}

	private function actAs(bool $is_admin): void
	{
		$user = new User();
		$user->may_administrate = $is_admin;
		Auth::shouldReceive('user')->andReturn($user);
	}

	/**
	 * @return DiagnosticData[]
	 */
	private function lines(): array
	{
		$config_manager = resolve(ConfigManager::class);
		$config_manager->invalidateCache();
		$data = [];

		return new ExiftoolVersionCheck($config_manager)->handle($data, fn (array $d): array => $d);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function affectedVersions(): array
	{
		return [
			'first affected' => ['13.20'],
			'Debian trixie' => ['13.25'],
			'last affected' => ['13.67'],
		];
	}

	#[DataProvider('affectedVersions')]
	public function testWarnsWhenAffected(string $version): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: $version . "\n")]);

		$lines = $this->lines();

		self::assertCount(1, $lines);
		self::assertSame(MessageType::WARNING, $lines[0]->type);
		self::assertStringContainsString('exiftool ' . $version . ' ', $lines[0]->message);
		self::assertStringContainsString('CVE-2026-151084', $lines[0]->message);
		self::assertStringContainsString(ExiftoolVersionCheck::ADVISORY, implode(' ', $lines[0]->details));
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function unaffectedVersions(): array
	{
		return [
			'Ubuntu 24.04' => ['12.76'],
			'just before' => ['13.19'],
			'first fixed' => ['13.68'],
			'later' => ['13.69'],
			'next major' => ['14.00'],
		];
	}

	#[DataProvider('unaffectedVersions')]
	public function testNothingWhenNotAffected(string $version): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: $version . "\n")]);

		self::assertSame([], $this->lines());
	}

	public function testRunsTheConfiguredExiftool(): void
	{
		$this->actAs(true);
		Configs::set('exiftool_path', '/opt/exiftool/exiftool');
		Process::fake(['*' => Process::result(output: "13.68\n")]);

		$this->lines();

		Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['/opt/exiftool/exiftool', '-ver']);
	}

	public function testEmptyPathResolvesThroughPath(): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: "13.68\n")]);

		$this->lines();

		Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['exiftool', '-ver']);
	}

	public function testNothingWithoutExiftool(): void
	{
		$this->actAs(true);
		Configs::set('has_exiftool', 0);
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
	}

	public function testNothingForNonAdmin(): void
	{
		$this->actAs(false);
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
	}

	public function testNothingWhenUnauthenticated(): void
	{
		Auth::shouldReceive('user')->andReturn(null);
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
	}

	public function testNothingWhenExiftoolFails(): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: '13.25', errorOutput: 'broken', exitCode: 1)]);

		self::assertSame([], $this->lines());
	}

	public function testNothingWhenOutputIsNotAVersion(): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: "Can't locate Image/ExifTool.pm\n")]);

		self::assertSame([], $this->lines());
	}

	public function testNothingWhenExiftoolCannotRun(): void
	{
		$this->actAs(true);
		Process::fake(fn () => throw new RuntimeException('proc_open is disabled'));

		self::assertSame([], $this->lines());
	}
}
