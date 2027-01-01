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

namespace Tests\ImageProcessing\Image;

use App\DTO\ImageDimension;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Enum\WatermarkTone;
use App\Exceptions\ImageProcessingException;
use App\Image\Files\NativeLocalFile;
use App\Image\Handlers\ImagickHandler;
use App\Image\Watermarker;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Constants\TestConstants;
use Tests\ImageProcessing\Image\Handlers\BaseImageHandler;
use Tests\Traits\RequireSE;
use Tests\Traits\RequiresImageHandler;

/**
 * Feature 140: the light or dark watermark, chosen once per photo on its
 * reference variant (T-140-06 … T-140-09).
 *
 * The white photo (FX-140-01) is the light watermark and the black photo
 * (FX-140-02) the dark one, at full opacity, so the pixel under the
 * watermark tells which one was stamped.
 */
class WatermarkLightDarkTest extends BaseImageHandler
{
	use RequiresImageHandler;
	use RequireSE;

	private const WARNING = 'Watermark light/dark: using the light watermark';

	/** @var string[] files put under site/ by the test */
	private array $site_files = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
		$this->requireSe();
	}

	protected function tearDown(): void
	{
		Storage::disk(StorageDiskType::LOCAL->value)->delete($this->site_files);
		$this->resetSe();
		$this->tearDownRequiresImageHandler();
		parent::tearDown();
	}

	/** S-140-01: auto colour off, the white photo keeps the light watermark. */
	public function testAutoColourOffKeepsTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_auto_color', '0');

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
	}

	/** S-140-03: bright reference area, dark watermark on every size. */
	public function testBrightPhotoGetsTheDarkWatermarkOnEverySize(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);

		$this->stampAll($white);

		$variants = $this->stampable($white);
		self::assertNotEmpty($variants);
		foreach ($variants as $variant) {
			$this->assertDark($variant, $this->centre($variant));
		}
	}

	/** S-140-04: dark reference area, light watermark on every size. */
	public function testDarkPhotoGetsTheLightWatermarkOnEverySize(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);

		$this->stampAll($black);

		$variants = $this->stampable($black);
		self::assertNotEmpty($variants);
		foreach ($variants as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
	}

	/**
	 * S-140-14: the reference area of the split photo is mostly black, the
	 * thumbnail's own area white; the thumbnail still gets the light one.
	 */
	public function testThumbnailFollowsTheReferenceVariant(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$split = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT);
		$this->enableLightDark($white, $black);
		Configs::set('watermark_position', 'top-left');

		$this->stampAll($split);

		$variants = $this->stampable($split);
		self::assertContains(SizeVariantType::THUMB, $variants->map(fn (SizeVariant $v) => $v->type)->all());
		foreach ($variants as $variant) {
			$this->assertBright($variant, new ImageDimension(5, 5));
		}
	}

	/** S-140-15: one thumbnail stamped on its own gets the tone of its siblings. */
	public function testAFreshWatermarkerStampsOneThumbnailLikeItsSiblings(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);

		$thumb = $this->variant($white, SizeVariantType::THUMB);
		new Watermarker()->do($thumb);

		$this->assertDark($thumb, $this->centre($thumb));
	}

	/**
	 * S-140-16: the reference variant's file is gone: light watermark on every
	 * other size, a warning, and no copy for the reference size itself.
	 */
	public function testAMissingReferenceFileGivesTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		$reference = $this->stampable($white)->first();
		Storage::disk($reference->storage_disk->value)->delete($reference->short_path);
		Log::spy();

		$this->stampAll($white);

		$reference->refresh();
		self::assertNull($reference->short_path_watermarked);
		$others = $this->stampable($white)->filter(fn (SizeVariant $v) => $v->id !== $reference->id);
		self::assertNotEmpty($others);
		foreach ($others as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
		$this->assertWarned($white, 'measurement failed');
	}

	/** S-140-07: a dark id that resolves to nothing gives the light watermark. */
	public function testAnUnknownDarkIdGivesTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_photo_id_dark', 'aaaaaaaaaaaaaaaaaaaaaaaa');
		Log::spy();

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
		$this->assertWarned($white, 'dark photo not found');
	}

	/** S-140-07: a dark photo waiting in the trash (Feature 119) is not found: light watermark. */
	public function testATrashedDarkPhotoGivesTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		// Trashed as a delete does (Feature 119): album links removed, a trashed_photos row.
		DB::table('photo_album')->where('photo_id', '=', $black->id)->delete();
		DB::table('trashed_photos')->insert(['photo_id' => $black->id, 'trashed_at' => now()]);
		Log::spy();

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
		$this->assertWarned($white, 'dark photo not found');
	}

	/** S-140-41: the dark photo's file is gone: light watermark, still watermarked. */
	public function testAnUnloadableDarkImageGivesTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		$dark_original = $this->variant($black, SizeVariantType::ORIGINAL);
		Storage::disk($dark_original->storage_disk->value)->delete($dark_original->short_path);
		Log::spy();

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
		$this->assertWarned($white, 'dark image unusable');
	}

	/**
	 * S-140-39: a bright file uploaded as a new version of the black photo is
	 * measured on its own pending set, not on the black current version.
	 *
	 * The split photo is the light watermark here: the white file cannot be
	 * both a photo and the new version (it would be a duplicate).
	 */
	public function testANewVersionIsMeasuredOnItself(): void
	{
		$black = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_BLACK);
		$split = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT);
		$this->enableLightDark($split, $black);
		Configs::set('photo_versioning_enabled', '1');

		$response = $this->actingAs($this->admin)->upload('Photo::version', data: [
			'photo_id' => $black->id,
			'file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_WATERMARK_WHITE),
			'file_last_modified_time' => 1678824303000,
			'file_name' => 'white-version.jpg',
			'uuid_name' => '',
			'extension' => '',
			'chunk_number' => 1,
			'total_chunks' => 1,
		]);
		$this->assertCreated($response);

		self::assertSame(1, SizeVariant::allVersions()->where('photo_id', '=', $black->id)->where('version', '=', 1)->where('type', '=', SizeVariantType::ORIGINAL)->count());
		$variants = $this->stampable($black);
		self::assertNotEmpty($variants);
		foreach ($variants as $variant) {
			$this->assertDark($variant, $this->centre($variant));
		}
	}

	/** S-140-12: a white photo set to light keeps the light watermark on every size. */
	public function testAPhotoSetToLightGetsTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		$this->setTone($white, WatermarkTone::LIGHT);

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
	}

	/** S-140-12: a black photo set to dark gets the dark watermark on every size. */
	public function testAPhotoSetToDarkGetsTheDarkWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		$this->setTone($black, WatermarkTone::DARK);

		$this->stampAll($black);

		foreach ($this->stampable($black) as $variant) {
			$this->assertDark($variant, $this->centre($variant));
		}
	}

	/** S-140-12: dark without a dark watermark is light. */
	public function testAPhotoSetToDarkWithoutADarkIdGetsTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_photo_id_dark', '');
		$this->setTone($black, WatermarkTone::DARK);

		$this->stampAll($black);

		foreach ($this->stampable($black) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
	}

	/** S-140-38: one Watermarker reads the field on every call. */
	public function testOneWatermarkerReadsTheFieldOnEveryCall(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		[$first, $second] = $this->stampable($white)->all();
		$watermarker = new Watermarker();

		$this->setTone($white, WatermarkTone::LIGHT);
		$watermarker->do($first);
		$this->setTone($white, WatermarkTone::DARK);
		$watermarker->do($second);

		$this->assertBright($first, $this->centre($first));
		$this->assertDark($second, $this->centre($second));
	}

	/** S-140-23: with random paths off a first stamp is named from the short path, as today. */
	public function testAFirstStampIsNamedAsToday(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		$thumb = $this->variant($white, SizeVariantType::THUMB);

		self::assertTrue(new Watermarker()->do($thumb));

		$thumb->refresh();
		self::assertSame($this->derived($thumb), $thumb->short_path_watermarked);
	}

	/** S-140-23: a re-stamp is written to a new random path; the old file stays as it was. */
	public function testARestampGoesToANewPath(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		$thumb = $this->variant($white, SizeVariantType::THUMB);
		new Watermarker()->do($thumb);
		$thumb->refresh();
		$old = $thumb->short_path_watermarked;
		$old_hash = $this->hash($thumb, $old);
		$this->setTone($white, WatermarkTone::LIGHT);

		self::assertTrue(new Watermarker()->do($thumb));

		$thumb->refresh();
		self::assertNotSame($old, $thumb->short_path_watermarked);
		self::assertNotSame($this->derived($thumb), $thumb->short_path_watermarked);
		self::assertSame($old_hash, $this->hash($thumb, $old));
		$this->assertBright($thumb, $this->centre($thumb));
	}

	/** S-140-23: a re-stamp the disk refuses keeps the row and the old file. */
	public function testARefusedRestampKeepsTheOldCopy(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		$thumb = $this->variant($white, SizeVariantType::THUMB);
		new Watermarker()->do($thumb);
		$thumb->refresh();
		$old = $thumb->short_path_watermarked;
		$old_hash = $this->hash($thumb, $old);
		$this->refuse('writeStream');

		self::assertFalse(new Watermarker()->do($thumb));

		$thumb->refresh();
		self::assertSame($old, $thumb->short_path_watermarked);
		self::assertSame($old_hash, $this->hash($thumb, $old));
	}

	/**
	 * S-140-23: choice off, a first stamp onto the derived file another
	 * photo's row names, refused by the disk: nothing of the other changes.
	 */
	public function testARefusedFirstStampOntoASharedPathChangesNothing(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$split = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT);
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		Configs::set('watermark_auto_color', '0');
		$this->shareFiles($split, $white);
		$owner = $this->variant($white, SizeVariantType::THUMB);
		new Watermarker()->do($owner);
		$owner->refresh();
		$owner_hash = $this->hash($owner, $owner->short_path_watermarked);
		$sharer = $this->variant($split, SizeVariantType::THUMB);
		$this->refuse('writeStream');

		self::assertFalse(new Watermarker()->do($sharer));

		self::assertNull($sharer->refresh()->short_path_watermarked);
		self::assertSame($this->derived($owner), $owner->refresh()->short_path_watermarked);
		self::assertSame($owner_hash, $this->hash($owner, $owner->short_path_watermarked));
	}

	/** S-140-31: two photos sharing their files, one light and one dark: each its own copy in its own tone. */
	public function testPhotosSharingTheirFilesGetTheirOwnCopies(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$split = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT);
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		$this->shareFiles($split, $white);
		$this->setTone($white, WatermarkTone::LIGHT);
		$this->setTone($split, WatermarkTone::DARK);
		$owner = $this->variant($white, SizeVariantType::THUMB);
		$sharer = $this->variant($split, SizeVariantType::THUMB);

		new Watermarker()->do($owner);
		new Watermarker()->do($sharer);

		self::assertNotSame($owner->refresh()->short_path_watermarked, $sharer->refresh()->short_path_watermarked);
		$this->assertBright($owner, $this->centre($owner));
		$this->assertDark($sharer, $this->centre($sharer));
	}

	/** S-140-31: with auto colour off both get the path derived from the shared short path, as today. */
	public function testWithAutoColourOffSharingPhotosGetTheDerivedPath(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$split = $this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT);
		$this->enableLightDark($white, $black);
		Configs::set('watermark_random_path', '0');
		Configs::set('watermark_auto_color', '0');
		$this->shareFiles($split, $white);
		$owner = $this->variant($white, SizeVariantType::THUMB);
		$sharer = $this->variant($split, SizeVariantType::THUMB);

		new Watermarker()->do($owner);
		new Watermarker()->do($sharer);

		self::assertSame($this->derived($owner), $owner->refresh()->short_path_watermarked);
		self::assertSame($this->derived($owner), $sharer->refresh()->short_path_watermarked);
	}

	/** S-140-08: the measured region is clipped to the image; nothing left is an error. */
	public function testMeanLumaClipsTheRegion(): void
	{
		$handler = new ImagickHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_WATERMARK_SPLIT)));

		// Half outside on the left: only the black quarter is left.
		self::assertEqualsWithDelta(0.0, $handler->meanLuma(new ImageDimension(400, 600), -200, 0), 2.0);
		// Half outside on the right: only white is left.
		self::assertEqualsWithDelta(100.0, $handler->meanLuma(new ImageDimension(400, 600), 1000, 0), 2.0);
		// Across the edge of the black quarter: a quarter black.
		self::assertEqualsWithDelta(75.0, $handler->meanLuma(new ImageDimension(400, 600), 200, 0), 3.0);

		$this->expectException(ImageProcessingException::class);
		$handler->meanLuma(new ImageDimension(400, 600), 1200, 0);
	}

	/** Feature 146 (FR-146-06, S-146-09): uploaded site images are picked like the photos (S-140-03, S-140-04). */
	public function testSiteImagesPickBetweenLightAndDark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_photo_id', $this->putSiteImage(TestConstants::SAMPLE_FILE_WATERMARK_WHITE));
		Configs::set('watermark_photo_id_dark', $this->putSiteImage(TestConstants::SAMPLE_FILE_WATERMARK_BLACK));

		$this->stampAll($white);
		$this->stampAll($black);

		foreach ($this->stampable($white) as $variant) {
			$this->assertDark($variant, $this->centre($variant));
		}
		foreach ($this->stampable($black) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
	}

	/** Feature 146 (FR-146-06): a dark marker whose file is gone gives the light watermark (S-140-07). */
	public function testAMissingDarkSiteImageGivesTheLightWatermark(): void
	{
		[$white, $black] = $this->uploadWatermarks();
		$this->enableLightDark($white, $black);
		Configs::set('watermark_photo_id_dark', 'site:' . str_repeat('a', 24) . '.jpg');
		Log::spy();

		$this->stampAll($white);

		foreach ($this->stampable($white) as $variant) {
			$this->assertBright($variant, $this->centre($variant));
		}
		$this->assertWarned($white, 'dark photo not found');
	}

	/** Feature 146: puts `$sample` under site/ as an upload does and returns its marker. */
	private function putSiteImage(string $sample): string
	{
		$name = Str::random(24) . '.jpg';
		Storage::disk(StorageDiskType::LOCAL->value)->put('site/' . $name, \Safe\file_get_contents(base_path($sample)));
		$this->site_files[] = 'site/' . $name;

		return 'site:' . $name;
	}

	/**
	 * @return array{0:Photo,1:Photo} the white and the black photo
	 */
	private function uploadWatermarks(): array
	{
		return [
			$this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_WHITE),
			$this->uploadSample(TestConstants::SAMPLE_FILE_WATERMARK_BLACK),
		];
	}

	private function uploadSample(string $sample): Photo
	{
		$response = $this->actingAs($this->admin)->upload('Photo', filename: $sample, album_id: $this->album5->id);
		$this->assertCreated($response);

		return Photo::query()->findOrFail($response->json('expected_id'));
	}

	private function enableLightDark(Photo $light, Photo $dark): void
	{
		Configs::set('watermark_enabled', '1');
		Configs::set('imagick', '1');
		Configs::set('watermark_photo_id', $light->id);
		Configs::set('watermark_photo_id_dark', $dark->id);
		Configs::set('watermark_auto_color', '1');
		Configs::set('watermark_opacity', '100');
	}

	private function setTone(Photo $photo, WatermarkTone $tone): void
	{
		$photo->forceFill(['watermark_tone' => $tone])->save();
	}

	/**
	 * Points the sizes of `$sharer` at the files of `$owner`, as `Rotate`
	 * leaves same-checksum duplicates (S-140-31).
	 */
	private function shareFiles(Photo $sharer, Photo $owner): void
	{
		foreach ($this->stampable($owner) as $variant) {
			SizeVariant::query()->where('photo_id', '=', $sharer->id)->where('type', '=', $variant->type->value)
				->update(['short_path' => $variant->short_path, 'width' => $variant->width, 'height' => $variant->height]);
		}
	}

	/** The watermarked path derived from the size's short path with random paths off (today's naming). */
	private function derived(SizeVariant $variant): string
	{
		return Str::beforeLast($variant->short_path, '.') . '_wmk.jpeg';
	}

	private function hash(SizeVariant $variant, string $path): string
	{
		return md5_file(Storage::disk($variant->storage_disk->value)->path($path));
	}

	/** The images disk returns false for `$method` (a refused write or delete). */
	private function refuse(string $method): void
	{
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		$refusing = \Mockery::mock($disk::class, [$disk->getDriver(), $disk->getAdapter(), $disk->getConfig()])->makePartial();
		$refusing->shouldReceive($method)->andReturn(false);
		Storage::set(StorageDiskType::LOCAL->value, $refusing);
	}

	/**
	 * One Watermarker for every size, largest first, as the upload pipe does.
	 */
	private function stampAll(Photo $photo): void
	{
		$watermarker = new Watermarker();
		foreach ($this->stampable($photo) as $variant) {
			$watermarker->do($variant);
		}
	}

	/**
	 * The current-version sizes the Watermarker stamps with `watermark_original` off, largest first.
	 *
	 * @return Collection<int,SizeVariant>
	 */
	private function stampable(Photo $photo): Collection
	{
		return SizeVariant::query()
			->where('photo_id', '=', $photo->id)
			->whereBetween('type', [SizeVariantType::MEDIUM2X->value, SizeVariantType::THUMB->value])
			->orderBy('type')
			->get();
	}

	private function variant(Photo $photo, SizeVariantType $type): SizeVariant
	{
		return SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', $type->value)->firstOrFail();
	}

	private function centre(SizeVariant $variant): ImageDimension
	{
		return new ImageDimension(intdiv($variant->width, 2), intdiv($variant->height, 2));
	}

	/**
	 * Rec. 709 luma (0 … 100) of one pixel of the watermarked copy.
	 */
	private function luma(SizeVariant $variant, ImageDimension $at): float
	{
		$variant->refresh();
		self::assertNotNull($variant->short_path_watermarked, 'size ' . $variant->type->name() . ' has no watermarked copy');
		$image = new \Imagick(Storage::disk($variant->storage_disk->value)->path($variant->short_path_watermarked));
		$colour = $image->getImagePixelColor($at->width, $at->height)->getColor();

		return (0.2126 * $colour['r'] + 0.7152 * $colour['g'] + 0.0722 * $colour['b']) / 2.55;
	}

	private function assertDark(SizeVariant $variant, ImageDimension $at): void
	{
		self::assertLessThan(20.0, $this->luma($variant, $at), 'size ' . $variant->type->name() . ' should have the dark watermark');
	}

	private function assertBright(SizeVariant $variant, ImageDimension $at): void
	{
		self::assertGreaterThan(80.0, $this->luma($variant, $at), 'size ' . $variant->type->name() . ' should have the light watermark');
	}

	private function assertWarned(Photo $photo, string $reason): void
	{
		Log::shouldHaveReceived('warning')->withArgs(
			fn (string $message, array $context = []): bool => $message === self::WARNING &&
				($context['photo_id'] ?? null) === $photo->id &&
				($context['reason'] ?? null) === $reason
		)->atLeast()->once();
	}
}
