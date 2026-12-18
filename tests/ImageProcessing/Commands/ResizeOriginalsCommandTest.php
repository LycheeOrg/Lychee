<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\ImageProcessing\Commands;

use App\Actions\Photo\ResizeOriginal\ResizeSkips;
use App\Enum\SizeVariantType;
use App\Jobs\ResizeOriginalJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Models\SizeVariant;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 126 (FR-126-09, FR-126-12, FR-126-14; S-126-13, S-126-17, S-126-21, S-126-25, S-126-28):
 * `lychee:resize-originals` queues or lists the existing originals above the
 * limits. Fixture originals are 4320 × 2880, below the 7000 px limit used here.
 */
class ResizeOriginalsCommandTest extends BaseApiWithDataTest
{
	use RequireSE;

	private const COMMAND = 'lychee:resize-originals';

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		Config::set('features.v8', true);
		Configs::set('auto_resize_original_enabled', true);
		Configs::set('auto_resize_original_existing_enabled', true);
		Configs::set('auto_resize_original_max_long_edge', 7000);
		Configs::set('auto_resize_original_max_short_edge', 0);
		Bus::fake([ResizeOriginalJob::class]);
	}

	protected function tearDown(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Configs::set('auto_resize_original_existing_enabled', false);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		$this->resetSe();
		parent::tearDown();
	}

	private function oversizedPhoto(): Photo
	{
		$photo = Photo::factory()->owned_by($this->admin)->create(['mime_type' => 'image/jpeg']);
		SizeVariant::query()
			->where('photo_id', '=', $photo->id)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			->update(['width' => 8000, 'height' => 6000]);

		return $photo;
	}

	public function testQueuesUpToTheLimit(): void
	{
		$this->oversizedPhoto();
		$this->oversizedPhoto();

		$this->artisan(self::COMMAND, ['limit' => 1])
			->expectsOutputToContain('1 original(s) queued for resizing.')
			->assertExitCode(0);

		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
	}

	public function testDryRunListsWithoutQueueing(): void
	{
		$photo = $this->oversizedPhoto();

		$this->artisan(self::COMMAND, ['--dry-run' => true])
			->expectsOutputToContain($photo->id . ': 8000 × 6000 → 7000 × 5250')
			->expectsOutputToContain('1 original(s) would be resized.')
			->assertExitCode(0);

		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function invalidLimitProvider(): array
	{
		return [
			'zero' => ['0'],
			'negative' => ['-1'],
			'not a number' => ['all'],
		];
	}

	#[DataProvider('invalidLimitProvider')]
	public function testLimitBelowOneIsRefused(string $limit): void
	{
		$this->oversizedPhoto();

		$this->artisan(self::COMMAND, ['limit' => $limit])
			->expectsOutputToContain('The limit must be a positive integer.')
			->assertExitCode(1);

		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}

	public function testDispatchErrorIsReportedAndTheLoopContinues(): void
	{
		$this->oversizedPhoto();
		$this->oversizedPhoto();
		$calls = 0;
		$bus = \Mockery::mock(Dispatcher::class);
		$bus->shouldReceive('dispatch')->andReturnUsing(function () use (&$calls) {
			if (++$calls === 1) {
				throw new \RuntimeException('Queue unavailable');
			}

			return null;
		});
		$this->app->instance(Dispatcher::class, $bus);

		$this->artisan(self::COMMAND)
			->expectsOutputToContain('could not be queued')
			->expectsOutputToContain('1 original(s) queued for resizing.')
			->assertExitCode(0);

		self::assertSame(2, $calls);
	}

	public function testRecordedOriginalsAreLeftOut(): void
	{
		$recorded = $this->oversizedPhoto();
		DB::table(ResizeSkips::TABLE)->insert(['photo_id' => $recorded->id, 'reason' => 'failed', 'created_at' => now()]);
		$photo = $this->oversizedPhoto();

		$this->artisan(self::COMMAND, ['--dry-run' => true])
			->expectsOutputToContain($photo->id . ': 8000 × 6000')
			->doesntExpectOutputToContain($recorded->id)
			->expectsOutputToContain('1 original(s) would be resized.')
			->assertExitCode(0);

		$this->artisan(self::COMMAND)->assertExitCode(0);
		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->uniqueId() === 'resize-original:' . $photo->id);
	}

	public function testPhotosOfferedInTheShopAreLeftOut(): void
	{
		$offered = $this->oversizedPhoto();
		$offered->albums()->attach($this->album1->id);
		Purchasable::factory()->forAlbum($this->album1->id)->create();
		$photo = $this->oversizedPhoto();

		$this->artisan(self::COMMAND, ['--dry-run' => true])
			->expectsOutputToContain($photo->id . ': 8000 × 6000')
			->doesntExpectOutputToContain($offered->id)
			->expectsOutputToContain('1 original(s) would be resized.')
			->assertExitCode(0);
	}

	public function testNothingToDo(): void
	{
		$this->artisan(self::COMMAND)
			->expectsOutput('No originals exceed the limits.')
			->assertExitCode(0);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function disabledProvider(): array
	{
		return [
			'auto-resize off' => ['enabled'],
			'existing photos off' => ['existing'],
			'both limits zero' => ['limits'],
			'v8 off' => ['v8'],
			'no licence' => ['licence'],
		];
	}

	#[DataProvider('disabledProvider')]
	public function testDisabled(string $case): void
	{
		$this->oversizedPhoto();
		match ($case) {
			'enabled' => Configs::set('auto_resize_original_enabled', false),
			'existing' => Configs::set('auto_resize_original_existing_enabled', false),
			'limits' => Configs::set('auto_resize_original_max_long_edge', 0),
			'v8' => Config::set('features.v8', false),
			'licence' => $this->resetSe(),
		};

		$this->artisan(self::COMMAND)->assertExitCode(1);

		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}
}
