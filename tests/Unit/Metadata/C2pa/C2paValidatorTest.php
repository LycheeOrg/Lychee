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

namespace Tests\Unit\Metadata\C2pa;

use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Metadata\C2pa\C2paValidator;
use App\Metadata\C2pa\TrustStore;
use App\Models\Configs;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use function Safe\file_get_contents;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\AbstractTestCase;

/**
 * Feature 138, S-138-01 … 09: what `C2paValidator` makes of the answers of
 * `c2patool` (FR-138-03, D8), from outputs recorded on the real tool, and
 * the commands it runs (NFR-138-02, NFR-138-03).
 */
class C2paValidatorTest extends AbstractTestCase
{
	private const FILE = '/srv/uploads/photo.jpg';

	/** @var list<list<string>> the commands run, in order */
	private array $commands = [];
	/** @var array<string,string> config values to restore */
	private array $configs_before = [];

	protected function setUp(): void
	{
		parent::setUp();
		$config_manager = resolve(ConfigManager::class);
		foreach (['c2pa_enabled', 'has_c2patool', 'c2patool_path'] as $key) {
			$this->configs_before[$key] = $config_manager->getValueAsString($key);
		}
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
	}

	protected function tearDown(): void
	{
		// AbstractTestCase does not wrap tests in a DB transaction, so restore explicitly.
		$this->configure($this->configs_before);
		parent::tearDown();
	}

