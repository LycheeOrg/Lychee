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

namespace Tests\Unit\Console\Commands;

use App\Metadata\C2pa\TrustStore;
use App\Models\Configs;
use App\Repositories\ConfigManager;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\rmdir;
use function Safe\unlink;
use Tests\AbstractTestCase;

/**
 * Feature 138, FR-138-07 (S-138-17): the refresh of the official C2PA trust
 * lists replaces them only with lists that are what they should be.
 */
class C2paTrustRefreshTest extends AbstractTestCase
{
	private const TRUST_URL = 'https://lists.example/C2PA-TRUST-LIST.pem';
	private const TSA_URL = 'https://lists.example/C2PA-TSA-TRUST-LIST.pem';

	private string $directory;
	private string $refreshed;
	/** @var array<string,string> config values to restore */
	private array $configs_before = [];

	protected function setUp(): void
	{
		parent::setUp();
		$config_manager = resolve(ConfigManager::class);
		foreach (['c2pa_enabled', 'c2pa_trust_refresh_enabled'] as $key) {
			$this->configs_before[$key] = $config_manager->getValueAsString($key);
		}
		$this->directory = sys_get_temp_dir() . '/lychee-c2pa-refresh-' . bin2hex(random_bytes(6));
		$this->refreshed = $this->directory . '/nested/official-anchors.pem';
		config([
			'c2pa.refreshed_anchors_path' => $this->refreshed,
			'c2pa.trust_list_url' => self::TRUST_URL,
			'c2pa.tsa_trust_list_url' => self::TSA_URL,
			'c2pa.refresh_max_bytes' => 100_000,
		]);
	}

	protected function tearDown(): void
	{
		foreach ((array) glob($this->directory . '/nested/*') as $file) {
			unlink((string) $file);
		}
		if (is_dir($this->directory . '/nested')) {
			rmdir($this->directory . '/nested');
			rmdir($this->directory);
		}
		// AbstractTestCase does not wrap tests in a DB transaction, so restore explicitly.
		foreach ($this->configs_before as $key => $value) {
			Configs::set($key, $value);
		}
		resolve(ConfigManager::class)->invalidateCache();
		parent::tearDown();
	}

