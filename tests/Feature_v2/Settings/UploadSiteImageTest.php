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
use App\Services\SiteImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\tempnam;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 146 (FR-146-01, NFR-146-01, S-146-01 … S-146-05).
 */
class UploadSiteImageTest extends BaseApiWithDataTest
{
	private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

	protected function setUp(): void
	{
		parent::setUp();
		Storage::fake(StorageDiskType::LOCAL->value);
	}

	public function testAdminUploadsAPng(): void
	{
		$configs = DB::table('configs')->pluck('value', 'key')->all();

		$response = $this->actingAs($this->admin)->upload('Settings::uploadSiteImage', data: ['file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_PNG)]);

		$this->assertCreated($response);
		$value = $response->json('value');
		self::assertMatchesRegularExpression(SiteImages::MARKER_PATTERN, $value);
		$path = 'site/' . substr($value, 5);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($path);
		self::assertSame('image/png', Storage::disk(StorageDiskType::LOCAL->value)->mimeType($path));
		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url($path), $response->json('url'));
		self::assertSame($configs, DB::table('configs')->pluck('value', 'key')->all());
	}

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function rejectedFileProvider(): array
	{
		return [
			'svg' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>', 'logo.svg'],
			'text named png' => ['This is not an image.', 'logo.png'],
			'png signature without a size' => [self::PNG_SIGNATURE . str_repeat("\0", 32), 'logo.png'],
		];
	}

	#[DataProvider('rejectedFileProvider')]
	public function testRejectedFilesAreNotStored(string $content, string $name): void
	{
		$response = $this->actingAs($this->admin)->upload('Settings::uploadSiteImage', data: ['file' => self::fileOf($content, $name)]);

		$this->assertUnprocessable($response);
		self::assertSame([], Storage::disk(StorageDiskType::LOCAL->value)->allFiles());
	}

	/**
	 * The header passes the rules, the pixel data does not decode.
	 */
	public function testPngWithBrokenPixelDataIsNotStored(): void
	{
		$content = self::PNG_SIGNATURE
			. self::chunk('IHDR', pack('NNCCCCC', 16, 16, 8, 2, 0, 0, 0))
			. self::chunk('IDAT', 'these bytes are no zlib stream')
			. self::chunk('IEND', '');

		$response = $this->actingAs($this->admin)->upload('Settings::uploadSiteImage', data: ['file' => self::fileOf($content, 'logo.png')]);

		$this->assertUnprocessable($response);
		$response->assertSee('The file is not a readable image');
		self::assertSame([], Storage::disk(StorageDiskType::LOCAL->value)->allFiles());
	}

	public function testUploadOverTenMegabytesIsRejected(): void
	{
		// A valid PNG followed by padding: only the size rule rejects it.
		$content = file_get_contents(base_path(TestConstants::SAMPLE_FILE_PNG)) . str_repeat("\0", 10 * 1024 * 1024);

		$response = $this->actingAs($this->admin)->upload('Settings::uploadSiteImage', data: ['file' => self::fileOf($content, 'logo.png')]);

		$this->assertUnprocessable($response);
		self::assertSame([], Storage::disk(StorageDiskType::LOCAL->value)->allFiles());
	}

	public function testUserIsForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Settings::uploadSiteImage', data: ['file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_PNG)]);

		$this->assertForbidden($response);
	}

	public function testGuestIsUnauthorized(): void
	{
		$response = $this->upload('Settings::uploadSiteImage', data: ['file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_PNG)]);

		$this->assertUnauthorized($response);
	}

	/**
	 * A real upload, so that the type is detected from the content and not from the name.
	 */
	private static function fileOf(string $content, string $name): UploadedFile
	{
		$path = tempnam(sys_get_temp_dir(), 'lychee');
		file_put_contents($path, $content);

		return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
	}

	private static function chunk(string $type, string $data): string
	{
		return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
	}
}
