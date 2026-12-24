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

use App\Actions\Diagnostics\Pipes\Checks\C2patoolCheck;
use App\DTO\DiagnosticData;
use App\Enum\MessageType;
use App\Models\Configs;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;
use Tests\AbstractTestCase;

/**
 * Feature 138, FR-138-17 (S-138-21): Diagnostics tells an administrator
 * whether Content Credentials are validated, and with which tool.
 */
class C2patoolCheckTest extends AbstractTestCase
{
	use DatabaseTransactions;

	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('c2pa_enabled', 1);
		Configs::set('has_c2patool', 1);
		Configs::set('c2patool_path', '');
	}

	protected function tearDown(): void
	{
		\Mockery::close();
		parent::tearDown();
	}

	public function testWarnsWhenOnAndTheToolIsMissing(): void
	{
		$this->actAs(true);
		Configs::set('has_c2patool', 0);
		Process::fake();

		$lines = $this->lines();

		self::assertCount(1, $lines);
		self::assertSame(MessageType::WARNING, $lines[0]->type);
		self::assertStringContainsString('c2patool was not found', $lines[0]->message);
		self::assertStringContainsString('Content Credentials are not validated', $lines[0]->message);
		Process::assertNothingRan();
	}

	public function testWarningNamesTheConfiguredReleasesPage(): void
	{
		// A network that cannot reach GitHub points to its own mirror.
		$this->actAs(true);
		Configs::set('has_c2patool', 0);
		config(['c2pa.c2patool_releases_url' => 'https://mirror.example.test/c2patool']);
		Process::fake();

		$lines = $this->lines();

		self::assertCount(1, $lines);
		$details = implode("\n", $lines[0]->details);
		self::assertStringContainsString('Install c2patool (https://mirror.example.test/c2patool)', $details);
		self::assertStringNotContainsString('github.com', $details);
		// The answer of the detection is remembered: both ways need it reset.
		self::assertStringContainsString('or give its path in `c2patool_path`, then set `has_c2patool` back to 2', $details);
	}

	public function testTellsTheVersionWhenTheToolIsThere(): void
	{
		$this->actAs(true);
		Process::fake(['*' => Process::result(output: "c2patool 0.27.23\n")]);

		$lines = $this->lines();

		self::assertCount(1, $lines);
		self::assertSame(MessageType::INFO, $lines[0]->type);
		self::assertStringContainsString('c2patool 0.27.23', $lines[0]->message);
	}

	public function testWarnsWhenTheToolDoesNotAnswer(): void
	{
		// `has_c2patool` remembers an answer that may no longer hold.
		$this->actAs(true);
		Process::fake(['*' => Process::result(errorOutput: 'not found', exitCode: 127)]);

		$lines = $this->lines();

		self::assertCount(1, $lines);
		self::assertSame(MessageType::WARNING, $lines[0]->type);
		self::assertStringContainsString('did not tell its version', $lines[0]->message);
	}

	public function testSaysNothingWhileTheSettingIsOff(): void
	{
		$this->actAs(true);
		Configs::set('c2pa_enabled', 0);
		Configs::set('has_c2patool', 0);
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
	}

	public function testSaysNothingBeforeItsSettingsExist(): void
	{
		// An upgrade whose migrations are pending: reading the setting would throw and hide every other line.
		$this->actAs(true);
		DB::table('configs')->where('key', '=', 'c2pa_enabled')->delete();
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
	}

	public function testWarnsWhenPhpCannotStartTheTool(): void
	{
		$this->actAs(true);
		Process::fake(fn () => throw new ProcessLogicException('The Process class relies on proc_open'));

		$lines = $this->lines();

		self::assertCount(1, $lines);
		self::assertSame(MessageType::WARNING, $lines[0]->type);
		self::assertStringContainsString('did not tell its version', $lines[0]->message);
	}

	public function testSaysNothingToOthersThanAdministrators(): void
	{
		// The list of diagnostics errors is public: it must not describe the server's tools.
		$this->actAs(false);
		Configs::set('has_c2patool', 0);
		Process::fake();

		self::assertSame([], $this->lines());
		Process::assertNothingRan();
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
		resolve(ConfigManager::class)->invalidateCache();
		$data = [];

		return resolve(C2patoolCheck::class)->handle($data, fn (array $d): array => $d);
	}
}
