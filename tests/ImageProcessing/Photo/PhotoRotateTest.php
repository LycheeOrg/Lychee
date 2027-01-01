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

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Versions\VersionChecksums;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\CullStatus;
use App\Enum\SizeVariantType;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Configs;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequiresImageHandler;

class PhotoRotateTest extends BaseApiWithDataTest
{
	use RequiresImageHandler;

	public function testRotatePhotoForbidden(): void
	{
		$this->setUpRequiresImagick();

		$response = $this->postJson('Photo::rotate', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Photo::rotate', [
			'photo_id' => $this->photo1->id,
			'direction' => 1,
			'from_id' => $this->album1->id,
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::rotate', [
			'photo_id' => $this->photo1->id,
			'direction' => 1,
			'from_id' => $this->album1->id,
		]);
		$this->assertForbidden($response);

		Configs::set('editor_enabled', false);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
			'photo_id' => $this->photo1->id,
			'direction' => 1,
			'from_id' => $this->album1->id,
		]);
		$this->assertStatus($response, 412);

		$this->tearDownRequiresImageHandler();
	}

	public function testRotatePhotoAuthorizeGd(): void
	{
		$this->setUpRequiresGD();

		Configs::set('editor_enabled', true);

		$this->rotate();

		Configs::set('editor_enabled', false);

		$this->tearDownRequiresImageHandler();
	}

	public function testRotatePhotoAuthorizeInagick(): void
	{
		$this->setUpRequiresImagick();
		Configs::set('editor_enabled', true);

		$this->rotate();

		Configs::set('editor_enabled', false);

		$this->tearDownRequiresImageHandler();
	}

	/**
	 * S-112-20: rotating a photo whose original is sold works. The photo gets
	 * a new original; the sold one keeps its row and file, detached, and the
	 * order item still points at it.
	 */
	public function testRotatePhotoWithSoldOriginal(): void
	{
		$this->setUpRequiresGD();
		Configs::set('editor_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $this->album1->id, filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);
		$photo_id = DB::table('photo_album')
			->where('album_id', '=', $this->album1->id)
			->whereNotIn('photo_id', [$this->photo1->id, $this->photo1b->id])
			->value('photo_id');
		self::assertNotNull($photo_id);

		/** @var SizeVariant $sold */
		$sold = SizeVariant::query()->where('photo_id', $photo_id)->where('type', SizeVariantType::ORIGINAL)->firstOrFail();
		$order = Order::factory()->create(['user_id' => $this->userMayUpload2->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo_id,
			'size_variant_id' => $sold->id,
			'title' => 'sold',
		]);

		try {
			$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
				'photo_id' => $photo_id,
				'direction' => 1,
				'from_id' => $this->album1->id,
			]);
			$this->assertStatus($response, 201);

			$new_original = SizeVariant::query()->where('photo_id', $photo_id)->where('type', SizeVariantType::ORIGINAL)->first();
			self::assertNotNull($new_original);
			self::assertNotSame($sold->id, $new_original->id);
			$this->assertDatabaseHas('size_variants', ['id' => $sold->id, 'photo_id' => null]);
			$this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'size_variant_id' => $sold->id]);
			self::assertTrue(Storage::disk($sold->storage_disk->value)->exists($sold->short_path));
		} finally {
			Storage::disk($sold->storage_disk->value)->delete($sold->short_path);
			Configs::set('editor_enabled', false);
			$this->tearDownRequiresImageHandler();
		}
	}

	/**
	 * S-136-14, FR-136-05 (Q-136-05 A): an upright phone picture (EXIF
	 * orientation not 1) is stored re-encoded, so the same file with one byte
	 * added gets the same stored hash and files of its own. Rotating and then
	 * deleting the second photo leaves the first one as it was.
	 */
	public function testRotatingAPhotoWithTheSameStoredHashLeavesTheOtherUsersPhoto(): void
	{
		$this->assertRotatingTheCopyLeavesTheFirstPhoto($this->userMayUpload2, $this->album2->id);
	}

	/** S-136-14: the same when both photos have one owner. */
	public function testRotatingAPhotoWithTheSameStoredHashLeavesTheOwnersOtherPhoto(): void
	{
		$this->assertRotatingTheCopyLeavesTheFirstPhoto($this->userMayUpload1, $this->album1->id);
	}

	private function assertRotatingTheCopyLeavesTheFirstPhoto(User $copier, string $copier_album_id): void
	{
		$this->setUpRequiresGD();
		Configs::set('editor_enabled', true);
		$sample = TestConstants::SAMPLE_FILE_ORIENTATION_90;
		$copy = \Safe\file_get_contents(base_path($sample)) . "\0";

		try {
			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $this->album1->id, filename: $sample));
			$this->assertCreated($this->actingAs($copier)->upload('Photo', data: [
				'album_id' => $copier_album_id,
				'file' => self::uploadedCopy($copy),
				'file_last_modified_time' => 1678824303000,
				'file_name' => 'copy.jpg',
				'uuid_name' => '',
				'extension' => '',
				'chunk_number' => 1,
				'total_chunks' => 1,
			]));
			$first = $this->photoReceivedAs(\Safe\sha1_file(base_path($sample)));
			$second = $this->photoReceivedAs(sha1($copy));

			// The premise: one stored hash, two sets of files.
			self::assertSame($first->checksum, $second->checksum, 'both uploads are stored re-encoded to the same pixels');
			self::assertNotSame($first->size_variants->getOriginal()->short_path, $second->size_variants->getOriginal()->short_path);
			$before = $this->filesOf($first->id);
			self::assertNotSame([], $before);
			$this->assertFilesExist($before);

			$response = $this->actingAs($copier)->postJson('Photo::rotate', [
				'photo_id' => $second->id,
				'direction' => 1,
				'from_id' => $copier_album_id,
			]);
			$this->assertStatus($response, 201);

			self::assertSame($before, $this->filesOf($first->id), 'the first photo keeps its rows');
			self::assertSame($first->checksum, Photo::query()->findOrFail($first->id)->checksum);
			$this->assertFilesExist($before);

			$rotated = $this->filesOf($second->id);
			$response = $this->actingAs($copier)->deleteJson('Photo', ['photo_ids' => [$second->id], 'from_id' => $copier_album_id]);
			$this->assertNoContent($response);

			// The purge and its file jobs ran after the response: the second photo's files are gone.
			self::assertFalse(Photo::query()->whereKey($second->id)->exists());
			foreach ($rotated as $path) {
				self::assertFalse(Storage::disk('images')->exists($path), $path . ' of the deleted photo');
			}
			self::assertSame($before, $this->filesOf($first->id));
			$this->assertFilesExist($before);
		} finally {
			Configs::set('editor_enabled', false);
			$this->tearDownRequiresImageHandler();
		}
	}

	/**
	 * S-136-15, FR-136-09: a photo whose rows name another photo's files, as
	 * older Lychee versions made them. Rotating the other photo gives it new
	 * files; this one keeps its rows, and the files they name stay on disk.
	 */
	public function testRotatingOnePhotoOfAPairSharingFilesLeavesTheOtherItsFiles(): void
	{
		$this->setUpRequiresGD();
		Configs::set('editor_enabled', true);

		try {
			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $this->album1->id, filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE));
			$rotated = $this->photoReceivedAs(\Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
			$shared = $this->filesOf($rotated->id);
			$twin = Photo::factory()->owned_by($this->userMayUpload2)->in($this->album2)->create();
			DB::table('size_variants')->where('photo_id', '=', $twin->id)->delete();
			foreach (DB::table('size_variants')->where('photo_id', '=', $rotated->id)->where('type', '!=', SizeVariantType::PLACEHOLDER)->get() as $row) {
				$copy = (array) $row;
				unset($copy['id']);
				$copy['photo_id'] = $twin->id;
				DB::table('size_variants')->insert($copy);
			}
			$twin_files = $this->filesOf($twin->id);
			self::assertEqualsCanonicalizing(array_values($shared), array_values($twin_files));

			$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
				'photo_id' => $rotated->id,
				'direction' => 1,
				'from_id' => $this->album1->id,
			]);
			$this->assertStatus($response, 201);

			self::assertSame([], array_values(array_intersect($shared, $this->filesOf($rotated->id))), 'the rotated photo has new files');
			self::assertSame($twin_files, $this->filesOf($twin->id));
			$this->assertFilesExist($twin_files);
		} finally {
			Configs::set('editor_enabled', false);
			$this->tearDownRequiresImageHandler();
		}
	}

	private static function uploadedCopy(string $bytes): UploadedFile
	{
		$path = \Safe\tempnam(sys_get_temp_dir(), 'lychee');
		\Safe\file_put_contents($path, $bytes);

		return new UploadedFile($path, 'copy.jpg', TestConstants::MIME_TYPE_IMG_JPEG, UPLOAD_ERR_OK, true);
	}

	private function photoReceivedAs(string $received): Photo
	{
		return Photo::query()->whereIn('id', resolve(VersionChecksums::class)->photosWith($received))->sole();
	}

	/**
	 * @return array<int,string> size variant id → short path of the photo's files (the placeholder is encoded into its row)
	 */
	private function filesOf(string $photo_id): array
	{
		return SizeVariant::query()
			->where('photo_id', '=', $photo_id)
			->where('type', '!=', SizeVariantType::PLACEHOLDER)
			->orderBy('id')
			->pluck('short_path', 'id')
			->all();
	}

	/**
	 * @param array<int,string> $paths
	 */
	private function assertFilesExist(array $paths): void
	{
		foreach ($paths as $path) {
			self::assertTrue(Storage::disk('images')->exists($path), $path . ' is missing');
		}
	}

	private function rotate(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album', [
			'parent_id' => $this->subAlbum1->id,
			'title' => 'test',
		]);
		self::assertEquals(200, $response->getStatusCode());
		$new_album_id = $response->getOriginalContent();

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $new_album_id, filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', [
			'grants_highlight' => false,
			'grants_cull' => false,
			'user_ids' => [$this->userMayUpload2->id],
			'group_ids' => [],
			'album_ids' => [$new_album_id],
			'grants_edit' => true,
			'grants_move' => true,
			'grants_delete' => true,
			'grants_download' => true,
			'grants_full_photo_access' => true,
			'grants_upload' => true,
		]);
		$this->assertOk($response);

		$response = $this->actingAs($this->userMayUpload2)->getJsonWithData('Album::photos', ['album_id' => $new_album_id]);
		$this->assertOk($response);
		$id1 = $response->json('photos.0.id');

		// Feature 129, FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$response = $this->actingAs($this->userMayUpload2)->postJson('Photo::rotate', [
			'photo_id' => $id1,
			'direction' => 1,
			'from_id' => $new_album_id,
		]);
		Configs::set('culling_enabled', false);
		$this->assertStatus($response, 201);
		// Feature 129, Q-129-29: the editor is a curator of the album, so reads its row.
		$response->assertJsonPath('cull_status', CullStatus::UNFLAGGED->value);
	}

	/**
	 * Feature 126 (FR-126-15, S-126-27): a rotation waits for the other
	 * writers of the photo's files and answers 409 when they hold them too long.
	 */
	public function testRotateAnswersConflictWhileTheFilesAreLocked(): void
	{
		$this->setUpRequiresGD();
		Configs::set('editor_enabled', true);
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(wait_seconds: 0));

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $this->album1->id, filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);
		$photo_id = DB::table('photo_album')
			->where('album_id', '=', $this->album1->id)
			->whereNotIn('photo_id', [$this->photo1->id, $this->photo1b->id])
			->value('photo_id');
		$original = SizeVariant::query()->where('photo_id', $photo_id)->where('type', SizeVariantType::ORIGINAL)->firstOrFail();
		$lock = Cache::lock(PhotoFileLock::key($photo_id), PhotoFileLock::EXPIRES_SECONDS);
		self::assertTrue($lock->get());

		try {
			$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
				'photo_id' => $photo_id,
				'direction' => 1,
				'from_id' => $this->album1->id,
			]);
			$this->assertStatus($response, 409);

			$after = SizeVariant::query()->where('photo_id', $photo_id)->where('type', SizeVariantType::ORIGINAL)->firstOrFail();
			self::assertSame([$original->id, $original->short_path, $original->width], [$after->id, $after->short_path, $after->width]);
		} finally {
			$lock->release();
			Configs::set('editor_enabled', false);
			$this->tearDownRequiresImageHandler();
		}
	}

	/**
	 * Feature 138, FR-138-05 (S-138-11): a rotated photo no longer holds the
	 * file whose Content Credentials were checked; the verdict is kept.
	 */
	public function testRotateFlagsTheContentCredentialsAsModified(): void
	{
		$this->setUpRequiresGD();
		Configs::set('editor_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', album_id: $this->album1->id, filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);
		$photo_id = Photo::query()->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE))))->sole()->id;
		$before = Photo::query()->findOrFail($photo_id)->size_variants->getOriginal()->id;
		resolve(SaveC2paVerdict::class)->do($before, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
			'photo_id' => $photo_id,
			'direction' => 1,
			'from_id' => $this->album1->id,
		]);
		$this->assertStatus($response, 201);

		// D16: every variant was re-created; the verdict moved to the new original.
		$after = Photo::query()->findOrFail($photo_id)->size_variants->getOriginal()->id;
		self::assertNotSame($before, $after);
		self::assertNull(PhotoC2pa::query()->find($before));
		$row = PhotoC2pa::query()->findOrFail($after);
		self::assertTrue($row->is_file_modified);
		self::assertTrue($row->is_upload_check);
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);

		Configs::set('editor_enabled', false);
		$this->tearDownRequiresImageHandler();
	}
}
