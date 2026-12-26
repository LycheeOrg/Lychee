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

namespace Tests\Feature_v3\Photo;

use App\Enum\SizeVariantType;
use App\Enum\WatermarkTone;
use App\Events\PhotoListingCacheFlushRequested;
use App\Events\PhotoVersionChanged;
use App\Image\Watermarker;
use App\Jobs\WatermarkerJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 140 (FR-140-09, ADR-140-01): the per-photo watermark tone on
 * `PATCH /Photo`, in the v2 resource and in the v3 details.
 */
class PhotoWatermarkToneTest extends BaseApiWithDataTest
{
	use RequireSE;

	private const CONFIGS = ['watermark_enabled', 'imagick', 'watermark_auto_color', 'watermark_photo_id_dark', 'watermark_original', 'watermark_logged_in_users_enabled'];

	private Album $album;
	private Photo $photo;
	/** @var array<string,string> */
	private array $configs = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		// Configs::set() is not rolled back with the test transaction: restore them in tearDown().
		$config_manager = resolve(ConfigManager::class);
		foreach (self::CONFIGS as $key) {
			$this->configs[$key] = $config_manager->getValueAsString($key);
		}
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album)->create();
	}

	protected function tearDown(): void
	{
		foreach ($this->configs as $key => $value) {
			Configs::set($key, $value);
		}
		$this->resetSe();
		parent::tearDown();
	}

	/** S-140-21: existing and new photos read `auto`. */
	public function testAFactoryPhotoReadsAuto(): void
	{
		self::assertSame(WatermarkTone::AUTO, $this->photo->fresh()->watermark_tone);
	}

	/** S-140-17: the owner stores each value; the response carries it while the choice is active. */
	public function testTheOwnerSetsTheTone(): void
	{
		$this->enableChoice();

		foreach (['light', 'dark', 'auto'] as $value) {
			$response = $this->edit(['watermark_tone' => $value]);
			$this->assertOk($response);
			$response->assertJsonPath('watermark_tone', $value);
			self::assertSame(WatermarkTone::from($value), $this->photo->fresh()->watermark_tone);
		}
	}

	/** S-140-17: an unknown value is refused. */
	public function testAnUnknownToneIsRejected(): void
	{
		$this->assertUnprocessable($this->edit(['watermark_tone' => 'bright']));
		self::assertSame(WatermarkTone::AUTO, $this->photo->fresh()->watermark_tone);
	}

	/** S-140-17: a payload without the field (v7) leaves the value as it is. */
	public function testAPayloadWithoutTheFieldLeavesItUnchanged(): void
	{
		$this->photo->forceFill(['watermark_tone' => WatermarkTone::DARK])->save();

		$this->assertOk($this->edit([]));

		self::assertSame(WatermarkTone::DARK, $this->photo->fresh()->watermark_tone);
	}

	/** S-140-17: a changed value evicts the listings `PhotoSaved` does not reach; the same value does not. */
	public function testAChangedToneDispatchesPhotoVersionChanged(): void
	{
		Event::fake([PhotoVersionChanged::class]);

		$this->assertOk($this->edit(['watermark_tone' => 'dark']));
		Event::assertDispatched(PhotoVersionChanged::class, fn (PhotoVersionChanged $event): bool => $event->photo_ids === [$this->photo->id]);

		$this->assertOk($this->edit(['watermark_tone' => 'dark']));
		Event::assertDispatchedTimes(PhotoVersionChanged::class, 1);
	}

	/** S-140-20: the owner sees the value in the v2 resource and the v3 details while the choice is active. */
	public function testTheOwnerSeesTheToneWhileTheChoiceIsActive(): void
	{
		$this->enableChoice();
		$this->photo->forceFill(['watermark_tone' => WatermarkTone::DARK])->save();

		$response = $this->edit([]);
		$this->assertOk($response);
		$response->assertJsonPath('watermark_tone', 'dark');

		$details = $this->details();
		$this->assertOk($details);
		self::assertSame(['dark'], $details->json('watermark_tones'));
	}

	/** S-140-20: a guest never gets the value. */
	public function testAGuestDoesNotSeeTheTone(): void
	{
		$this->enableChoice();
		AccessPermission::factory()->public()->visible()->grants_full_photo()->for_album($this->album)->create();
		Auth::logout();

		$details = $this->getJsonV3('Albums/' . $this->album->id . '/Photos/details', ['photo_ids' => [$this->photo->id]]);
		$this->assertOk($details);
		$details->assertJsonMissingPath('watermark_tones');

		$photos = $this->getJsonWithData('Album::photos', ['album_id' => $this->album->id]);
		$this->assertOk($photos);
		$photos->assertJsonPath('photos.0.id', $this->photo->id);
		$photos->assertJsonPath('photos.0.watermark_tone', null);
	}

	/** S-140-20: with auto colour off the owner does not get the value either. */
	public function testNothingIsSentWhileTheChoiceIsOff(): void
	{
		$this->enableChoice();
		Configs::set('watermark_auto_color', '0');

		$response = $this->edit([]);
		$this->assertOk($response);
		$response->assertJsonPath('watermark_tone', null);

		$details = $this->details();
		$this->assertOk($details);
		$details->assertJsonMissingPath('watermark_tones');
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function gateKeys(): array
	{
		return [
			'watermark_enabled' => ['watermark_enabled', '1'],
			'imagick' => ['imagick', '0'],
			'watermark_auto_color' => ['watermark_auto_color', '1'],
			'watermark_photo_id_dark' => ['watermark_photo_id_dark', 'aaaaaaaaaaaaaaaaaaaaaaaa'],
		];
	}

	/** S-140-24: each key of the gate flushes the cached photo listings. */
	#[DataProvider('gateKeys')]
	public function testChangingAGateKeyFlushesThePhotoListings(string $key, string $value): void
	{
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => $key, 'value' => $value]]]);

		$this->assertOk($response);
		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	/**
	 * S-140-18: a changed value pushes one replace job per current-version
	 * size the Watermarker stamps, with or without a copy, none for the
	 * placeholder, the original only with `watermark_original`.
	 */
	#[DataProvider('originalProvider')]
	public function testAChangedTonePushesAReplaceJobPerStampedSize(bool $with_original): void
	{
		$this->enableChoice();
		Configs::set('watermark_original', $with_original ? '1' : '0');
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::PLACEHOLDER)->create();
		SizeVariant::query()->where('photo_id', '=', $this->photo->id)->where('type', '=', SizeVariantType::THUMB)->update(['short_path_watermarked' => 'thumb/aa/bb/copy_wmk.jpeg']);
		Queue::fake();

		$this->assertOk($this->edit(['watermark_tone' => 'dark']));

		$expected = SizeVariant::query()->where('photo_id', '=', $this->photo->id)
			->whereBetween('type', [($with_original ? SizeVariantType::ORIGINAL : SizeVariantType::MEDIUM2X)->value, SizeVariantType::THUMB->value])
			->pluck('id')->map(fn (int $id): string => 'watermark:' . $id . ':replace')->sort()->values()->all();
		self::assertCount($with_original ? 7 : 6, $expected);
		self::assertSame($expected, $this->pushedKeys());
		$this->releaseUniqueLocks();
	}

	/**
	 * @return array<string,array{bool}>
	 */
	public static function originalProvider(): array
	{
		return ['watermark_original off' => [false], 'watermark_original on' => [true]];
	}

	/**
	 * S-140-42: on the `sync` queue the replace jobs run inside the save
	 * request; its response names their new copies, not the ones loaded before.
	 */
	public function testTheResponseNamesTheReplacedCopyOnSync(): void
	{
		$this->enableChoice();
		Configs::set('watermark_logged_in_users_enabled', '1');
		SizeVariant::query()->where('photo_id', '=', $this->photo->id)->where('type', '=', SizeVariantType::THUMB)->update(['short_path_watermarked' => 'thumb/aa/bb/old_wmk.jpeg']);
		// The request binds its own Watermarker (`ResolveConfigs`): an extender reaches it.
		$this->app->forgetInstance(Watermarker::class);
		$this->app->extend(Watermarker::class, function (): Watermarker {
			$watermarker = \Mockery::mock(Watermarker::class, [])->makePartial();
			$watermarker->shouldReceive('do')->andReturnUsing(function (SizeVariant $v): bool {
				$v->short_path_watermarked = 'thumb/aa/bb/new_wmk.jpeg';
				$v->save();

				return true;
			});

			return $watermarker;
		});

		$response = $this->edit(['watermark_tone' => 'dark']);

		$this->assertOk($response);
		self::assertStringEndsWith('thumb/aa/bb/new_wmk.jpeg', $response->json('size_variants.thumb.url'));
	}

	/** S-140-18: no replace job when the value did not change or the choice is off. */
	public function testNoReplaceJobWhenTheValueIsUnchangedOrTheChoiceIsOff(): void
	{
		$this->enableChoice();
		$this->photo->forceFill(['watermark_tone' => WatermarkTone::DARK])->save();
		Queue::fake();

		$this->assertOk($this->edit(['watermark_tone' => 'dark']));
		Configs::set('watermark_auto_color', '0');
		$this->assertOk($this->edit(['watermark_tone' => 'light']));

		Queue::assertNotPushed(WatermarkerJob::class);
	}

	/**
	 * @return list<string>
	 */
	private function pushedKeys(): array
	{
		return Queue::pushed(WatermarkerJob::class)->map(fn (WatermarkerJob $job): string => $job->uniqueId())->sort()->values()->all();
	}

	/** `Queue::fake()` never runs the pushed jobs: their uniqueness locks are released here. */
	private function releaseUniqueLocks(): void
	{
		Queue::pushed(WatermarkerJob::class)->each(fn (WatermarkerJob $job) => new UniqueLock(Cache::store())->release($job));
	}

	private function enableChoice(): void
	{
		Configs::set('watermark_enabled', '1');
		Configs::set('imagick', '1');
		Configs::set('watermark_auto_color', '1');
		Configs::set('watermark_photo_id_dark', 'aaaaaaaaaaaaaaaaaaaaaaaa');
	}

	private function details(): TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/' . $this->album->id . '/Photos/details', ['photo_ids' => [$this->photo->id]]);
	}

	/**
	 * @param array<string,mixed> $extra
	 */
	private function edit(array $extra): TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->patchJson('Photo', [
			'photo_id' => $this->photo->id,
			'title' => $this->photo->title,
			'description' => '',
			'tags' => [],
			'license' => 'none',
			'taken_at' => null,
			'upload_date' => '2021-01-01',
			'from_id' => $this->album->id,
			...$extra,
		]);
	}
}
