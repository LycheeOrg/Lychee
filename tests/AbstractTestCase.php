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

namespace Tests;

use App\Models\Photo;
use App\Repositories\ConfigManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Testing\TestResponse;
use Mockery\LegacyMockInterface;
use function Safe\copy;
use Safe\Exceptions\InfoException;
use function Safe\json_decode;
use function Safe\set_time_limit;
use function Safe\tempnam;
use Tests\Constants\TestConstants;
use Tests\Support\SharedFixtures;
use Tests\Traits\CatchFailures;

abstract class AbstractTestCase extends BaseTestCase
{
	use CreatesApplication;
	use CatchFailures;

	/**
	 * Maximum execution time (in seconds) granted to each test.
	 */
	public const TEST_TIME_LIMIT = 7200;

	/**
	 * Console commands and actions under test call `set_time_limit()`
	 * (e.g. 600s by default for the image processing commands).
	 * As they run inside the PHPUnit process, that limit would otherwise
	 * leak into the rest of the suite and abort an unrelated later test.
	 * We restart the clock before booting the application for every test.
	 */
	protected function setUp(): void
	{
		try {
			set_time_limit(self::TEST_TIME_LIMIT);
		} catch (InfoException) {
			// Silently do nothing, if `set_time_limit` is denied (e.g. Xdebug reports false while still applying it).
		}

		parent::setUp();
	}

	/**
	 * Whether this class runs on the shared fixtures, built once per PHPUnit process
	 * (Feature 120, ADR-120-02). Feature_v2's `BaseApiWithDataTest` says yes.
	 */
	protected static function sharesFixtures(): bool
	{
		return false;
	}

	/**
	 * Creates the shared fixtures and returns them by name. Only called when {@see sharesFixtures()} is true.
	 *
	 * @return array<string,mixed>
	 */
	protected static function buildSharedFixtures(): array
	{
		throw new \LogicException(static::class . ' shares fixtures but does not build them.');
	}

	/**
	 * Laravel begins the test's transaction in `setUpTraits()`. The shared fixtures are committed, so they are
	 * built (or checked and rebuilt) before that for a sharing class, and released for every other class.
	 *
	 * @return array<class-string,class-string>
	 */
	protected function setUpTraits()
	{
		if (static::sharesFixtures()) {
			$key = (new \ReflectionMethod(static::class, 'buildSharedFixtures'))->getDeclaringClass()->getName();
			SharedFixtures::ensure($key, static::buildSharedFixtures(...), static::class . '::' . $this->name());
		} else {
			SharedFixtures::release();
		}

		return parent::setUpTraits();
	}

	/**
	 * Laravel v13.43.0 disconnects every database connection on teardown,
	 * which calls `getConnections()` on the `DB` facade mock created by
	 * `DB::shouldReceive()` and makes the test fail.
	 * Mirrors the upstream guard from laravel/framework#62600.
	 *
	 * TODO: Remove this override once laravel/framework ships #62600.
	 */
	protected function disconnectDatabaseConnections(): void
	{
		if ($this->app->resolved('db') && $this->app->make('db') instanceof LegacyMockInterface) {
			return;
		}

		parent::disconnectDatabaseConnections();
	}

	/**
	 * Visit the given URI with a GET request.
	 *
	 * Inspired by
	 * {@link \Illuminate\Foundation\Testing\Concerns\MakesHttpRequests::get()}
	 * but transmits additional parameters in the query string.
	 *
	 * @param string $uri
	 * @param array  $queryParameters
	 * @param array  $headers
	 *
	 * @return TestResponse<\Illuminate\Http\JsonResponse>
	 */
	public function getWithParameters(string $uri, array $queryParameters = [], array $headers = []): TestResponse
	{
		$server = $this->transformHeadersToServerVars($headers);
		$cookies = $this->prepareCookiesForRequest();

		return $this->call('GET', $uri, $queryParameters, $cookies, [], $server);
	}

	/**
	 * Converts the JSON content of the response into a PHP standard object.
	 *
	 * @param TestResponse<\Illuminate\Http\JsonResponse> $response
	 *
	 * @return object
	 */
	protected static function convertJsonToObject(TestResponse $response): object
	{
		$content = $response->getContent();
		self::assertNotFalse($content);

		return json_decode($content);
	}

	/**
	 * Creates a new "uploaded" file from one of the sample files.
	 *
	 * This method creates a copy of the sample file with a random file name
	 * and without any extension in the system's temporary directory.
	 * This mimics the exact behaviour of a true upload.
	 * In particular, the missing file extension is important as we don't
	 * have this for true uploads either, and without a file extension
	 * the MIME detector cannot rely on that.
	 *
	 * @param string $sampleFilePath the relative path to the sample file;
	 *                               use one of the `SAMPLE_FILE_...`-constants
	 *
	 * @return UploadedFile
	 */
	protected static function createUploadedFile(string $sampleFilePath): UploadedFile
	{
		$tmpFilename = tempnam(sys_get_temp_dir(), 'lychee');
		copy(base_path($sampleFilePath), $tmpFilename);

		return new UploadedFile(
			$tmpFilename,
			pathinfo($sampleFilePath, PATHINFO_BASENAME),
			TestConstants::SAMPLE_FILES_2_MIME[$sampleFilePath],
			UPLOAD_ERR_OK,
			true
		);
	}

	protected static function importPath(string $path = ''): string
	{
		return public_path(TestConstants::PATH_IMPORT_DIR . $path);
	}

	/**
	 * @return BaseCollection<int,string> the IDs of recently added photos
	 */
	protected static function getRecentPhotoIDs(): BaseCollection
	{
		$config_manager = resolve(ConfigManager::class);
		$strRecent = Carbon::now()
			->subDays($config_manager->getValueAsInt('recent_age'))
			->setTimezone('UTC')
			->format('Y-m-d H:i:s');
		$recentFilter = function (Builder $query) use ($strRecent): void {
			$query->where('created_at', '>=', $strRecent);
		};

		return Photo::query()->select('id')->where($recentFilter)->pluck('id');
	}

	/**
	 * Because we are now using hard coded urls for the images size_variants instead of relative.
	 * We need to drop that prefix in order to access them from public_path().
	 *
	 * @param string $url
	 *
	 * @return string prefix removed
	 */
	protected function dropUrlPrefix(string $url): string
	{
		return str_replace(config('app.url'), '', $url);
	}
}
