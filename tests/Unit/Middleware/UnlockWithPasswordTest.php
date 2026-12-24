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

namespace Tests\Unit\Middleware;

use App\Actions\Album\Unlock;
use App\Exceptions\UnauthorizedException;
use App\Factories\AlbumFactory;
use App\Http\Middleware\UnlockWithPassword;
use App\Models\Album;
use App\Repositories\ConfigManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

class UnlockWithPasswordTest extends AbstractTestCase
{
	private const THROTTLE_KEY = 'unlock_with_password:127.0.0.1|abc123456789012345678901';

	public function testPassesThroughWhenAlbumIdIsNull(): void
	{
		$request = $this->mock(Request::class, function (MockInterface $mock): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn(null);
		});
		$factory = \Mockery::mock(AlbumFactory::class);
		$unlock = \Mockery::mock(Unlock::class);

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function passthroughAlbumIdsProvider(): array
	{
		return [
			'all' => ['all'],
			'favourites' => ['favourites'],
			'smart album' => ['unsorted'],
		];
	}

	#[DataProvider('passthroughAlbumIdsProvider')]
	public function testPassesThroughForSpecialAlbumIds(string $album_id): void
	{
		$request = $this->mock(Request::class, function (MockInterface $mock) use ($album_id): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn($album_id);
		});
		$factory = \Mockery::mock(AlbumFactory::class);
		$unlock = \Mockery::mock(Unlock::class);

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
	}

	public function testPassesThroughWhenNoPasswordProvided(): void
	{
		$request = $this->mock(Request::class, function (MockInterface $mock): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn('abc123456789012345678901');
			$mock->shouldReceive('filled')->once()->with('password')->andReturn(false);
		});
		$factory = \Mockery::mock(AlbumFactory::class);
		$unlock = \Mockery::mock(Unlock::class);

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
	}

	public function testPassesThroughWhenUrlParamUnlockDisabled(): void
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->once()->with('unlock_password_photos_with_url_param')->andReturn(false);

		$request = $this->mock(Request::class, function (MockInterface $mock) use ($config_manager): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn('abc123456789012345678901');
			$mock->shouldReceive('filled')->once()->with('password')->andReturn(true);
			$mock->shouldReceive('configs')->once()->andReturn($config_manager);
		});
		$factory = \Mockery::mock(AlbumFactory::class);
		$unlock = \Mockery::mock(Unlock::class);

		Log::shouldReceive('warning')->once()->with(\Mockery::type('string'));

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
	}

	public function testAttemptsUnlockOnSuccess(): void
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->once()->with('unlock_password_photos_with_url_param')->andReturn(true);

		$album = \Mockery::mock(Album::class);

		$request = $this->mock(Request::class, function (MockInterface $mock) use ($config_manager): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn('abc123456789012345678901');
			$mock->shouldReceive('filled')->once()->with('password')->andReturn(true);
			$mock->shouldReceive('configs')->once()->andReturn($config_manager);
			$mock->shouldReceive('ip')->andReturn('127.0.0.1');
			$mock->shouldReceive('offsetGet')->once()->with('password')->andReturn('my-password');
		});

		$factory = \Mockery::mock(AlbumFactory::class);
		$factory->shouldReceive('findBaseAlbumOrFail')->once()->with('abc123456789012345678901')->andReturn($album);

		$unlock = \Mockery::mock(Unlock::class);
		$unlock->shouldReceive('do')->once()->with($album, 'my-password');

		RateLimiter::increment(self::THROTTLE_KEY, UnlockWithPassword::DECAY_SECONDS);

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
		self::assertEquals(0, RateLimiter::attempts(self::THROTTLE_KEY), 'A successful unlock clears the counter.');
	}

	public function testFailsSilentlyWhenAlbumNotFound(): void
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->once()->with('unlock_password_photos_with_url_param')->andReturn(true);

		$request = $this->mock(Request::class, function (MockInterface $mock) use ($config_manager): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn('abc123456789012345678901');
			$mock->shouldReceive('filled')->once()->with('password')->andReturn(true);
			$mock->shouldReceive('configs')->once()->andReturn($config_manager);
		});

		$factory = \Mockery::mock(AlbumFactory::class);
		$factory->shouldReceive('findBaseAlbumOrFail')->once()->with('abc123456789012345678901')->andThrow(new \Exception('not found'));

		$unlock = \Mockery::mock(Unlock::class);
		$unlock->shouldNotReceive('do');

		$middleware = new UnlockWithPassword($factory, $unlock);
		self::assertEquals(1, $middleware->handle($request, fn (): int => 1));
		self::assertEquals(0, RateLimiter::attempts(self::THROTTLE_KEY), 'Unknown albums must not create limiter entries.');
	}

	public function testCountsFailedUnlockAttempt(): void
	{
		$album = \Mockery::mock(Album::class);
		$unlock = \Mockery::mock(Unlock::class);
		$unlock->shouldReceive('do')->once()->with($album, 'wrong-password')->andThrow(new UnauthorizedException('Password is invalid'));

		$middleware = new UnlockWithPassword($this->mockFactoryReturning($album), $unlock);
		self::assertEquals(1, $middleware->handle($this->mockPasswordRequest(), fn (): int => 1));
		self::assertEquals(1, RateLimiter::attempts(self::THROTTLE_KEY));
	}

	public function testSkipsUnlockOnceLimitIsReached(): void
	{
		for ($i = 0; $i < UnlockWithPassword::MAX_ATTEMPTS; $i++) {
			RateLimiter::increment(self::THROTTLE_KEY, UnlockWithPassword::DECAY_SECONDS);
		}

		$album = \Mockery::mock(Album::class);
		$unlock = \Mockery::mock(Unlock::class);
		$unlock->shouldNotReceive('do');

		Log::shouldReceive('warning')->once()->with(\Mockery::type('string'), \Mockery::type('array'));

		$middleware = new UnlockWithPassword($this->mockFactoryReturning($album), $unlock);
		self::assertEquals(1, $middleware->handle($this->mockPasswordRequest(read_password: false), fn (): int => 1));
	}

	public function testAllowsUnlockAgainAfterDecayWindow(): void
	{
		for ($i = 0; $i < UnlockWithPassword::MAX_ATTEMPTS; $i++) {
			RateLimiter::increment(self::THROTTLE_KEY, UnlockWithPassword::DECAY_SECONDS);
		}

		$this->travel(UnlockWithPassword::DECAY_SECONDS + 1)->seconds();

		$album = \Mockery::mock(Album::class);
		$unlock = \Mockery::mock(Unlock::class);
		$unlock->shouldReceive('do')->once()->with($album, 'wrong-password')->andThrow(new UnauthorizedException('Password is invalid'));

		$middleware = new UnlockWithPassword($this->mockFactoryReturning($album), $unlock);
		self::assertEquals(1, $middleware->handle($this->mockPasswordRequest(), fn (): int => 1));
		self::assertEquals(1, RateLimiter::attempts(self::THROTTLE_KEY));
	}

	private function mockPasswordRequest(bool $read_password = true): Request
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->once()->with('unlock_password_photos_with_url_param')->andReturn(true);

		return $this->mock(Request::class, function (MockInterface $mock) use ($config_manager, $read_password): void {
			$mock->shouldReceive('route')->once()->with('albumId')->andReturn('abc123456789012345678901');
			$mock->shouldReceive('filled')->once()->with('password')->andReturn(true);
			$mock->shouldReceive('configs')->once()->andReturn($config_manager);
			$mock->shouldReceive('ip')->andReturn('127.0.0.1');
			if ($read_password) {
				$mock->shouldReceive('offsetGet')->once()->with('password')->andReturn('wrong-password');
			}
		});
	}

	private function mockFactoryReturning(Album $album): AlbumFactory
	{
		$factory = \Mockery::mock(AlbumFactory::class);
		$factory->shouldReceive('findBaseAlbumOrFail')->once()->with('abc123456789012345678901')->andReturn($album);

		return $factory;
	}
}