	public function testRefreshReplacesTheListsAndChangesTheRevision(): void
	{
		$trust = new TrustStore();
		$shipped_revision = $trust->revision();
		Http::fake([
			self::TRUST_URL => Http::response(self::certificates(1)),
			self::TSA_URL => Http::response(self::certificates(2)),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('1 signing and 2 time-stamp certificates')
			->assertExitCode(0);

		self::assertSame($this->refreshed, $trust->officialAnchorsPath());
		self::assertSame(3, substr_count(file_get_contents($this->refreshed), '-----BEGIN CERTIFICATE-----'));
		self::assertNotSame($shipped_revision, $trust->revision());
		self::assertSame([$this->refreshed], glob($this->directory . '/nested/*'), 'no temporary file is left');
		Http::assertSentCount(2);
		Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === self::TRUST_URL);
	}

	public function testHttpErrorLeavesTheListsAlone(): void
	{
		$this->previouslyRefreshed('previous');
		Http::fake([
			self::TRUST_URL => Http::response(self::certificates(1)),
			self::TSA_URL => Http::response('gone', 404),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('HTTP status 404')
			->assertExitCode(1);

		self::assertSame('previous', file_get_contents($this->refreshed));
	}

	public function testNetworkErrorLeavesTheListsAlone(): void
	{
		$this->previouslyRefreshed('previous');
		Http::fake(fn () => throw new ConnectionException('could not resolve host'));

		$this->artisan('lychee:c2pa_trust_refresh')->assertExitCode(1);

		self::assertSame('previous', file_get_contents($this->refreshed));
	}

	public function testListWithoutCertificateIsRefused(): void
	{
		// A page of HTML served with status 200 must never become the trust list.
		Http::fake([
			self::TRUST_URL => Http::response('<html><body>Rate limit exceeded</body></html>'),
			self::TSA_URL => Http::response(self::certificates(1)),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('holds no certificate')
			->assertExitCode(1);

		self::assertFileDoesNotExist($this->refreshed);
	}

	public function testCertificateThatDoesNotParseIsRefused(): void
	{
		$broken = "-----BEGIN CERTIFICATE-----\nbm90IGEgY2VydGlmaWNhdGU=\n-----END CERTIFICATE-----\n";
		Http::fake([
			self::TRUST_URL => Http::response(self::certificates(1) . $broken),
			self::TSA_URL => Http::response(self::certificates(1)),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('does not parse')
			->assertExitCode(1);

		self::assertFileDoesNotExist($this->refreshed);
	}

	/**
	 * A download cut inside its second certificate: the complete one before it does not make it a list.
	 *
	 * @param int $cut where the second certificate ends: characters from its start, or from its end when negative
	 */
	#[\PHPUnit\Framework\Attributes\TestWith([10])]
	#[\PHPUnit\Framework\Attributes\TestWith([80])]
	#[\PHPUnit\Framework\Attributes\TestWith([-8])]
	public function testTruncatedListIsRefused(int $cut): void
	{
		$this->previouslyRefreshed('previous');
		$first = self::certificates(1);
		$second = substr(self::certificates(2), strlen($first));
		Http::fake([
			self::TRUST_URL => Http::response($first . substr($second, 0, $cut)),
			self::TSA_URL => Http::response(self::certificates(1)),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('incomplete certificate')
			->assertExitCode(1);

		self::assertSame('previous', file_get_contents($this->refreshed));
	}

	public function testAListThatCannotBePutInPlaceLeavesNoTemporaryFile(): void
	{
		// A directory where the list goes: the rename fails.
		\Safe\mkdir($this->refreshed, 0o755, true);
		Http::fake(['*' => Http::response(self::certificates(1))]);

		try {
			$this->artisan('lychee:c2pa_trust_refresh')->run();
		} catch (\Throwable) {
			// How the command reports it is not what is tested here.
		}

		$left = glob($this->directory . '/nested/*');
		rmdir($this->refreshed);
		self::assertSame([$this->refreshed], $left);
	}

	public function testOversizedListIsRefused(): void
	{
		config(['c2pa.refresh_max_bytes' => 100]);
		Http::fake([
			self::TRUST_URL => Http::response(self::certificates(1)),
			self::TSA_URL => Http::response(self::certificates(1)),
		]);

		$this->artisan('lychee:c2pa_trust_refresh')
			->expectsOutputToContain('larger than expected')
			->assertExitCode(1);

		self::assertFileDoesNotExist($this->refreshed);
	}

	public function testWeeklyRunFollowsTheTwoSwitches(): void
	{
		Configs::set('c2pa_enabled', '1');
		Configs::set('c2pa_trust_refresh_enabled', '1');
		self::assertTrue($this->isDue());

		Configs::set('c2pa_trust_refresh_enabled', '0');
		self::assertFalse($this->isDue());

		Configs::set('c2pa_trust_refresh_enabled', '1');
		Configs::set('c2pa_enabled', '0');
		self::assertFalse($this->isDue());
	}

	public function testCommandIsScheduledWeekly(): void
	{
		self::assertSame('0 0 * * 0', $this->scheduledEvent()->expression);
	}

	/**
	 * Asks the scheduler as `schedule:run` does: the container hands the
	 * filter of the entry its ConfigManager.
	 */
	private function isDue(): bool
	{
		$this->app->make(ConfigManager::class)->invalidateCache();

		return $this->scheduledEvent()->filtersPass($this->app);
	}

	private function scheduledEvent(): Event
	{
		$events = array_values(array_filter(
			$this->app->make(Schedule::class)->events(),
			fn (Event $event): bool => str_contains((string) $event->command, 'lychee:c2pa_trust_refresh'),
		));
		self::assertCount(1, $events);

		return $events[0];
	}

	/**
	 * The first `$count` certificates of the shipped trust list: real ones, so they parse.
	 */
	private static function certificates(int $count): string
	{
		preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', file_get_contents(resource_path('c2pa/trust/official-anchors.pem')), $matches);

		return implode("\n", array_slice($matches[0], 0, $count)) . "\n";
	}

	private function previouslyRefreshed(string $content): void
	{
		\Safe\mkdir(dirname($this->refreshed), 0o755, true);
		file_put_contents($this->refreshed, $content);
	}
}
