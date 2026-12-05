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

namespace Tests\Mcp\Tools;

use App\Enum\SizeVariantType;
use App\Models\Photo;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: `get_photo_image` (FR-125-07, S-125-10).
 */
class McpPhotoImageToolTest extends BaseMcpTest
{
	private const SMALL_SAMPLE = 'tests/Samples/photosphere-partial.jpg';

	private function storeVariant(Photo $photo, SizeVariantType $type, string $sample = self::SMALL_SAMPLE): string
	{
		$variant = $photo->size_variants->getSizeVariant($type);
		$bytes = file_get_contents(base_path($sample));
		Storage::disk('images')->put($variant->short_path, $bytes);

		return $bytes;
	}

	public function testReturnsThumb2xAsImageContent(): void
	{
		Storage::fake('images');
		$bytes = $this->storeVariant($this->photo1, SizeVariantType::THUMB2X);

		$response = $this->callTool($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		$this->assertOk($response);
		self::assertFalse($response->json('result.isError'), (string) $response->json('result.content.0.text'));
		$response->assertJsonPath('result.content.0.type', 'image');
		$response->assertJsonPath('result.content.0.mimeType', 'image/jpeg');
		self::assertSame(md5($bytes), md5((string) base64_decode($response->json('result.content.0.data'), true)), 'returned ' . strlen((string) base64_decode($response->json('result.content.0.data'), true)) . ' bytes, expected ' . strlen($bytes) . ', head ' . bin2hex(substr((string) base64_decode($response->json('result.content.0.data'), true), 0, 8)));
	}

	public function testMissingSizeFallsBackToTheNextLargerOne(): void
	{
		Storage::fake('images');
		$this->photo1->size_variants->getSizeVariant(SizeVariantType::THUMB2X)->delete();
		$bytes = $this->storeVariant($this->photo1, SizeVariantType::SMALL);

		$response = $this->callTool($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		$this->assertOk($response);
		self::assertSame(md5($bytes), md5((string) base64_decode($response->json('result.content.0.data'), true)), 'returned ' . strlen((string) base64_decode($response->json('result.content.0.data'), true)) . ' bytes, expected ' . strlen($bytes) . ', head ' . bin2hex(substr((string) base64_decode($response->json('result.content.0.data'), true), 0, 8)));
	}

	public function testSizeWithoutItsFileFallsBackToTheNextLargerOne(): void
	{
		Storage::fake('images');
		$bytes = $this->storeVariant($this->photo1, SizeVariantType::SMALL);

		$response = $this->callTool($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		$this->assertOk($response);
		self::assertFalse($response->json('result.isError'), (string) $response->json('result.content.0.text'));
		self::assertSame(md5($bytes), md5((string) base64_decode($response->json('result.content.0.data'), true)));
	}

	public function testPhotoWithoutAnyFileIsRefused(): void
	{
		Storage::fake('images');

		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		self::assertStringContainsString('no image size up to medium', $error);
	}

	public function testFileOverFiveMegabytesIsRefused(): void
	{
		Storage::fake('images');
		$this->storeVariant($this->photo1, SizeVariantType::THUMB2X, TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		self::assertStringContainsString('too large', $error);
	}

	public function testInvisiblePhotoIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'get_photo_image', ['photo_id' => $this->photo1->id]);

		self::assertStringContainsString('Insufficient privileges', $error);
	}

	public function testOriginalCannotBeRequested(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'get_photo_image', ['photo_id' => $this->photo1->id, 'size' => 'original']);

		self::assertStringContainsString('size', $error);
	}
}
