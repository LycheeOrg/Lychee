<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Providers;

use App\Assets\ArrayToTextTable;
use App\Assets\Helpers;
use App\Assets\SizeVariantGroupedWithRandomSuffixNamingStrategy;
use App\Contracts\Models\AbstractSizeVariantNamingStrategy;
use App\Contracts\Models\SizeVariantFactory;
use App\Exceptions\Internal\LycheeLogicException;
use App\Factories\AlbumFactory;
use App\Factories\OmnipayFactory;
use App\Http\Middleware\LoginWithMagicLink;
use App\Image\SizeVariantDefaultFactory;
use App\Image\StreamStatFilter;
use App\Metadata\Json\UpdateRequest;
use App\Metadata\Versions\FileVersion;
use App\Metadata\Versions\GitHubVersion;
use App\Metadata\Versions\InstalledVersion;
use App\Models\Configs;
use App\Policies\AlbumQueryPolicy;
use App\Policies\PhotoQueryPolicy;
use App\Policies\SettingsPolicy;
use App\Repositories\ConfigManager;
use App\Services\Cache\TransactionSafeDatabaseStore;
use App\Services\MoneyService;
use App\Services\OwnedPhotoCheck;
use App\Services\Telemetry\TraceService;
use App\Services\ThumbProtection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Facades\Octane;
use LycheeVerify\Contract\VerifyFactory;
use LycheeVerify\Contract\VerifyInterface;
use LycheeVerify\DefaultVerifyFactory;
use LycheeVerify\Verify;
use Opcodes\LogViewer\Facades\LogViewer;
use Safe\Exceptions\StreamException;
use function Safe\stream_filter_register;

class AppServiceProvider extends ServiceProvider
{
	/**
	 * Defines which queries to ignore when doing explain.
	 *
	 * @var string[]
	 */
	private array $ignore_log_SQL =
		[
			'information_schema', // Not interesting
			'migrations',

			// We do not want infinite loops
			'EXPLAIN',

			// Way too noisy
			'configs',
		];

	/** @var array<class-string,class-string> */
	public array $singletons =
		[
			Helpers::class => Helpers::class,
			OmnipayFactory::class => OmnipayFactory::class,
			AlbumQueryPolicy::class => AlbumQueryPolicy::class,
			PhotoQueryPolicy::class => PhotoQueryPolicy::class,

			// Versioning
			InstalledVersion::class => InstalledVersion::class,
			GitHubVersion::class => GitHubVersion::class,
			FileVersion::class => FileVersion::class,

			// Json requests.
			UpdateRequest::class => UpdateRequest::class,

			// JsonParsers

			TraceService::class => TraceService::class,
		];

	/**
	 * Bootstrap any application services.
	 *
	 * @return void
	 */
	public function boot()
	{
		$this->registerMacros();
		$this->registerDatabaseOptions();
		$this->registerLoggerAccess();
		$this->registerHttpAndResponseConfiguration();
		$this->registerStreamFilters();
		$this->registerOctaneSettings();
		$this->registerThrottleQueues();
		$this->registerDatabaseCacheStore();
	}

	/**
	 * Register the macros that are used for the requests.
	 */
	private function registerMacros(): void
	{
		Request::macro('verify', function (): VerifyInterface {
			if (config('features.populate-request-macros', false) === true) {
				return resolve(Verify::class);
			}

			if (!$this->attributes->has('verify')) {
				throw new LycheeLogicException('request attribute "verify" is not set.');
			}

			$verify = $this->attributes->get('verify');

			if ($verify instanceof VerifyInterface) {
				return $verify;
			}

			throw new LycheeLogicException('request attribute "verify" is set but not an instance of VerifyInterface.');
		});

		Request::macro('configs', function (): ConfigManager {
			if (config('features.populate-request-macros', false) === true) {
				return resolve(ConfigManager::class);
			}

			if (!$this->attributes->has('configs')) {
				throw new LycheeLogicException('request attribute "configs" is not set.');
			}

			$configs = $this->attributes->get('configs');

			if ($configs instanceof ConfigManager) {
				return $configs;
			}

			throw new LycheeLogicException('request attribute "configs" is set but not an instance of ConfigManager.');
		});
	}

