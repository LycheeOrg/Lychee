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

namespace Tests\Unit\Services;

use App\Enum\StorageDiskType;
use App\Exceptions\FileOperationException;
use App\Services\SiteImages;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 146 (FR-146-02 … FR-146-04, NFR-146-02, S-146-06, S-146-07).
 */
class SiteImagesTest extends AbstractTestCase
{
	private const NAME = 'abcdefghijklmnopqrstuv-_';

	protected function setUp(): void
	{
		parent::setUp();
		Storage::fake(StorageDiskType::LOCAL->value);
	}

	public function testPhotoIdsAndUrlsPassUnchanged(): void
	{
		$site_images = resolve(SiteImages::class);

		foreach (['abcdefghijklmnopqrstuvwx', 'https://example.com/logo.png', '/uploads/logo.png', ''] as $value) {
			self::assertSame($value, $site_images->url($value));
			self::assertNull($site_images->file($value));
		}
	}

	public function testValidMarkerGivesTheDiskUrlAndFile(): void
	{
		$site_images = resolve(SiteImages::class);
		$path = 'site/' . self::NAME . '.png';

		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url($path), $site_images->url('site:' . self::NAME . '.png'));
		self::assertSame($path, $site_images->file('site:' . self::NAME . '.png')?->getRelativePath());
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function invalidMarkerProvider(): array
	{
		return [
			'parent directory' => ['site:../x.png'],
			'sub directory' => ['site:a/b.png'],
			'svg' => ['site:' . self::NAME . '.svg'],
			'trailing newline' => ['site:' . self::NAME . ".png\n"],
			'short name' => ['site:abc.png'],
		];
	}

	#[DataProvider('invalidMarkerProvider')]
	public function testInvalidMarkersNeverReachTheDisk(string $value): void
	{
		$site_images = resolve(SiteImages::class);

		self::assertSame('', $site_images->url($value));
		self::assertNull($site_images->file($value));
	}

	/**
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function sampleProvider(): array
	{
		return [
			'png' => [TestConstants::SAMPLE_FILE_PNG, 'png', 'image/png'],
			'jpeg' => [TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'jpg', 'image/jpeg'],
			'webp' => [TestConstants::SAMPLE_FILE_WEBP, 'webp', 'image/webp'],
		];
	}

	#[DataProvider('sampleProvider')]
	public function testStoreWritesTheDetectedType(string $sample, string $extension, string $mime_type): void
	{
		$marker = resolve(SiteImages::class)->store(static::createUploadedFile($sample));

		self::assertMatchesRegularExpression(SiteImages::MARKER_PATTERN, $marker);
		self::assertStringEndsWith('.' . $extension, $marker);
		$path = 'site/' . substr($marker, 5);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($path);
		self::assertSame($mime_type, Storage::disk(StorageDiskType::LOCAL->value)->mimeType($path));
	}

	public function testStoreUsesS3WhenActive(): void
	{
		config(['features.use-s3' => true, 'filesystems.disks.s3.visibility' => 'public']);
		Storage::fake(StorageDiskType::S3->value);
		$site_images = resolve(SiteImages::class);

		$marker = $site_images->store(static::createUploadedFile(TestConstants::SAMPLE_FILE_PNG));

		$path = 'site/' . substr($marker, 5);
		Storage::disk(StorageDiskType::S3->value)->assertExists($path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($path);
		self::assertSame(Storage::disk(StorageDiskType::S3->value)->url($path), $site_images->url($marker));
	}

	public function testFailedWriteThrows(): void
	{
		$disk = \Mockery::mock(FilesystemAdapter::class);
		$disk->shouldReceive('putFileAs')->once()->andReturn(false);
		Storage::set(StorageDiskType::LOCAL->value, $disk);

		$this->expectException(FileOperationException::class);
		resolve(SiteImages::class)->store(static::createUploadedFile(TestConstants::SAMPLE_FILE_PNG));
	}
}
