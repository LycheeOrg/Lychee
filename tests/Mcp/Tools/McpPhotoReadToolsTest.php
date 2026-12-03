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

use App\Models\Photo;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: `get_photo` (FR-125-06, S-125-09).
 */
class McpPhotoReadToolsTest extends BaseMcpTest
{
	public function testOwnerReadsAllDetails(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_photo', ['photo_id' => $this->photo1->id]);

		self::assertSame($this->photo1->id, $result['id']);
		self::assertSame($this->photo1->title, $result['title']);
		self::assertSame(['test'], $result['tags']);
		self::assertSame([['id' => $this->album1->id, 'title' => $this->album1->title]], $result['albums']);
		self::assertNotNull($result['location']);
		self::assertArrayHasKey('original', $result['size_variants']);
		self::assertSame('ISO 100', $result['exif']['iso']);
	}

	public function testMissingIsoIsNull(): void
	{
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album1)->create(['iso' => null]);

		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_photo', ['photo_id' => $photo->id]);

		self::assertNull($result['exif']['iso']);
	}

	public function testViewerWithoutFullAccessGetsNoOriginal(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_photo', ['photo_id' => $this->photo4->id]);

		self::assertSame($this->photo4->id, $result['id']);
		self::assertArrayNotHasKey('original', $result['size_variants']);
	}

	public function testInvisiblePhotoIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'get_photo', ['photo_id' => $this->photo1->id]);

		self::assertStringContainsString('Insufficient privileges', $error);
	}

	public function testUnknownPhotoIsNotFound(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'get_photo', ['photo_id' => str_repeat('a', 24)]);

		self::assertStringStartsWith('Not found', $error);
	}
}