	/**
	 * Register any application services.
	 *
	 * @return void
	 */
	public function register()
	{
		$this->app->bind('Helpers', fn () => resolve(Helpers::class));

		$this->app->bind(
			AbstractSizeVariantNamingStrategy::class,
			SizeVariantGroupedWithRandomSuffixNamingStrategy::class
		);

		$this->app->bind(
			SizeVariantFactory::class,
			SizeVariantDefaultFactory::class
		);

		// One Verify per request, like ConfigManager below: whoever resolves it
		// first (a controller's constructor dependencies, built before the
		// route middleware, or ResolveVerify) builds it, and the rest of the
		// request shares it. Octane and queue workers flush it after each
		// operation. The interface is an alias, so the Verify instance tests
		// register (RequireSE) is what every lookup returns.
		$this->app->scoped(Verify::class);
		$this->app->alias(Verify::class, VerifyInterface::class);

		$this->app->bind(
			VerifyFactory::class,
			DefaultVerifyFactory::class
		);

		// One instance per request: controllers are built (with their
		// constructor dependencies) before the route middleware run, so
		// ResolveConfigs must load the very instance those dependencies
		// already hold.
		$this->app->scoped(ConfigManager::class);
		// They hold the ConfigManager, so they share its lifetime.
		$this->app->scoped(AlbumFactory::class);
		$this->app->scoped(MoneyService::class);
		$this->app->scoped(OwnedPhotoCheck::class);
		// Per-request decisions on album covers (Feature 121, FR-121-08 C2).
		$this->app->scoped(ThumbProtection::class);
	}

	/**
	 * Register database configuration.
	 */
	private function registerDatabaseOptions(): void
	{
		// Prohibits: db:wipe, migrate:fresh, migrate:refresh, and migrate:reset
		DB::prohibitDestructiveCommands(config('app.env', 'production') !== 'dev');
		if (config('database.db_log_sql', false) === true) {
			// @codeCoverageIgnoreStart
			// Log queries when they start
			DB::beforeExecuting(fn ($sql, $bindings, $connection) => $this->logSQLStart($sql, $bindings, $connection));

			// Log queries as they execute (for successful queries)
			DB::listen(fn (QueryExecuted $q): null => $this->logSQL($q));

			// Register shutdown function to catch queries that timeout
			// This logs queries that were running when PHP times out
			register_shutdown_function(function (): void {
				$error = error_get_last();
				if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) {
					// Check if it's a timeout error
					if (str_contains($error['message'], 'Maximum execution time') || str_contains($error['message'], 'timeout')) {
						Log::error('🔥 PHP TIMEOUT DETECTED', [
							'error' => $error['message'],
							'file' => $error['file'],
							'line' => $error['line'],
							// Feature 130, NFR-130-02: never log a magic link token.
							'url' => request()->fullUrlWithoutQuery([LoginWithMagicLink::QUERY_PARAMETER]),
							'method' => request()->method() ?? 'N/A',
						]);
					}
				}
			});
			// @codeCoverageIgnoreEnd
		}

