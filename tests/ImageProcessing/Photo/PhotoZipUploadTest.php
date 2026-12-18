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

namespace Tests\ImageProcessing\Photo;

use App\Exceptions\ZipInvalidException;
use App\Models\Configs;
use Illuminate\Support\Facades\Storage;
use function Safe\unlink;
use Symfony\Component\HttpFoundation\Response;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

class PhotoZipUploadTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		// Force the queue to be synchronous for testing
		config(['queue.default' => 'sync']);
	}

	protected function tearDown(): void
	{
		try {
			unlink(TestConstants::SAMPLE_TEST_ZIP);
		} catch (\Throwable) {
			// Nothing to do
		}

		$this->resetSe();
		parent::tearDown();
	}

	public function testZipExtract(): void
	{
		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->addFile(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, 'sunset.jpg');
		$zip->close();

		if (!file_exists(TestConstants::SAMPLE_TEST_ZIP)) {
			$this->fail('Did not create zip file for testing.');
		}

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertCreated($response);

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::albums', ['album_id' => $this->album5->id]);
		$this->assertOk($response);
		$created_id = $response->json('data.0.id');
		$response->assertJsonPath('data.0.title', 'test_photos');

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::photos', ['album_id' => $created_id]);
		$this->assertOk($response);
		$response->assertJsonCount(2, 'photos');
		$response->assertJsonPath('photos.0.title', 'night');
		$response->assertJsonPath('photos.1.title', 'sunset');
	}

	public function testZipExtractInFolders(): void
	{
		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night/night.jpg');
		$zip->addFile(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, 'sunset/sunset.jpg');
		$zip->close();

		if (!file_exists(TestConstants::SAMPLE_TEST_ZIP)) {
			$this->fail('Did not create zip file for testing.');
		}

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertCreated($response);

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::albums', ['album_id' => $this->album5->id]);
		$this->assertOk($response);
		$response->assertJsonCount(2, 'data');
		$albums = $response->json('data');
		$idx_night = array_search('night', array_column($albums, 'title'), true);
		$idx_sunset = array_search('sunset', array_column($albums, 'title'), true);
		$this->assertIsInt($idx_night);
		$this->assertIsInt($idx_sunset);
		$id_night = $albums[$idx_night]['id'];
		$id_sunset = $albums[$idx_sunset]['id'];

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::photos', ['album_id' => $id_night]);
		$this->assertOk($response);
		$response->assertJsonCount(1, 'photos');
		$response->assertJsonPath('photos.0.title', 'night');

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::photos', ['album_id' => $id_sunset]);
		$this->assertOk($response);
		$response->assertJsonCount(1, 'photos');
		$response->assertJsonPath('photos.0.title', 'sunset');
	}

	public function testBadZipExtract(): void
	{
		// $this->expectException(ZipInvalidException::class);

		// Create a bad zip file
		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, '../night.jpg');
		$zip->addFile(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, '/sunset.jpg');
		$zip->close();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);
	}

	public function testZipBombRejectedByMaxFileSize(): void
	{
		// Force an unreasonably tiny per-file limit so a normal sample image trips it.
		Configs::set('zip_bomb_max_file_size', '1B');

		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->close();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);
	}

	public function testZipBombRejectedByMaxTotalSize(): void
	{
		// Force an unreasonably tiny total-size limit so a normal sample image trips it.
		Configs::set('zip_bomb_max_total_size', '1B');

		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->close();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);
	}

	public function testZipBombRejectedByMaxEntries(): void
	{
		Configs::set('zip_bomb_max_entries', '1');

		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->addFile(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, 'sunset.jpg');
		$zip->close();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);
	}

	/**
	 * @return string[] the currently-present *.zip paths on the 'image-jobs' disk
	 */
	private function currentImageJobZips(): array
	{
		return array_values(array_filter(
			Storage::disk('image-jobs')->allFiles(),
			fn (string $path): bool => str_ends_with(strtolower($path), '.zip')
		));
	}

	public function testZipBombDeletesRejectedFileByDefault(): void
	{
		Configs::set('zip_bomb_max_file_size', '1B');

		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->close();

		$zips_before = $this->currentImageJobZips();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);

		// The rejected upload must not leave a new *.zip file behind.
		self::assertEquals($zips_before, $this->currentImageJobZips());
	}

	public function testZipBombKeepsRejectedFileWhenDeletionDisabled(): void
	{
		Configs::set('zip_bomb_max_file_size', '1B');
		Configs::set('zip_bomb_delete_rejected_file', '0');

		$zip = new \ZipArchive();
		if ($zip->open(TestConstants::SAMPLE_TEST_ZIP, \ZipArchive::CREATE) !== true) {
			$this->fail('Could not create zip file for testing.');
		}
		$zip->addFile(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$zip->close();

		$zips_before = $this->currentImageJobZips();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_TEST_ZIP, album_id: $this->album5->id);
		$this->assertStatus($response, Response::HTTP_I_AM_A_TEAPOT);

		$new_zips = array_diff($this->currentImageJobZips(), $zips_before);
		self::assertCount(1, $new_zips);

		// Clean up the file this test deliberately left behind.
		Storage::disk('image-jobs')->delete(array_values($new_zips)[0]);
	}
}