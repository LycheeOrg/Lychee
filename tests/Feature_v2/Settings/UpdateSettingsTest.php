<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

namespace Tests\Feature_v2\Settings;

use App\Enum\StorageDiskType;
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\MapListingCacheFlushRequested;
use App\Events\PhotoBucketsRecomputed;
use App\Events\PhotoListingCacheFlushRequested;
use App\Jobs\RecomputeAllAlbumBucketsJob;
use App\Jobs\RecomputeAllPhotoBucketsJob;
use App\Models\Configs;
use App\Services\SiteImages;
use App\Services\UrlGenerator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class UpdateSettingsTest extends BaseApiWithDataTest
{
	// ── Feature 092 (FR-092-13, S-092-09, S-092-10): bucket settings ──

	/** @return array<string,array{0:array<string,string>,1:class-string,2:bool}> */
	public static function bucketRecomputeConfigsProvider(): array
	{
		return [
			'sorting_albums_col' => [['key' => 'sorting_albums_col', 'value' => 'created_at'], RecomputeAllAlbumBucketsJob::class, true],
			'title_bucket_mode' => [['key' => 'title_bucket_mode', 'value' => 'date_prefix'], RecomputeAllAlbumBucketsJob::class, true],
			'sorting_albums_order' => [['key' => 'sorting_albums_order', 'value' => 'ASC'], RecomputeAllAlbumBucketsJob::class, false],
			'title_bucket_prefix_length' => [['key' => 'title_bucket_prefix_length', 'value' => '1'], RecomputeAllAlbumBucketsJob::class, false],
			'sorting_photos_col' => [['key' => 'sorting_photos_col', 'value' => 'created_at'], RecomputeAllPhotoBucketsJob::class, true],
			'photo_title_bucket_mode' => [['key' => 'photo_title_bucket_mode', 'value' => 'date_prefix'], RecomputeAllPhotoBucketsJob::class, true],
			'photo_title_bucket_prefix_length' => [['key' => 'photo_title_bucket_prefix_length', 'value' => '1'], RecomputeAllPhotoBucketsJob::class, false],
			'unrelated' => [['key' => 'version', 'value' => '1'], RecomputeAllPhotoBucketsJob::class, false],
		];
	}

	/**
	 * Only a change of the sort column or the title bucket mode rewrites
	 * keys; order and prefix length only change the read scheme.
	 *
	 * @param array<string,string> $config
	 * @param class-string         $job
	 */
	#[DataProvider('bucketRecomputeConfigsProvider')]
	public function testBucketConfigDispatchesRecomputeOnlyForKeyShapingSettings(array $config, string $job, bool $expected): void
	{
		Queue::fake([RecomputeAllAlbumBucketsJob::class, RecomputeAllPhotoBucketsJob::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [$config],
		]);
		$this->assertOk($response);

		$expected ? Queue::assertPushed($job) : Queue::assertNotPushed($job);
	}

	/**
	 * Granularity settings (Supporter Edition) rewrite no key: the photo one
	 * flushes every cached photo listing.
	 */
	public function testGranularityConfigsDispatchNoRecompute(): void
	{
		$this->requireSe();
		Queue::fake([RecomputeAllAlbumBucketsJob::class, RecomputeAllPhotoBucketsJob::class]);
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				['key' => 'timeline_albums_granularity', 'value' => 'month'],
				['key' => 'timeline_photos_granularity', 'value' => 'hour'],
			],
		]);
		$this->assertOk($response);

		Queue::assertNotPushed(RecomputeAllAlbumBucketsJob::class);
		Queue::assertNotPushed(RecomputeAllPhotoBucketsJob::class);
		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	public function testPhotoPrefixLengthFlushesPhotoListings(): void
	{
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [['key' => 'photo_title_bucket_prefix_length', 'value' => '2']],
		]);
		$this->assertOk($response);

		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	public function testChangingAlbumSortingConfigDispatchesCoarseFlush(): void
	{
		Event::fake([AlbumListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'sorting_albums_col',
					'value' => 'created_at',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertDispatched(AlbumListingCacheFlushRequested::class);
	}

	public function testChangingUnrelatedConfigDoesNotDispatchCoarseFlush(): void
	{
		Event::fake([AlbumListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertNotDispatched(AlbumListingCacheFlushRequested::class);
	}

	// ── Feature 066 (T-066-20): Timeline photo-listing coarse flush ──

	/** @return array<string,array<int,array<string,string>>> */
	public static function timelinePhotoListingCoarseFlushConfigsProvider(): array
	{
		return [
			'hide_nsfw_in_timeline' => [['key' => 'hide_nsfw_in_timeline', 'value' => '1']],
			'timeline_photos_order' => [['key' => 'timeline_photos_order', 'value' => 'created_at']],
			'timeline_page_enabled' => [['key' => 'timeline_page_enabled', 'value' => '1']],
			'timeline_photos_public' => [['key' => 'timeline_photos_public', 'value' => '1']],
		];
	}

	/**
	 * @param array<string,string> $config
	 */
	#[DataProvider('timelinePhotoListingCoarseFlushConfigsProvider')]
	public function testChangingTimelineConfigDispatchesPhotoListingCoarseFlush(array $config): void
	{
		Event::fake([PhotoBucketsRecomputed::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [$config],
		]);
		$this->assertOk($response);

		Event::assertDispatched(PhotoBucketsRecomputed::class, fn (PhotoBucketsRecomputed $event): bool => $event->album_ids === ['timeline']);
	}

	/**
	 * `timeline_photos_granularity` is a level-1 (Supporter Edition) config —
	 * kept as its own test rather than folded into the data provider above,
	 * mirroring {@see self::testChangingTimelineGranularityConfigDispatchesJob()}.
	 */
	public function testChangingTimelineGranularityConfigDispatchesPhotoListingCoarseFlush(): void
	{
		$this->requireSe();
		Event::fake([PhotoBucketsRecomputed::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'timeline_photos_granularity',
					'value' => 'month',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertDispatched(PhotoBucketsRecomputed::class, fn (PhotoBucketsRecomputed $event): bool => $event->album_ids === ['timeline']);
	}

	public function testChangingUnrelatedConfigDoesNotDispatchTimelinePhotoListingCoarseFlush(): void
	{
		Event::fake([PhotoBucketsRecomputed::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertNotDispatched(PhotoBucketsRecomputed::class);
	}

	// ── Feature 067 (FR-067-24): Map coarse cache flush ──────────────

	/** @return array<string,array<int,array<string,string>>> */
	public static function mapListingCoarseFlushConfigsProvider(): array
	{
		return [
			'hide_nsfw_in_map' => [['key' => 'hide_nsfw_in_map', 'value' => '1']],
			'map_include_subalbums' => [['key' => 'map_include_subalbums', 'value' => '1']],
			'map_display' => [['key' => 'map_display', 'value' => '1']],
			'map_display_public' => [['key' => 'map_display_public', 'value' => '1']],
		];
	}

	/**
	 * @param array<string,string> $config
	 */
	#[DataProvider('mapListingCoarseFlushConfigsProvider')]
	public function testChangingMapConfigDispatchesCoarseFlush(array $config): void
	{
		Event::fake([MapListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [$config],
		]);
		$this->assertOk($response);

		Event::assertDispatched(MapListingCacheFlushRequested::class);
	}

	/**
	 * `file_name_hidden` is a level-1 (Supporter Edition) config — kept as
	 * its own test rather than folded into the data provider above (which
	 * runs unconditionally), mirroring
	 * {@see self::testChangingTimelineGranularityConfigDispatchesJob()}.
	 * CWE-200 fix: `QueryMapPhotos` blanks `titles[]` for guests based on
	 * this key, but the map-photo cache key carries no `file_name_hidden`
	 * dimension - a warm guest-scoped entry must be flushed on change or it
	 * keeps leaking real titles.
	 */
	public function testChangingFileNameHiddenConfigDispatchesMapListingCoarseFlush(): void
	{
		$this->requireSe();
		Event::fake([MapListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'file_name_hidden',
					'value' => '1',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertDispatched(MapListingCacheFlushRequested::class);
	}

	public function testChangingUnrelatedConfigDoesNotDispatchMapListingCoarseFlush(): void
	{
		Event::fake([MapListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertOk($response);

		Event::assertNotDispatched(MapListingCacheFlushRequested::class);
	}

	public function testUpdateSettingsGuest(): void
	{
		$response = $this->postJson('Settings::setConfigs', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'key',
					'value' => 'value',
				],
			],
		]);
		$this->assertUnprocessable($response);
		$response->assertSee('is not a valid configuration key');
		$response->assertDontSee('is not a valid configuration value');

		$response = $this->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => 'value',
				],
			],
		]);
		$this->assertUnprocessable($response);
		$response->assertDontSee('is not a valid configuration key');
		$response->assertSee('is not a valid configuration value');

		$response = $this->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertUnauthorized($response);
	}

	public function testUpdateSettingUser(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertForbidden($response);
	}

	public function testUpdateSettingsAdmin(): void
	{
		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [
				[
					'key' => 'version',
					'value' => '1',
				],
			],
		]);
		$this->assertOk($response);
	}

	/**
	 * Feature 146 (FR-146-03, S-146-07): a site image key never holds an invalid marker.
	 */
	public function testInvalidSiteImageMarkerIsRejected(): void
	{
		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [['key' => 'site_logo', 'value' => 'site:../x.png']],
		]);
		$this->assertUnprocessable($response);
		$response->assertSee('is not a valid configuration value');
	}

	// ── Feature 146 (FR-146-11, S-146-11): replace and clear ──

	public function testReplacingASiteImageDeletesTheOldFile(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$old = $this->putSiteImage('a');
		$new = $this->putSiteImage('b');
		Configs::set('site_logo', $old);

		$response = $this->saveConfigs(['site_logo' => $new]);

		$this->assertOk($response);
		self::assertSame($new, Configs::query()->where('key', '=', 'site_logo')->value('value'));
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($this->path($old));
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($this->path($new));
	}

	public function testClearingASiteImageDeletesItsFile(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$old = $this->putSiteImage('a');
		Configs::set('site_logo', $old);

		$response = $this->saveConfigs(['site_logo' => '']);

		$this->assertOk($response);
		self::assertSame('', Configs::query()->where('key', '=', 'site_logo')->value('value'));
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($this->path($old));
	}

	public function testASiteImageAnotherKeyHoldsIsKept(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$shared = $this->putSiteImage('a');
		Configs::set('site_logo', $shared);
		Configs::set('landing_logo', $shared);

		$response = $this->saveConfigs(['site_logo' => '']);

		$this->assertOk($response);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($this->path($shared));
	}

	public function testAFailingDeleteIsLoggedAndTheSaveStands(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$old = $this->putSiteImage('a');
		Configs::set('site_logo', $old);
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		$refusing = \Mockery::mock($disk::class, [$disk->getDriver(), $disk->getAdapter(), $disk->getConfig()])->makePartial();
		$refusing->shouldReceive('delete')->andReturn(false);
		Storage::set(StorageDiskType::LOCAL->value, $refusing);
		Log::spy();

		$response = $this->saveConfigs(['site_logo' => '']);

		$this->assertOk($response);
		self::assertSame('', Configs::query()->where('key', '=', 'site_logo')->value('value'));
		$disk->assertExists($this->path($old));
		Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, $this->path($old)))->once();
	}

	public function testAFailingCleanupKeepsTheCommittedSave(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$old = $this->putSiteImage('a');
		Configs::set('site_logo', $old);
		$site_images = \Mockery::mock(SiteImages::class, [resolve(UrlGenerator::class)])->makePartial();
		// The lock of the save works, the lock of the cleanup after the commit fails.
		$site_images->shouldReceive('lock')->once()->passthru();
		$site_images->shouldReceive('lock')->andThrow(new \RuntimeException('Lock wait timeout exceeded'));
		$this->app->instance(SiteImages::class, $site_images);
		Log::spy();

		$response = $this->saveConfigs(['site_logo' => '']);

		$this->assertOk($response);
		self::assertSame('', Configs::query()->where('key', '=', 'site_logo')->value('value'));
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($this->path($old));
		Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Lock wait timeout exceeded'))->once();
	}

	public function testAMarkerWithoutItsFileIsRejected(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$title = Configs::query()->where('key', '=', 'site_title')->value('value');
		$marker = 'site:' . str_repeat('a', 24) . '.png';

		$response = $this->saveConfigs(['site_title' => 'Changed', 'site_logo' => $marker]);

		$this->assertUnprocessable($response);
		$response->assertJsonPath('errors.configs.0', 'The selected site image no longer exists.');
		self::assertSame($title, Configs::query()->where('key', '=', 'site_title')->value('value'));
		self::assertNotSame($marker, Configs::query()->where('key', '=', 'site_logo')->value('value'));
	}

	/**
	 * @param array<string,string> $values key => value
	 */
	private function saveConfigs(array $values): TestResponse
	{
		$configs = [];
		foreach ($values as $key => $value) {
			$configs[] = ['key' => $key, 'value' => $value];
		}

		return $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => $configs]);
	}

	/** A file under site/ on the faked images disk; returns its marker. */
	private function putSiteImage(string $letter): string
	{
		$marker = 'site:' . str_repeat($letter, 24) . '.png';
		Storage::disk(StorageDiskType::LOCAL->value)->put($this->path($marker), 'png');

		return $marker;
	}

	private function path(string $marker): string
	{
		return 'site/' . substr($marker, 5);
	}

	public function testUpdateCssForbidden(): void
	{
		$response = $this->postJson('Settings::setCSS', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Settings::setCSS', [
			'css' => 'body { background-color: red; }',
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Settings::setCSS', []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Settings::setCSS', [
			'css' => 'body { background-color: red; }',
		]);
		$this->assertForbidden($response);
	}

	public function testUpdateCssAdmin(): void
	{
		$response = $this->actingAs($this->admin)->postJson('Settings::setCSS', []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->admin)->postJson('Settings::setCSS', [
			'css' => 'body { background-color: red; }',
		]);
		$this->assertNoContent($response);

		// reset
		$response = $this->actingAs($this->admin)->postJson('Settings::setCSS', [
			'css' => '',
		]);
		$this->assertNoContent($response);
	}

	public function testupdateJsForbiddne(): void
	{
		$response = $this->postJson('Settings::setJS', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Settings::setJS', [
			'js' => 'console.log("Hello World!");',
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Settings::setJS', []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Settings::setJS', [
			'js' => 'console.log("Hello World!");',
		]);
		$this->assertForbidden($response);
	}

	public function testUpdateJsAdmin(): void
	{
		$response = $this->actingAs($this->admin)->postJson('Settings::setJS', []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->admin)->postJson('Settings::setJS', [
			'js' => 'console.log("Hello World!");',
		]);
		$this->assertNoContent($response);

		// reset
		$response = $this->actingAs($this->admin)->postJson('Settings::setJS', [
			'js' => '',
		]);
		$this->assertNoContent($response);
	}
}