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

namespace Tests\Feature_v3\Photo;

use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Versions\VersionShifter;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Enum\UserUploadTrustLevel;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LycheeVerify\Contract\Status;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 134 (FR-134-15 … 17, S-134-24 … 27, S-134-29, S-134-55): the version routes.
 */
class PhotoVersionRoutesTest extends BaseApiWithDataTest
{
	use RequireSE;

	private Album $album;
	private Photo $photo;
	private SizeVariant $older_original;
	private SizeVariant $older_raw;

	/** @var string[] */
	private array $written = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album)->create();
		// Version 1: original and thumb; version 2: original and its own RAW.
		$this->older_original = SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(1)->create(['width' => 800, 'height' => 600, 'filesize' => 1234]);
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::THUMB)->version(1)->create();
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(2)->create();
		$this->older_raw = SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::RAW)->version(2)->create();
	}

	protected function tearDown(): void
	{
		Storage::disk(StorageDiskType::LOCAL->value)->delete($this->written);
		Configs::set('photo_versioning_enabled', '0');
		$this->resetSe();
		parent::tearDown();
	}

	public function testTheOwnerListsTheVersionsCurrentFirst(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions");
		$this->assertOk($response);

		self::assertSame($this->photo->id, $response->json('photo_id'));
		self::assertSame([0, 1, 2], $response->json('versions.*.version'));
		self::assertSame([$this->originalId(0), $this->older_original->id, $this->originalId(2)], $response->json('versions.*.size_variant_id'));
		self::assertSame([true, false, false], $response->json('versions.*.is_current'));
		self::assertSame([false, false, true], $response->json('versions.*.has_raw'));
		self::assertSame([800, 600, 1234], [$response->json('versions.1.width'), $response->json('versions.1.height'), $response->json('versions.1.filesize')]);
		self::assertStringEndsWith("/api/v3/Photo/{$this->photo->id}/versions/1/thumb", $response->json('versions.1.thumb_url'));
		self::assertNull($response->json('versions.2.thumb_url'));
		// S-134-33: the current version has a medium; the older ones only an original.
		self::assertSame(['medium', 'original', 'original'], $response->json('versions.*.compare_variant'));
	}

	public function testAVideoHasNothingToCompare(): void
	{
		$this->photo->mime_type = 'video/mp4';
		$this->photo->save();

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions");
		$this->assertOk($response);

		// The key is there, null: a missing key would read as null too.
		$response->assertJsonStructure(['versions' => ['*' => ['compare_variant']]]);
		self::assertSame([null, null, null], $response->json('versions.*.compare_variant'));
	}

	public function testARawVersionWithoutMediumHasNothingToCompare(): void
	{
		$this->photo->mime_type = 'image/x-nikon-nef';
		$this->photo->save();

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions");
		$this->assertOk($response);

		self::assertSame(['medium', null, null], $response->json('versions.*.compare_variant'));
	}

	public function testAnAdminListsTheVersions(): void
	{
		$this->assertOk($this->actingAs($this->admin)->getJsonWithData("Photo/{$this->photo->id}/versions"));
	}

	public function testOthersCannotListTheVersions(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->getJsonWithData("Photo/{$this->photo->id}/versions"));
	}

	public function testGuestsCannotListTheVersions(): void
	{
		$this->assertUnauthorized($this->getJsonWithData("Photo/{$this->photo->id}/versions"));
	}

	/** S-134-45 (FR-134-20, Q-134-20 B): the owner, trusted, may upload a version while the setting is on. */
	public function testTheListTellsTheOwnerTheyMayUploadAVersion(): void
	{
		Configs::set('photo_versioning_enabled', '1');

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions");
		$this->assertOk($response);
		self::assertTrue($response->json('can_upload'));
	}

	/** S-134-45 */
	public function testTheListTellsAnAdminTheyMayUploadAVersion(): void
	{
		Configs::set('photo_versioning_enabled', '1');

		self::assertTrue($this->actingAs($this->admin)->getJsonWithData("Photo/{$this->photo->id}/versions")->json('can_upload'));
	}

	/** S-134-45 */
	public function testWithTheSettingOffTheListTellsNobodyMayUploadAVersion(): void
	{
		Configs::set('photo_versioning_enabled', '0');

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions");
		$this->assertOk($response);
		self::assertFalse($response->json('can_upload'));
	}

	/** S-134-45: `userMayUpload2` edits the photos of `album1` through a share, so lists them, but may not upload. */
	public function testTheListTellsASharedEditorTheyMayNotUploadAVersion(): void
	{
		Configs::set('photo_versioning_enabled', '1');
		$shared = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album1)->create();

		$response = $this->actingAs($this->userMayUpload2)->getJsonWithData("Photo/{$shared->id}/versions");
		$this->assertOk($response);
		self::assertFalse($response->json('can_upload'));
	}

	/** S-134-45 */
	public function testTheListTellsAnOwnerWhoseUploadsAreCheckedTheyMayNotUploadAVersion(): void
	{
		Configs::set('photo_versioning_enabled', '1');
		$this->userMayUpload1->upload_trust_level = UserUploadTrustLevel::CHECK;
		$this->userMayUpload1->save();

		self::assertFalse($this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions")->json('can_upload'));
	}

	public function testTheVersionsNeedSe(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->assertStatus($this->actingAs($this->userMayUpload1)->getJsonWithData("Photo/{$this->photo->id}/versions"), 402);
	}

	public function testTheOwnerDownloadsAFileOfAnOlderVersion(): void
	{
		$this->write($this->older_original, 'older-original-bytes');

		$response = $this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/1/original");

		$response->assertOk();
		self::assertSame('older-original-bytes', $response->streamedContent());
	}

	/** S-134-66: a RAW is never watermarked, and is served as it is. */
	public function testTheOwnerDownloadsTheRawOfAnOlderVersion(): void
	{
		$this->write($this->older_raw, 'older-raw-bytes');

		$response = $this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/2/raw");
		$response->assertOk();
		self::assertSame('older-raw-bytes', $response->streamedContent());

		Configs::set('watermark_enabled', '1');
		Configs::set('watermark_logged_in_users_enabled', '1');
		try {
			$response = $this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/2/raw");
			$response->assertOk();
			self::assertSame('older-raw-bytes', $response->streamedContent());
		} finally {
			Configs::set('watermark_enabled', '0');
			Configs::set('watermark_logged_in_users_enabled', '0');
		}
	}

	/**
	 * S-134-68: the number in the URL names another file after a delete, so
	 * a version's file is asked again on every read, never reused for an hour
	 * like `/Asset`.
	 */
	public function testAFileOfAVersionIsAskedAgainOnEveryRead(): void
	{
		$this->write($this->older_original, 'bytes-of-version-one');
		$this->write(SizeVariant::allVersions()->findOrFail($this->originalId(2)), 'bytes-of-version-two');
		$uri = "Photo/{$this->photo->id}/versions/1/original";

		$first = $this->actingAs($this->userMayUpload1)->getV3($uri);
		$first->assertOk();
		$cache_control = (string) $first->headers->get('Cache-Control');
		self::assertStringContainsString('no-cache', $cache_control);
		self::assertStringContainsString('private', $cache_control);
		self::assertStringNotContainsString('max-age', $cache_control);
		$etag = $first->headers->get('ETag');
		self::assertNotNull($etag);

		// Unchanged: the validators still spare the bytes.
		$this->actingAs($this->userMayUpload1)->getV3($uri, ['If-None-Match' => $etag])->assertStatus(304);

		// Version 2 takes the number of the deleted version 1.
		$this->assertNoContent($this->deleteVersion($this->older_original->id));
		$second = $this->actingAs($this->userMayUpload1)->getV3($uri, ['If-None-Match' => $etag]);
		$second->assertOk();
		self::assertSame('bytes-of-version-two', $second->streamedContent());
		self::assertNotSame($etag, $second->headers->get('ETag'));
	}

	public function testAMissingVersionOrVariantIsNotFound(): void
	{
		$this->assertNotFound($this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/9/original"));
		$this->assertNotFound($this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/2/thumb"));
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/1/placeholder"));
	}

	public function testOthersCannotDownloadAFileOfAVersion(): void
	{
		$this->write($this->older_original, 'older-original-bytes');

		$this->assertForbidden($this->actingAs($this->userMayUpload2)->getV3("Photo/{$this->photo->id}/versions/1/original"));
		// Without the right, a missing version answers the same as an existing one.
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->getV3("Photo/{$this->photo->id}/versions/9/original"));
	}

	public function testAFileOfAVersionNeedsSe(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->assertStatus($this->actingAs($this->userMayUpload1)->getV3("Photo/{$this->photo->id}/versions/1/original"), 402);
	}

	public function testOthersCannotRestoreOrDeleteAVersion(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->postJson('Photo::restoreVersion', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id, 'from_id' => null]));
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id]));
	}

	public function testRestoreAndDeleteNeedSe(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->assertStatus($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id, 'from_id' => null]), 402);
		$this->assertStatus($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id]), 402);
	}

	/** S-134-27 */
	public function testTheCurrentVersionIsNeitherRestoredNorDeleted(): void
	{
		$this->assertNotFound($this->restoreVersion($this->originalId(0)));
		$this->assertNotFound($this->deleteVersion($this->originalId(0)));
		self::assertSame([0, 1, 2], $this->versions());
	}

	/** Q-134-26: unknown, another photo's, not an original, pending. */
	public function testAnIdNamingNoOlderOriginalOfThePhotoIsNotFound(): void
	{
		$other = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album)->create();
		$other_older = SizeVariant::factory()->for_photo($other)->type(SizeVariantType::ORIGINAL)->version(1)->create();
		$older_thumb = SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->where('version', '=', 1)->where('type', '=', SizeVariantType::THUMB)->firstOrFail();
		$pending = SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(SizeVariant::PENDING_VERSION)->create();

		foreach ([PHP_INT_MAX, $other_older->id, $older_thumb->id, $pending->id] as $id) {
			$this->assertNotFound($this->restoreVersion($id));
			$this->assertNotFound($this->deleteVersion($id));
		}
		self::assertSame([SizeVariant::PENDING_VERSION, 0, 1, 2], $this->versions());
	}

	public function testTheVersionIsNamedByItsOriginal(): void
	{
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $this->photo->id, 'version' => 1, 'from_id' => null]));
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'version' => 1]));
		$this->assertUnprocessable($this->deleteVersion(0));
	}

	/** S-134-29 */
	public function testBusyFilesAnswerConflict(): void
	{
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(0));
		$lock = Cache::lock(PhotoFileLock::key($this->photo->id), 60);
		self::assertTrue($lock->get());

		try {
			$this->assertStatus($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id, 'from_id' => null]), 409);
			$this->assertStatus($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id]), 409);
		} finally {
			$lock->release();
		}
		self::assertSame([0, 1, 2], $this->versions());
	}

	/** S-134-27 */
	public function testDeletingAVersionMovesTheOnesAboveDown(): void
	{
		$version_two_original = SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->where('version', '=', 2)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'size_variant_id' => $this->older_original->id]));

		self::assertNull(SizeVariant::allVersions()->find($this->older_original->id));
		self::assertSame([0, 1], $this->versions());
		self::assertSame(1, SizeVariant::allVersions()->findOrFail($version_two_original->id)->version);
	}

	/**
	 * S-134-55: a list read before a new version arrived still names the
	 * version the user chose; the same delete sent again deletes nothing.
	 */
	public function testAStaleListDeletesTheChosenVersionOnly(): void
	{
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(SizeVariant::PENDING_VERSION)->create();
		resolve(VersionShifter::class)->promotePending($this->photo->id);
		self::assertSame(2, SizeVariant::allVersions()->findOrFail($this->older_original->id)->version);
		$version_one = $this->originalId(1);

		$this->assertNoContent($this->deleteVersion($this->older_original->id));

		self::assertNull(SizeVariant::allVersions()->find($this->older_original->id));
		self::assertSame(1, SizeVariant::allVersions()->findOrFail($version_one)->version);
		$this->assertNotFound($this->deleteVersion($this->older_original->id));
		self::assertSame([0, 1, 2], $this->versions());
	}

	private function restoreVersion(int $size_variant_id): TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $this->photo->id, 'size_variant_id' => $size_variant_id, 'from_id' => null]);
	}

	private function deleteVersion(int $size_variant_id): TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $this->photo->id, 'size_variant_id' => $size_variant_id]);
	}

	private function originalId(int $version): int
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->where('version', '=', $version)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail()->id;
	}

	/**
	 * @return int[]
	 */
	private function versions(): array
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->distinct()->orderBy('version')->pluck('version')->map(fn ($v): int => (int) $v)->all();
	}

	private function write(SizeVariant $variant, string $bytes): void
	{
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, $bytes);
		$this->written[] = $variant->short_path;
	}
}
