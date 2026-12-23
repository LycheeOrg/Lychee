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

namespace Tests\ImageProcessing\Commands;

use App\Enum\SizeVariantType;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\CreatePhoto;

class GhostbusterTest extends BaseApiWithDataTest
{
	use CreatePhoto;

	public const COMMAND = 'lychee:ghostbuster';

	public function testRemoveOrphanedFiles(): void
	{
		$photo = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		// The question mark operator is deliberately omitted for original
		// and thumb, because these size variants must be generated at least
		// otherwise we have nothing to test.
		$fileURLs = array_diff([
			$this->dropUrlPrefix($photo['size_variants']['original']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['medium2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['medium']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb']['url'] ?? null),
		], [null]);
		self::assertNotEmpty($fileURLs);

		// Remove photo and size variants from DB manually; note we must
		// not use an API call as this would also remove the files, and we
		// want to simulate orphaned files
		DB::table('size_variants')
			->where('photo_id', '=', $photo['id'])
			->delete();
		DB::table('photos')
			->where('id', '=', $photo['id'])
			->delete();

		// Ensure that files are still there
		foreach ($fileURLs as $fileURL) {
			self::assertFileExists(public_path($fileURL));
		}

		// Ghostbuster, ...
		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
		])
			->assertSuccessful();

		// Ensure that files are gone
		foreach ($fileURLs as $fileURL) {
			self::assertFileDoesNotExist(public_path($fileURL));
		}
	}

	public function testRemoveZombiePhotos(): void
	{
		$photo = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		// The question mark operator is deliberately omitted for original
		// and thumb, because these size variants must be generated at least
		// otherwise we have nothing to test.
		$originalFileURL = $photo['size_variants']['original']['url'] ?? null;
		$fileURLs = array_diff([
			$this->dropUrlPrefix($originalFileURL),
			$this->dropUrlPrefix($photo['size_variants']['medium2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['medium']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb']['url'] ?? null),
		], [null]);
		self::assertNotEmpty($fileURLs);

		// Remove original file
		\Safe\unlink(public_path($this->dropUrlPrefix($originalFileURL)));

		// Ghostbuster, ...
		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
			'--removeZombiePhotos' => 1,
		])
			->assertSuccessful();

		// On `sync` the FileDeleterJobs run when the command exits (FR-112-04):
		// the `artisan` binary terminates the app, `$this->artisan()` does not.
		$this->app->terminate();

		// Ensure that photo, size variants and all other size variants are gone
		self::assertEquals(
			0,
			DB::table('photos')
				->where('id', '=', $photo['id'])
				->count()
		);
		self::assertEquals(
			0,
			DB::table('size_variants')
				->where('photo_id', '=', $photo['id'])
				->count()
		);
		foreach ($fileURLs as $fileURL) {
			self::assertFileDoesNotExist(public_path($fileURL));
		}
	}

	/**
	 * Feature 134 (FR-134-06, S-134-21): files of older versions are not orphans.
	 */
	public function testKeepsFilesOfOlderVersions(): void
	{
		$photo = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$fileURLs = $this->fileUrlsOf($photo);

		// Every variant of the photo becomes an older version.
		DB::table('size_variants')->where('photo_id', '=', $photo['id'])->update(['version' => 1]);

		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
		])
			->assertSuccessful();

		foreach ($fileURLs as $fileURL) {
			self::assertFileExists(public_path($fileURL));
		}
	}

	/**
	 * Feature 134 (FR-134-06): a missing file of an older version removes
	 * that variant only, never the photo.
	 */
	public function testZombieOfAnOlderVersionKeepsThePhoto(): void
	{
		$photo = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$originalFileURL = $this->dropUrlPrefix($photo['size_variants']['original']['url']);
		DB::table('size_variants')->where('photo_id', '=', $photo['id'])->update(['version' => 1]);
		// The encoded placeholder has no file: zombie removal always drops it, so it is left out.
		$file_backed = fn () => DB::table('size_variants')
			->where('photo_id', '=', $photo['id'])
			->whereNotIn('type', [SizeVariantType::ORIGINAL->value, SizeVariantType::PLACEHOLDER->value])
			->count();
		$others_before = $file_backed();

		\Safe\unlink(public_path($originalFileURL));

		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
			'--removeZombiePhotos' => 1,
		])
			->assertSuccessful();
		$this->app->terminate();

		self::assertSame(1, DB::table('photos')->where('id', '=', $photo['id'])->count());
		self::assertSame($others_before, $file_backed());
		self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $photo['id'])->where('type', '=', SizeVariantType::ORIGINAL->value)->count());
	}

	/**
	 * @param array<string,mixed> $photo
	 *
	 * @return string[]
	 */
	private function fileUrlsOf(array $photo): array
	{
		$urls = array_diff([
			$this->dropUrlPrefix($photo['size_variants']['original']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['medium2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['medium']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['small']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb2x']['url'] ?? null),
			$this->dropUrlPrefix($photo['size_variants']['thumb']['url'] ?? null),
		], [null]);
		self::assertNotEmpty($urls);

		return $urls;
	}
}
