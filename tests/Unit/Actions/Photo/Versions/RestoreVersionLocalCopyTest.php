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

namespace Tests\Unit\Actions\Photo\Versions;

use App\Actions\Photo\Versions\RestoreVersion;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Models\Photo;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 134 (FR-134-16, S-134-60): an older version on a remote disk (S3)
 * is read through a temporary local copy, whose MIME type is its own file's:
 * versions may differ in type (a PNG export of a JPEG photo), and the
 * metadata of the restored photo falls back on that type.
 */
class RestoreVersionLocalCopyTest extends AbstractTestCase
{
	public function testARemoteOriginalIsCopiedWithItsOwnMimeType(): void
	{
		$path = 'original/ab/cd/older.png';
		$disk = \Mockery::mock(FilesystemAdapter::class);
		// Not a local adapter: the file must be copied.
		$disk->shouldReceive('getAdapter')->andReturn(\Mockery::mock(FlysystemAdapter::class));
		$disk->shouldReceive('readStream')->with($path)->andReturn(\Safe\fopen(base_path(TestConstants::SAMPLE_FILE_PNG), 'rb'));
		$photo = new Photo();
		$photo->title = 'IMG_1';
		$photo->mime_type = TestConstants::MIME_TYPE_IMG_JPEG;

		/** @var NativeLocalFile $copy */
		$copy = new \ReflectionMethod(RestoreVersion::class, 'toLocalFile')->invoke(null, new FlysystemFile($disk, $path), $photo);

		try {
			self::assertInstanceOf(TemporaryLocalFile::class, $copy);
			self::assertSame(TestConstants::MIME_TYPE_IMG_PNG, $copy->getMimeType());
		} finally {
			$copy->delete();
		}
	}
}
