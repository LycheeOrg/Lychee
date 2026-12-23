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

use App\Actions\Photo\Versions\VersionChecksums;
use App\Actions\Photo\WriteRating;
use App\Actions\Photo\XmpData\ApplyXmpMapping;
use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Jobs\EmbedMetadataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use App\Models\PhotoRating;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 132, FR-132-03, FR-132-04 (ADR-132-01): the XMP rating and colour
 * label become Lychee values at import, on every edition and whatever the
 * Feature 129 switches (S-132-04 … 09, 11).
 */
class ImportXmpMappingTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('xmp_import_rating', true);
		Configs::set('xmp_import_colour_label', true);
		Configs::set('rating_enabled', true);
		Configs::set('embed_metadata_in_files_enabled', false);
		parent::tearDown();
	}

	public function testRatingBecomesTheOwnersRatingWithoutEmbedding(): void
	{
		Configs::set('embed_metadata_in_files_enabled', true);
		Queue::fake([EmbedMetadataJob::class]);

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);

		self::assertSame(4, $this->ownerRating($photo));
		self::assertSame('4.0000', $photo->rating_avg);
		self::assertSame(1, $photo->statistics->rating_count);
		Queue::assertNotPushed(EmbedMetadataJob::class);
	}

	public function testRejectRejectsThePhotoInItsAlbum(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED, $this->album1->id);

		self::assertSame(CullStatus::REJECTED->value, $this->row($photo)->cull_status);
		self::assertNull($this->ownerRating($photo));
	}

	/**
	 * S-132-08: without a regular album there is no row to label or reject.
	 */
	public function testUnsortedGetsNoRejectAndNoLabel(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED, null);

		self::assertSame(0, DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->count());
		self::assertNull($this->ownerRating($photo));
	}

	public function testRatingSettingOffWritesNoRatingAndNoReject(): void
	{
		Configs::set('xmp_import_rating', false);

		$rated = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);
		$rejected = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED, $this->album1->id);

		self::assertNull($this->ownerRating($rated));
		self::assertSame(CullStatus::UNFLAGGED->value, $this->row($rejected)->cull_status);
	}

	/**
	 * D5: stars need `rating_enabled`, a reject does not.
	 */
	public function testRatingsOffSkipsStarsButNotTheReject(): void
	{
		Configs::set('rating_enabled', false);

		$rated = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);
		$rejected = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED, $this->album1->id);

		self::assertNull($this->ownerRating($rated));
		self::assertSame(CullStatus::REJECTED->value, $this->row($rejected)->cull_status);
	}

	/**
	 * ADR-132-01: labels are written without Pro and with culling off.
	 */
	public function testLabelIsWrittenOnEveryEditionWithCullingOff(): void
	{
		Configs::set('culling_enabled', false);

		$red = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);
		$purple = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED, $this->album1->id);

		self::assertSame('red', $this->row($red)->colour_label);
		self::assertSame('purple', $this->row($purple)->colour_label);
	}

	public function testLabelSettingOffWritesNoLabel(): void
	{
		Configs::set('xmp_import_colour_label', false);

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);

		self::assertNull($this->row($photo)->colour_label);
		self::assertSame(4, $this->ownerRating($photo), 'the rating does not depend on the label setting');
	}

	public function testLocalisedAndUnknownLabels(): void
	{
		$photo = $this->photo1;
		$this->apply($photo, null, 'Rouge');
		self::assertSame('red', $this->row($photo)->colour_label);

		$other = $this->photo1b;
		$this->apply($other, null, 'To Do');
		self::assertNull($this->row($other)->colour_label);
	}

	public function testZeroRatingIsIgnored(): void
	{
		$this->apply($this->photo1, 0, null);

		self::assertNull($this->ownerRating($this->photo1));
		self::assertSame(CullStatus::UNFLAGGED->value, $this->row($this->photo1)->cull_status);
	}

	/**
	 * D6: values already there are never overwritten.
	 */
	public function testExistingValuesAreKept(): void
	{
		$photo = $this->photo1;
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['colour_label' => 'blue', 'cull_status' => CullStatus::PICKED->value]);
		resolve(WriteRating::class)->do($photo, $photo->owner_id, 2);

		$this->apply($photo, 5, 'Red');
		$this->apply($photo, -1, null);

		self::assertSame('blue', $this->row($photo)->colour_label);
		self::assertSame(CullStatus::PICKED->value, $this->row($photo)->cull_status);
		self::assertSame(2, $this->ownerRating($photo));
	}

	/**
	 * NFR-132-01: each step stands alone, and none costs the photo.
	 */
	public function testAFailingRatingKeepsThePhotoAndTheLabel(): void
	{
		$this->mock(WriteRating::class, fn ($mock) => $mock->shouldReceive('fill')->andThrow(new \RuntimeException('deadlock')));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL, $this->album1->id);

		self::assertNull($this->ownerRating($photo));
		self::assertSame('red', $this->row($photo)->colour_label);
	}

	/**
	 * S-132-03 (Q-132-06 A): a server import reads the `.xmp` sidecar next to
	 * the image; it wins over the XMP embedded in it (3 stars, yellow, -0.61).
	 */
	public function testServerImportReadsTheSidecar(): void
	{
		$this->admin->server_path = '/';
		$this->admin->save();

		$response = $this->actingAs($this->admin)->postJson('/Import', [
			'directories' => [base_path(TestConstants::SAMPLE_DIR_XMP_SIDECAR)],
			'delete_imported' => false,
			'import_via_symlink' => false,
			'skip_duplicates' => false,
			'resync_metadata' => false,
			'delete_missing_photos' => false,
			'delete_missing_albums' => false,
			'album_id' => null,
		]);
		$this->assertCreated($response);

		$photo = Photo::query()->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path(TestConstants::SAMPLE_FILE_XMP_SIDECAR_IMAGE))))->sole();
		$album_id = DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->value(PA::ALBUM_ID);

		self::assertSame(2, $this->ownerRating($photo));
		self::assertSame('blue', DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album_id)->value('colour_label'));
		self::assertSame('+1.50', PhotoLightroomEdit::query()->find($photo->id)?->settings['Exposure2012']);
	}

	private function uploadSample(string $sample, ?string $album_id): Photo
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $album_id);
		$this->assertCreated($response);

		return Photo::query()->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path($sample))))->sole();
	}

	private function apply(Photo $photo, ?int $rating, ?string $label): void
	{
		resolve(ApplyXmpMapping::class)->do($photo, $rating, $label, [$this->album1->id], map_rating: true, map_label: true);
	}

	private function ownerRating(Photo $photo): ?int
	{
		return PhotoRating::query()->where('photo_id', '=', $photo->id)->where('user_id', '=', $photo->owner_id)->value('rating');
	}

	private function row(Photo $photo): object
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $this->album1->id)->sole();
	}
}
