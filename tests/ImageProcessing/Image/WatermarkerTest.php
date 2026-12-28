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

namespace Tests\ImageProcessing\Image;

use App\Enum\StorageDiskType;
use App\Image\Watermarker;
use App\Models\AccessPermission;
use App\Models\Configs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\ImageProcessing\Image\Handlers\BaseImageHandler;
use Tests\Traits\InteractsWithRaw;
use Tests\Traits\RequireSE;
use Tests\Traits\RequiresImageHandler;

/**
 * Runs the tests of {@link PhotosAddHandlerTestAbstract} with Imagick as image handler.
 */
class WatermarkerTest extends BaseImageHandler
{
	use InteractsWithRaw;
	use RequiresImageHandler;
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
		$this->requireSe();
	}

	protected function tearDown(): void
	{
		$this->resetSe();
		$this->tearDownRequiresImageHandler();
		parent::tearDown();
	}

	/**
	 * Test the different configurations.
	 *
	 * @return void
	 */
	public function testWatermarkerInitNoSetting()
	{
		$watermarker = new Watermarker();
		self::assertEquals(false, $watermarker->can_watermark());
	}

	public function testWatermarkerInitWithImagick()
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		$watermarker = new Watermarker();
		self::assertEquals(false, $watermarker->can_watermark());
	}

	public function testWatermarkerInitWithImagickAndWrongImage()
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', 'some id');
		$watermarker = new Watermarker();
		self::assertEquals(false, $watermarker->can_watermark());
	}

	public function testWatermarkerInitWithImagickAndImage()
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', $this->photo1->id);
		$watermarker = new Watermarker();
		self::assertEquals(true, $watermarker->can_watermark());
	}

	/** Feature 119 (FR-119-03): a watermark photo waiting in the trash is treated as missing. */
	public function testWatermarkerInitWithATrashedImage(): void
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', $this->photo1->id);
		// Trashed as a delete does (Feature 119): album links removed, a trashed_photos row.
		DB::table('photo_album')->where('photo_id', '=', $this->photo1->id)->delete();
		DB::table('trashed_photos')->insert(['photo_id' => $this->photo1->id, 'trashed_at' => now()]);
		Log::spy();

		$watermarker = new Watermarker();

		self::assertFalse($watermarker->can_watermark());
		Log::shouldHaveReceived('error')->with('Watermark original size_variant not found for id:' . $this->photo1->id)->atLeast()->once();
	}

	/** Feature 146 (FR-146-06): a site image marker is a usable watermark. */
	public function testWatermarkerInitWithASiteImage(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$name = str_repeat('a', 24) . '.png';
		Storage::disk(StorageDiskType::LOCAL->value)->put('site/' . $name, \Safe\file_get_contents(base_path(TestConstants::SAMPLE_FILE_PNG)));
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', 'site:' . $name);

		$watermarker = new Watermarker();

		self::assertTrue($watermarker->can_watermark());
	}

	/** Feature 146 (FR-146-06, S-146-10): a marker whose file is gone skips watermarking, logged as an unknown id. */
	public function testWatermarkerInitWithAMissingSiteImage(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$marker = 'site:' . str_repeat('a', 24) . '.png';
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', $marker);
		Log::spy();

		$watermarker = new Watermarker();

		self::assertFalse($watermarker->can_watermark());
		Log::shouldHaveReceived('error')->with('Watermark original size_variant not found for id:' . $marker)->atLeast()->once();
	}

	/**
	 * Tests uploading of an accepted TIFF.
	 *
	 * As Imagick supports TIFFs, we also expect generated thumbnail.
	 *
	 * @return void
	 */
	public function testWatermarkerWorksNoOriginal(): void
	{
		$response = $this->uploadImage(TestConstants::SAMPLE_FILE_PNG);
		$photo = $response->json('photos.0');
		$photoId = $photo['id'];

		$response = $this->actingAs($this->admin)->postJson('Photo::move', [
			'from_id' => $this->album5->id,
			'photo_ids' => [$photoId],
			'album_id' => null,
		]);
		$this->assertNoContent($response);

		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', $photoId);
		Configs::set('watermark_photo_id', $photoId);
		Configs::set('watermark_logged_in_users_enabled', true);
		Configs::set('watermark_public', false);
		$watermarker = new Watermarker();
		self::assertEquals(true, $watermarker->can_watermark());

		// Watermarker is enabled, Let's F-ing goooo.
		$response = $this->uploadImage(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$photo = $response->json('photos.0');

		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['thumb']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['thumb2x']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['small']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['small2x']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['medium']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo['size_variants']['medium2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['original']['url']);

		// Public can access album 5.
		AccessPermission::factory()->public()->visible()->grants_full_photo()->for_album($this->album5)->create();
		Auth::logout();
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album5->id]);
		$this->assertOk($response);

		$photo2 = $response->json('photos.0');
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['thumb']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['thumb2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['small']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['small2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['medium']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['medium2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo2['size_variants']['original']['url']);

		// Ensure that the url are different by default.
		self::assertNotEquals(str_replace('.jpeg', '', $photo2['size_variants']['thumb']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['thumb']['url']));
		self::assertNotEquals(str_replace('.jpeg', '', $photo2['size_variants']['thumb2x']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['thumb2x']['url']));
		self::assertNotEquals(str_replace('.jpg', '', $photo2['size_variants']['small']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['small']['url']));
		self::assertNotEquals(str_replace('.jpg', '', $photo2['size_variants']['small2x']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['small2x']['url']));
		self::assertNotEquals(str_replace('.jpg', '', $photo2['size_variants']['medium']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['medium']['url']));
		self::assertNotEquals(str_replace('.jpg', '', $photo2['size_variants']['medium2x']['url']), str_replace('_wmk.jpeg', '', $photo['size_variants']['medium2x']['url']));
	}

	/**
	 * Tests uploading of an accepted TIFF.
	 *
	 * As Imagick supports TIFFs, we also expect generated thumbnail.
	 *
	 * @return void
	 */
	public function testWatermarkerWorksOriginal(): void
	{
		$response = $this->uploadImage(TestConstants::SAMPLE_FILE_PNG);
		$photo = $response->json('photos.0');
		$photoId = $photo['id'];

		$response = $this->actingAs($this->admin)->postJson('Photo::move', [
			'from_id' => $this->album5->id,
			'photo_ids' => [$photoId],
			'album_id' => null,
		]);
		$this->assertNoContent($response);

		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', $photoId);
		Configs::set('watermark_photo_id', $photoId);
		Configs::set('watermark_original', true);
		Configs::set('watermark_random_path', false);
		Configs::set('watermark_public', true);
		$watermarker = new Watermarker();
		self::assertEquals(true, $watermarker->can_watermark());

		// Watermarker is enabled, Let's F-ing goooo.
		$response = $this->uploadImage(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$photo = $response->json('photos.0');

		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['thumb']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['thumb2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['small']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['small2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['medium']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['medium2x']['url']);
		self::assertStringEndsNotWith('_wmk.jpeg', $photo['size_variants']['original']['url']);

		// Public can access album 5.
		AccessPermission::factory()->public()->visible()->grants_full_photo()->for_album($this->album5)->create();
		Auth::logout();
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album5->id]);
		$this->assertOk($response);

		$photo2 = $response->json('photos.0');
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['thumb']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['thumb2x']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['small']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['small2x']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['medium']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['medium2x']['url']);
		self::assertStringEndsWith('_wmk.jpeg', $photo2['size_variants']['original']['url']);

		// Because we set up `watermark_random_path` to false, the url needs to be the same.
		self::assertEquals(str_replace('.jpeg', '', $photo['size_variants']['thumb']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['thumb']['url']));
		self::assertEquals(str_replace('.jpeg', '', $photo['size_variants']['thumb2x']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['thumb2x']['url']));
		self::assertEquals(str_replace('.jpg', '', $photo['size_variants']['small']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['small']['url']));
		self::assertEquals(str_replace('.jpg', '', $photo['size_variants']['small2x']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['small2x']['url']));
		self::assertEquals(str_replace('.jpg', '', $photo['size_variants']['medium']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['medium']['url']));
		self::assertEquals(str_replace('.jpg', '', $photo['size_variants']['medium2x']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['medium2x']['url']));
		self::assertEquals(str_replace('.jpg', '', $photo['size_variants']['original']['url']), str_replace('_wmk.jpeg', '', $photo2['size_variants']['original']['url']));
	}
}