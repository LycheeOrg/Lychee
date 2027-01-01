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

namespace Tests\ImageProcessing\Commands;

use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Face;
use App\Models\Track;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
	 * Feature 141 (FR-141-01, S-141-01): a watermarked copy is not an orphan.
	 */
	public function testKeepsWatermarkedCopies(): void
	{
		$path = 'medium/ghostbuster-watermarked.jpg';
		self::assertSame(1, DB::table('size_variants')
			->where('photo_id', '=', $this->photo1->id)
			->where('type', '=', SizeVariantType::MEDIUM->value)
			->update(['short_path_watermarked' => $path]));

		$this->assertKeptNextToAnOrphan($path);
	}

	/**
	 * Feature 141 (FR-141-02, S-141-02): an album track is not an orphan.
	 */
	public function testKeepsTrackFiles(): void
	{
		$track = Track::factory()->for_album($this->album1)->create();

		$this->assertKeptNextToAnOrphan($track->file_name);
	}

	/**
	 * Feature 141 (FR-141-03, S-141-03): a face crop is not an orphan.
	 */
	public function testKeepsFaceCrops(): void
	{
		Face::factory()->for_photo($this->photo1)->create(['crop_token' => 'abcdefghijklmnopqrstuvwx']);
		$without_face = 'faces/ab/cd/abcdwithoutface.jpg';
		Storage::disk(StorageDiskType::LOCAL->value)->put($without_face, 'orphan');

		$this->assertKeptNextToAnOrphan('faces/ab/cd/abcdefghijklmnopqrstuvwx.jpg');
		self::assertFalse(Storage::disk(StorageDiskType::LOCAL->value)->exists($without_face));
	}

	/**
	 * Feature 146 (FR-146-12, S-146-12): a site image held by a setting is not an orphan.
	 */
	public function testKeepsSiteImages(): void
	{
		$name = 'abcdefghijklmnopqrstuvwx.png';
		self::assertSame(1, DB::table('configs')->where('key', '=', 'site_logo')->update(['value' => 'site:' . $name]));

		$this->assertKeptNextToAnOrphan('site/' . $name);
	}

	/**
	 * Feature 146 (FR-146-12): a site image saved between the first check and the locked
	 * second check stays, and the summary does not count it as deleted.
	 */
	public function testSiteImageSavedDuringTheRunIsNotCounted(): void
	{
		$name = 'abcdefghijklmnopqrstuvwx.png';
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		$disk->put('site/' . $name, 'saved meanwhile');
		$disk->put('orphan-' . $name, 'orphan'); // outside site/: no transaction of its own
		$saved = false;
		Event::listen(TransactionBeginning::class, function () use ($name, &$saved): void {
			if (!$saved) {
				$saved = true;
				DB::table('configs')->where('key', '=', 'site_logo')->update(['value' => 'site:' . $name]);
			}
		});

		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
		])
			->expectsOutput('1 files have been deleted.')
			->assertSuccessful();

		$kept = $disk->exists('site/' . $name);
		$disk->delete('site/' . $name);
		self::assertTrue($kept, 'the saved site image was removed');
		self::assertFalse($disk->exists('orphan-' . $name), 'the orphan was kept');
	}

	/**
	 * Feature 141 (NFR-141-02): the per-file lookups of files in use read an index.
	 */
	public function testLookupColumnsAreIndexed(): void
	{
		self::assertTrue(Schema::hasIndex('size_variants', ['short_path_watermarked']));
		self::assertTrue(Schema::hasIndex('tracks', ['file_name']));
		self::assertTrue(Schema::hasIndex('faces', ['crop_token']));
	}

	/**
	 * Feature 141 (S-141-04): the file in use stays, a real orphan next to it goes.
	 */
	private function assertKeptNextToAnOrphan(string $path): void
	{
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		$orphan = dirname($path) . '/orphan-' . basename($path);
		$disk->put($path, 'in use');
		$disk->put($orphan, 'orphan');

		$this->artisan(self::COMMAND, [
			'--dryrun' => 0,
		])
			->assertSuccessful();

		$kept = $disk->exists($path);
		$disk->delete($path);
		self::assertTrue($kept, $path . ' was removed');
		self::assertFalse($disk->exists($orphan), $orphan . ' was kept');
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
