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

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\ResizeOriginal\Eligibility;
use App\Actions\Photo\ResizeOriginal\ResizeOriginal;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\ResizeSkipReason;
use App\Enum\ResizeStatus;
use App\Enum\StorageDiskType;
use App\Image\ResizableFormats;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126: the resize action rewrites the original file and its row
 * (FR-126-02, FR-126-06, NFR-126-01; S-126-02, S-126-04, S-126-05, S-126-08, S-126-09).
 */
class ResizeOriginalTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	/** @var string[] */
	private array $cleanup = [];

	protected function tearDown(): void
	{
		foreach ($this->cleanup as $path) {
			if (is_link($path) || is_file($path)) {
				unlink($path);
			}
		}
		Configs::set('imagick', true);
		parent::tearDown();
	}

	private static function settings(int $long = 200, int $short = 150, bool $update_checksum = false): ResizeSettings
	{
		return new ResizeSettings(
			enabled: true,
			existing_enabled: true,
			max_long_edge: $long,
			max_short_edge: $short,
			update_checksum: $update_checksum,
		);
	}

	private function resize(Photo $photo, ResizeSettings $settings): \App\Actions\Photo\ResizeOriginal\ResizeOutcome
	{
		return resolve(ResizeOriginal::class)->do($photo, $settings);
	}

	private static function freshOriginal(Photo $photo): SizeVariant
	{
		return $photo->fresh('size_variants')->size_variants->getOriginal();
	}

	public function testResizesJpegInPlaceOfTheRow(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		// Copies: the action updates the loaded model in place.
		$before = clone $photo->size_variants->getOriginal();
		$old_path = $this->originalPath($before);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$after = self::freshOriginal($photo);
		self::assertSame($before->id, $after->id);
		self::assertSame(200, $after->width);
		self::assertSame(133, $after->height);
		self::assertEqualsWithDelta(200 / 133, $after->ratio, 0.001);
		self::assertNotSame($before->short_path, $after->short_path);
		self::assertStringEndsWith('.jpg', $after->short_path);
		self::assertFileDoesNotExist($old_path);
		$new_path = $this->originalPath($after);
		self::assertFileExists($new_path);
		self::assertSame(filesize($new_path), $after->filesize);
		self::assertSame([200, 133], array_slice(getimagesize($new_path), 0, 2));
	}

	/**
	 * Feature 136, S-136-17 (FR-136-09): the old original stays when a row of
	 * another photo still names it, as older Lychee versions made them.
	 */
	public function testAnOldOriginalAnotherPhotosRowNamesIsKept(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$old_path = $this->originalPath($before);
		$this->cleanup[] = $old_path;
		$twin = Photo::factory()->owned_by($this->userMayUpload2)->in($this->album2)->create();
		DB::table('size_variants')->where('photo_id', '=', $twin->id)->where('type', '=', $before->type)->update(['short_path' => $before->short_path]);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		self::assertNotSame($before->short_path, self::freshOriginal($photo)->short_path);
		self::assertFileExists($old_path);
		self::assertSame($before->short_path, self::freshOriginal($twin)->short_path);
	}

	public function testPngStaysPng(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);

		$outcome = $this->resize($photo, self::settings(long: 200, short: 0));

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$after = self::freshOriginal($photo);
		self::assertSame([200, 150], [$after->width, $after->height]);
		self::assertStringEndsWith('.png', $after->short_path);
		self::assertSame('image/png', mime_content_type($this->originalPath($after)));
	}

	public function testWithinLimitsIsSkipped(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		$before = clone $photo->size_variants->getOriginal();

		$outcome = $this->resize($photo, self::settings(long: 400, short: 300));

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::WITHIN_LIMITS, $outcome->reason);
		self::assertSame($before->short_path, self::freshOriginal($photo)->short_path);
	}

	public function testChecksumsUnchangedByDefault(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$checksum = $photo->checksum;
		$original_checksum = $photo->original_checksum;

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo, self::settings())->status);

		$photo->refresh();
		self::assertSame($checksum, $photo->checksum);
		self::assertSame($original_checksum, $photo->original_checksum);
	}

	public function testChecksumFollowsTheFileWhenEnabled(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$original_checksum = $photo->original_checksum;

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo, self::settings(update_checksum: true))->status);

		$photo->refresh();
		self::assertSame(sha1_file($this->originalPath(self::freshOriginal($photo))), $photo->checksum);
		self::assertSame($original_checksum, $photo->original_checksum);
	}

	public function testSymlinkedOriginalIsSkipped(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$path = $this->originalPath($photo->size_variants->getOriginal());
		$linked = sys_get_temp_dir() . '/lychee-126-' . bin2hex(random_bytes(6)) . '.jpg';
		rename($path, $linked);
		symlink($linked, $path);
		// The link goes first: a dangling link breaks the uploads clean-up.
		$this->cleanup[] = $path;
		$this->cleanup[] = $linked;
		$hash = sha1_file($linked);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::SYMLINK, $outcome->reason);
		self::assertTrue(is_link($path));
		self::assertSame($hash, sha1_file($linked));
	}

	public function testCorruptOriginalFailsAndKeepsEverything(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$path = $this->originalPath($before);
		file_put_contents($path, 'not an image');
		$this->catchFailureSilence = ['App\Exceptions\MediaFileOperationException', 'App\Exceptions\ImageProcessingException'];

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::FAILED, $outcome->status);
		self::assertNotNull($outcome->error);
		$after = self::freshOriginal($photo);
		self::assertSame($before->short_path, $after->short_path);
		self::assertSame($before->width, $after->width);
		self::assertSame('not an image', file_get_contents($path));
	}

	/**
	 * The PNG with `$type` inserted right after its IHDR chunk.
	 */
	private static function withChunkAfterIhdr(string $png, string $type, string $data): string
	{
		// Signature (8 bytes), then IHDR: length, type, 13 bytes of data, CRC.
		$ihdr_end = 8 + 4 + 4 + 13 + 4;
		$chunk = pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

		return substr($png, 0, $ihdr_end) . $chunk . substr($png, $ihdr_end);
	}

	/**
	 * Writes a transparent PNG with an opaque red rectangle in its middle half.
	 */
	private static function writeTransparentPng(string $path, int $width, int $height): void
	{
		$image = imagecreatetruecolor($width, $height);
		imagealphablending($image, false);
		imagesavealpha($image, true);
		imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
		imagefilledrectangle($image, intdiv($width, 4), intdiv($height, 4), intdiv(3 * $width, 4), intdiv(3 * $height, 4), imagecolorallocate($image, 255, 0, 0));
		imagepng($image, $path);
	}

	private static function alphaAt(\GdImage $image, int $x, int $y): int
	{
		return (imagecolorat($image, $x, $y) >> 24) & 0x7F;
	}

	public function testAnimatedPngIsSkipped(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		$path = $this->originalPath($photo->size_variants->getOriginal());
		file_put_contents($path, self::withChunkAfterIhdr(file_get_contents($path), 'acTL', pack('NN', 2, 0)));
		$hash = sha1_file($path);

		$outcome = $this->resize($photo, self::settings(long: 200, short: 0));

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::ANIMATED, $outcome->reason);
		self::assertSame($hash, sha1_file($path));
	}

	public function testGdKeepsTransparency(): void
	{
		Configs::set('imagick', false);
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		self::writeTransparentPng($this->originalPath($photo->size_variants->getOriginal()), 400, 300);

		$outcome = $this->resize($photo, self::settings(long: 200, short: 0));

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$image = imagecreatefrompng($this->originalPath(self::freshOriginal($photo)));
		self::assertSame([200, 150], [imagesx($image), imagesy($image)]);
		self::assertSame(127, self::alphaAt($image, 0, 0), 'transparent corner');
		self::assertSame(0, self::alphaAt($image, 100, 75), 'opaque centre');
	}

	public function testGdWritesAnOpaquePngWithoutAlpha(): void
	{
		Configs::set('imagick', false);
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);

		$outcome = $this->resize($photo, self::settings(long: 200, short: 0));

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		// Byte 25 is the IHDR colour type: 2 is RGB, 6 would be RGBA.
		self::assertSame(2, ord(file_get_contents($this->originalPath(self::freshOriginal($photo)), length: 26)[25]));
	}

	public function testBusyWhileAnotherWriterHoldsTheLock(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(wait_seconds: 0));
		$lock = Cache::lock(PhotoFileLock::key($photo->id), PhotoFileLock::EXPIRES_SECONDS);
		self::assertTrue($lock->get());

		try {
			$outcome = $this->resize($photo, self::settings());
		} finally {
			$lock->release();
		}

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::BUSY, $outcome->reason);
		self::assertSame($before->short_path, self::freshOriginal($photo)->short_path);
		self::assertFileExists($this->originalPath($before));
	}

	public function testPhotoIsReadAgainOnceTheLockIsHeld(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		// Another writer replaced the original meanwhile: the loaded model is stale.
		DB::table('size_variants')->where('id', '=', $photo->size_variants->getOriginal()->id)->update(['width' => 150, 'height' => 100]);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::WITHIN_LIMITS, $outcome->reason);
	}

	/**
	 * Feature 126 (FR-126-15, S-126-29, Q-126-16 A): `Rotate` deletes the
	 * size variants of a same-checksum duplicate without that photo's lock.
	 * The resize must not commit over it.
	 */
	public function testOriginalReplacedByAWriterWithoutTheLockIsNotOverwritten(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$files = $this->originalFiles($before);
		$this->changeRowsAfterTheCheck(fn () => DB::table('size_variants')->where('id', '=', $before->id)->delete());

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::CHANGED, $outcome->reason);
		self::assertFalse(DB::table('size_variants')->where('id', '=', $before->id)->exists());
		self::assertFileExists($this->originalPath($before));
		self::assertSame($files, $this->originalFiles($before));
	}

	public function testChecksumChangedByAWriterWithoutTheLockIsNotOverwritten(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$files = $this->originalFiles($before);
		$checksum = str_repeat('c', 40);
		$this->changeRowsAfterTheCheck(fn () => DB::table('photo_version_checksums')->where('size_variant_id', '=', $before->id)->update(['checksum' => $checksum]));

		$outcome = $this->resize($photo, self::settings(update_checksum: true));

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::CHANGED, $outcome->reason);
		self::assertSame($checksum, DB::table('photo_version_checksums')->where('size_variant_id', '=', $before->id)->value('checksum'));
		$after = self::freshOriginal($photo);
		self::assertSame([$before->short_path, $before->width], [$after->short_path, $after->width]);
		self::assertFileExists($this->originalPath($before));
		self::assertSame($files, $this->originalFiles($before));
	}

	/**
	 * A writer that bypasses the photo's file lock changes the rows right
	 * after the resize has read them under the lock.
	 */
	private function changeRowsAfterTheCheck(\Closure $writer): void
	{
		$this->app->instance(Eligibility::class, new class(resolve(ResizableFormats::class), $writer) extends Eligibility {
			public function __construct(
				ResizableFormats $formats,
				private readonly \Closure $writer,
			) {
				parent::__construct($formats);
			}

			public function check(Photo $photo): ?ResizeSkipReason
			{
				$skip = parent::check($photo);
				($this->writer)();

				return $skip;
			}
		});
	}

	/**
	 * Every file under the originals' folder: a resize that does not commit
	 * leaves none behind.
	 *
	 * @return string[]
	 */
	private function originalFiles(SizeVariant $original): array
	{
		$files = Storage::disk(StorageDiskType::LOCAL->value)->allFiles(explode('/', $original->short_path)[0]);
		sort($files);

		return $files;
	}

	/**
	 * Feature 138, FR-138-05 (S-138-11): the resized file no longer matches
	 * the Content Credentials that were checked; the verdict is kept.
	 */
	public function testResizeFlagsTheContentCredentialsAsModified(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		resolve(SaveC2paVerdict::class)->do($photo->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$row = PhotoC2pa::query()->findOrFail($photo->size_variants->getOriginal()->id);
		self::assertTrue($row->is_file_modified);
		self::assertSame(C2paState::TRUSTED, $row->state);
	}

	public function testSkippedResizeLeavesTheContentCredentialsAlone(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		resolve(SaveC2paVerdict::class)->do($photo->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);

		$outcome = $this->resize($photo, self::settings(long: 100000, short: 100000));

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertFalse(PhotoC2pa::query()->findOrFail($photo->size_variants->getOriginal()->id)->is_file_modified);
	}
}