	public function testNoManifest(): void
	{
		$this->fake(fn () => self::error('no-claim'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::NONE, $verdict->state);
		self::assertNull($verdict->failure);
		self::assertNull($verdict->report);
		self::assertNull($verdict->trust_list);
		self::assertCount(1, $this->commands);
	}

	public function testTrustedOnTheOfficialList(): void
	{
		$this->fake(fn () => self::report('trusted'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertSame(C2paTrustList::OFFICIAL, $verdict->trust_list);
		self::assertSame('Trusted', $verdict->report['validation_state'] ?? null);
		self::assertSame('0.27.23', $verdict->validator_version);
		self::assertSame(new TrustStore()->revision(), $verdict->trust_revision);
		// One validation run: a trusted signer needs no second look.
		self::assertCount(1, $this->commands);
	}

	public function testTrustedOnTheLegacyListTakesASecondRun(): void
	{
		$this->fake(fn (bool $is_legacy) => self::report($is_legacy ? 'trusted' : 'valid'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertSame(C2paTrustList::LEGACY, $verdict->trust_list);
		self::assertSame('Trusted', $verdict->report['validation_state'] ?? null);
		self::assertCount(2, $this->commands);
	}

	public function testValidWithAnUnknownSignerTakesTwoRunsAndKeepsTheFirstReport(): void
	{
		$this->fake(fn () => self::report('valid'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::VALID, $verdict->state);
		self::assertNull($verdict->trust_list);
		self::assertSame('Valid', $verdict->report['validation_state'] ?? null);
		self::assertCount(2, $this->commands);
	}

	public function testSecondRunThatFailsKeepsTheFirstVerdict(): void
	{
		$this->fake(fn (bool $is_legacy) => $is_legacy ? Process::result(errorOutput: 'Error: boom', exitCode: 2) : self::report('valid'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::VALID, $verdict->state);
		self::assertNull($verdict->failure);
	}

	public function testInvalidTakesOneRun(): void
	{
		$this->fake(fn () => self::report('invalid'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::INVALID, $verdict->state);
		self::assertNull($verdict->trust_list);
		self::assertCount(1, $this->commands);
	}

	public function testRemoteManifestIsNotFetched(): void
	{
		$this->fake(fn () => self::error('remote'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::REMOTE, $verdict->state);
		self::assertNull($verdict->failure);
		self::assertNull($verdict->report);
	}

	public function testUnsupportedFileType(): void
	{
		$this->fake(fn () => self::error('unsupported'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertNull($verdict->state);
		self::assertSame(C2paFailure::UNSUPPORTED, $verdict->failure);
	}

	/**
	 * @param \Closure():ProcessResult $answer
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('unreadableAnswers')]
	public function testAnythingElseIsUnreadable(\Closure $answer): void
	{
		$this->fake($answer);

		$verdict = $this->validator()->validate(self::FILE);

		self::assertNull($verdict->state);
		self::assertSame(C2paFailure::UNREADABLE, $verdict->failure);
		self::assertNull($verdict->report);
	}

	/**
	 * @return array<string,array{0:\Closure():ProcessResult}>
	 */
	public static function unreadableAnswers(): array
	{
		return [
			'unknown error text' => [fn () => Process::result(errorOutput: 'Error: something new', exitCode: 1)],
			'binary not found' => [fn () => Process::result(errorOutput: 'sh: c2patool: not found', exitCode: 127)],
			'output is not JSON' => [fn () => Process::result(output: 'not json', exitCode: 0)],
			'output is a JSON scalar' => [fn () => Process::result(output: '"Trusted"', exitCode: 0)],
			'no validation state' => [fn () => Process::result(output: '{"manifests":{}}', exitCode: 0)],
			'unknown validation state' => [fn () => Process::result(output: '{"validation_state":"Superb"}', exitCode: 0)],
			'empty output' => [fn () => Process::result(output: '', exitCode: 0)],
		];
	}

	public function testTimeout(): void
	{
		$this->fake(fn () => throw new ProcessTimedOutException(new SymfonyTimedOutException(new SymfonyProcess(['c2patool']), SymfonyTimedOutException::TYPE_GENERAL), Process::result()));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertNull($verdict->state);
		self::assertSame(C2paFailure::TIMEOUT, $verdict->failure);
	}

	public function testAToolThatCannotBeStartedIsAFailure(): void
	{
		// What Symfony Process throws where PHP disables `proc_open`.
		Process::fake(fn () => throw new ProcessLogicException('The Process class relies on proc_open'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertNull($verdict->state);
		self::assertSame(C2paFailure::UNREADABLE, $verdict->failure);
		self::assertNull($verdict->validator_version);
	}

	public function testAListReplacedDuringTheRunIsUsedForAnotherRun(): void
	{
		// D9: the revision stored is the one of the list the verdict was made with.
		// The content may even be the same before and after: another file was there in between.
		$this->trustStoreWithIdentities('a', 'b', 'b', 'b');
		$answers = ['invalid', 'trusted'];
		$this->fake(function () use (&$answers) { return self::report(array_shift($answers)); });

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertSame(new TrustStore()->revision(), $verdict->trust_revision);
		self::assertCount(2, $this->commands);
	}

	public function testAListReplacedAgainLeavesTheRevisionUnknown(): void
	{
		$this->trustStoreWithIdentities('a', 'b', 'b', 'c');
		$this->fake(fn () => self::report('trusted'));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertNull($verdict->trust_revision, 'a re-check takes it');
		self::assertCount(2, $this->commands);
	}

	private function trustStoreWithIdentities(string ...$identities): void
	{
		$this->app->instance(TrustStore::class, new class(array_values($identities)) extends TrustStore {
			/** @param list<string> $identities */
			public function __construct(private array $identities)
			{
			}

			public function anchorsIdentity(): string
			{
				return (string) array_shift($this->identities);
			}
		});
	}

	public function testOversizedReportIsNotKeptButTheStateIs(): void
	{
		$padding = str_repeat('a', C2paValidator::MAX_REPORT_BYTES);
		$this->fake(fn () => Process::result(output: '{"validation_state":"Invalid","padding":"' . $padding . '"}', exitCode: 0));

		$verdict = $this->validator()->validate(self::FILE);

		self::assertSame(C2paState::INVALID, $verdict->state);
		self::assertNull($verdict->report);
	}

	public function testCommandsAreArraysOfKnownPartsOnly(): void
	{
		// NFR-138-03: no shell, and nothing from the file on the command line.
		// NFR-138-02: every run carries the settings that turn network access off.
		$this->fake(fn () => self::report('valid'));
		$trust = new TrustStore();

		$this->validator()->validate(self::FILE);

		self::assertSame([
			['c2patool', '--settings', $trust->settingsPath(), self::FILE, 'trust', '--trust_anchors', $trust->officialAnchorsPath()],
			[
				'c2patool', '--settings', $trust->settingsPath(), self::FILE, 'trust',
				'--trust_anchors', $trust->legacyAnchorsPath(),
				'--allowed_list', $trust->legacyAllowedListPath(),
				'--trust_config', $trust->legacyConfigPath(),
			],
		], $this->commands);
	}

	public function testConfiguredBinaryAndTimeoutAreUsed(): void
	{
		$this->configure(['c2patool_path' => '/opt/c2pa/c2patool']);
		config(['c2pa.validation_timeout' => 7]);
		$timeouts = [];
		Process::fake(function (PendingProcess $process) use (&$timeouts): ProcessResult {
			$timeouts[] = $process->timeout;
			$this->commands[] = (array) $process->command;

			return in_array('--version', (array) $process->command, true) ? Process::result(output: 'c2patool 0.27.23') : self::error('no-claim');
		});

		$this->validator()->validate(self::FILE);

		self::assertSame('/opt/c2pa/c2patool', $this->commands[0][0]);
		self::assertSame([7], array_values(array_unique($timeouts)));
	}

	public function testRelativePathIsRefused(): void
	{
		// A path starting with `-` would be read as an option of the tool.
		$this->fake(fn () => self::report('trusted'));

		$verdict = $this->validator()->validate('-o/tmp/x.jpg');

		self::assertSame(C2paFailure::UNREADABLE, $verdict->failure);
		self::assertSame([], $this->commands);
	}

	public function testAvailability(): void
	{
		self::assertTrue($this->validator()->isAvailable());

		$this->configure(['c2pa_enabled' => '0']);
		self::assertFalse($this->validator()->isAvailable());

		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '0']);
		self::assertFalse($this->validator()->isAvailable());
	}

	public function testVersionIsAskedOnceAndUnknownVersionIsNull(): void
	{
		$version_runs = 0;
		Process::fake(function (PendingProcess $process) use (&$version_runs): ProcessResult {
			if (in_array('--version', (array) $process->command, true)) {
				$version_runs++;

				return Process::result(errorOutput: 'no idea', exitCode: 1);
			}

			return self::error('no-claim');
		});
		$validator = $this->validator();

		self::assertNull($validator->validate(self::FILE)->validator_version);
		$validator->validate(self::FILE);
		self::assertSame(1, $version_runs);
	}

	/**
	 * Fakes `c2patool`: `--version` answers 0.27.23, validation runs are
	 * recorded and answered by the closure, which is told whether the run
	 * is the one against the legacy list.
	 *
	 * @param \Closure(bool):ProcessResult $answer
	 */
	private function fake(\Closure $answer): void
	{
		Process::fake(function (PendingProcess $process) use ($answer): ProcessResult {
			$command = (array) $process->command;
			if (in_array('--version', $command, true)) {
				return Process::result(output: 'c2patool 0.27.23');
			}
			$this->commands[] = $command;

			return $answer(in_array('--allowed_list', $command, true));
		});
	}

	private function validator(): C2paValidator
	{
		return resolve(C2paValidator::class);
	}

	/**
	 * @param array<string,string> $values
	 */
	private function configure(array $values): void
	{
		foreach ($values as $key => $value) {
			Configs::set($key, $value);
		}
		resolve(ConfigManager::class)->invalidateCache();
	}

	private static function report(string $name): ProcessResult
	{
		return Process::result(output: file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.json')), exitCode: 0);
	}

	private static function error(string $name): ProcessResult
	{
		return Process::result(errorOutput: file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.txt')), exitCode: 1);
	}
}