		/**
		 * We enforce strict mode
		 * this has the following effect:
		 * - lazy loading is disabled
		 * - non-fillable attributes on creation of model are not discarded but throw an error
		 * - prevents accessing missing attributes.
		 */
		Model::shouldBeStrict();
	}

	/**
	 * Set up the callable for accessing LogViewer.
	 */
	private function registerLoggerAccess(): void
	{
		/**
		 * Set up the Authorization layer for accessing Logs in LogViewer.
		 */
		LogViewer::auth(function ($request): bool {
			// Allow to bypass when debug is ON and when env is dev
			// At this point, it is no longer our fault if the Lychee admin have their logs publically accessible.
			if (config('app.debug', false) === true && config('app.env', 'production') === 'dev') {
				// @codeCoverageIgnoreStart
				return true;
				// @codeCoverageIgnoreEnd
			}

			// return true to allow viewing the Log Viewer.
			return !Auth::guest() && Gate::check(SettingsPolicy::CAN_SEE_LOGS, Configs::class);
		});
	}

	/**
	 * @param array<int|string,mixed> $bindings
	 *
	 * @codeCoverageIgnore
	 */
	private function logSQLStart(string $sql, array $bindings, Connection $connection): void
	{
		$uri = request()?->getRequestUri() ?? '';
		// Quick exit
		if (
			Str::contains($uri, 'logs', true) ||
			Str::contains($sql, $this->ignore_log_SQL)
		) {
			return;
		}

		// Get the call stack to find where the query originated
		$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15);
		$caller = null;

		// Skip framework internals and find the first app file
		foreach ($trace as $frame) {
			if (isset($frame['file']) &&
				!Str::contains($frame['file'], 'vendor/') &&
				!Str::contains($frame['file'], 'AppServiceProvider.php')) {
				$caller = [
					'file' => str_replace(base_path() . '/', '', $frame['file']),
					'line' => $frame['line'] ?? 0,
				];
				break;
			}
		}

		// Get message with binding
		$msg = 'START: ' . $sql . ' [' . implode(', ', $bindings) . ']';

		$context = [
			'connection' => $connection->getDriverName(),
			// Feature 130, NFR-130-02: never log a magic link token.
			'url' => request()->fullUrlWithoutQuery([LoginWithMagicLink::QUERY_PARAMETER]),
		];

		if ($caller !== null) {
			$context['origin'] = $caller['file'] . ':' . $caller['line'];
		}

		Log::debug($msg, $context);
	}

	/**
	 * @codeCoverageIgnore
	 */
	private function logSQL(QueryExecuted $query): void
	{
		// Quick exit
		if (
			Str::contains(request()->getRequestUri(), 'logs', true) ||
			Str::contains($query->sql, $this->ignore_log_SQL)
		) {
			return;
		}

		// if the query is not slow enough, we do not log it. Default is 100ms.
		if ($query->time < config('database.log_sql_min_time', 100)) {
			return;
		}

		// Get message with binding outside.
		$msg = '(' . $query->time . 'ms) ' . $query->sql . ' [' . implode(', ', $query->bindings) . ']';

		// For pgsql and sqlite we log the query and exit early
		if (config('database.default', 'mysql') !== 'mysql' ||
			config('database.explain', false) === false ||
			!Str::contains($query->sql, 'select')
		) {
			Log::warning($msg);

			return;
		}
		// For mysql we perform an explain as this is usually the one being slower...
		$bindings = collect($query->bindings)->map(fn ($q) => match (gettype($q)) {
			'NULL' => "''",
			'string' => "'{$q}'",
			'boolean' => $q ? '1' : '0',
			default => $q,
		})->all();

		$sql_with_bindings = Str::replaceArray('?', $bindings, $query->sql);

		$explain = DB::select('EXPLAIN ' . $query->sql, $query->bindings);
		$renderer = new ArrayToTextTable();
		$renderer->setIgnoredKeys(['possible_keys', 'key_len', 'ref']);

		$msg .= PHP_EOL;
		$msg .= Str::repeat('-', 20) . PHP_EOL;
		$msg .= $sql_with_bindings . PHP_EOL;
		$msg .= $renderer->getTable($explain);
		Log::warning($msg);
	}

	/**
	 * We do not want the JSON to be wrapped and we enfore https if configured so.
	 */
	private function registerHttpAndResponseConfiguration(): void
	{
		/**
		 * By default resources are wrapping results in a 'data' attribute.
		 * We disable that.
		 */
		JsonResource::withoutWrapping();

		/**
		 * We force URL to HTTPS if requested in .env via APP_FORCE_HTTPS.
		 */
		if (config('features.force_https') === true) {
			// @codeCoverageIgnoreStart
			URL::forceScheme('https');
			// @codeCoverageIgnoreEnd
		}
	}

	/**
	 * Used to figure out the hash value of a photo for example...
	 */
	private function registerStreamFilters(): void
	{
		try {
			stream_filter_register(
				StreamStatFilter::REGISTERED_NAME,
				StreamStatFilter::class
			);
		} catch (StreamException) {
			// We ignore any error here, because Laravel calls the `boot`
			// method several times and any subsequent attempt to register a
			// filter for the same name anew will fail.
		}
	}

	private function registerOctaneSettings(): void
	{
		// Force flush logs after each request in Octane
		if (app()->bound('octane') === false) {
			Log::info('Octane is not bound, skipping Octane specific settings.');

			return;
		}

		// Reset DB connections after each request to prevent timeouts
		Octane::tick('octane-db-ping', fn () => $this->pingDatabaseConnections())
			->seconds(30);

		// Clean up after each request
		Octane::tick('flush-memory', fn () => $this->flushMemory())
			->seconds(100);

		Event::listen(RequestTerminated::class, function (): void {
			// Flush all log handlers
			foreach (Log::getHandlers() as $handler) {
				$handler->close();
			}
		});
	}

	protected function pingDatabaseConnections(): void
	{
		$connections = config('database.connections');

		foreach (array_keys($connections) as $name) {
			try {
				DB::connection($name)->getPdo();
			} catch (\Exception) {
				DB::purge($name);
				DB::reconnect($name);
			}
		}
	}

	protected function flushMemory(): void
	{
		if (gc_enabled()) {
			gc_collect_cycles();
		}
	}

	private function registerThrottleQueues(): void
	{
		RateLimiter::for('geo-queue', fn ($job) => Limit::perSecond(config('features.location_decoding_requests_per_second', 1)));
	}

	/**
	 * The `database` cache driver, built like Laravel's own but with
	 * {@see TransactionSafeDatabaseStore}: its locks can be taken inside an open
	 * transaction on PostgreSQL (ADR-090-01).
	 */
	private function registerDatabaseCacheStore(): void
	{
		Cache::extend('database', function (Application $app, array $config): Repository {
			$store = new TransactionSafeDatabaseStore(
				$app['db']->connection($config['connection'] ?? null),
				$config['table'],
				$config['prefix'] ?? $app['config']['cache.prefix'],
				$config['lock_table'] ?? 'cache_locks',
				$config['lock_lottery'] ?? [2, 100],
				$config['lock_timeout'] ?? 86400,
				$app['config']['cache.serializable_classes'] ?? null,
			);
			$store->setLockConnection($app['db']->connection($config['lock_connection'] ?? $config['connection'] ?? null));

			return Cache::repository($store, $config);
		});
	}
}
