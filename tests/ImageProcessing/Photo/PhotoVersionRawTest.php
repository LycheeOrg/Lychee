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

use App\Actions\Photo\Convert\RawToJpeg;
use App\Actions\Photo\Create;
use App\DTO\ImportMode;
use App\Enum\SizeVariantType;
use App\Enum\UserUploadTrustLevel;
use App\Exceptions\PhotoResyncedException;
use App\Exceptions\PhotoSkippedException;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryJobFile;
use App\Models\Album;
use App\Models\Configs;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;
use Tests\Traits\RequiresImageHandler;

/**
 * Feature 134 (FR-134-05, Q-134-01, S-134-11, S-134-12): the RAW variant
 * stays current when the new version has none. HEIC is a convertible RAW
 * format: it is stored as RAW next to a JPEG original.
 */
class PhotoVersionRawTest extends BaseApiWithDataTest
{
	use RequireSE;
	use RequiresImageHandler;

	private Album $album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
		$this->requireSe();
		Configs::set('photo_versioning_enabled', '1');
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		Configs::set('photo_versioning_enabled', '0');
		$this->resetSe();
		$this->tearDownRequiresImageHandler();
		parent::tearDown();
	}

	public function testAnExportKeepsTheRawCurrent(): void
	{
		$photo_id = $this->uploadFirst();
		$raw = $this->variantOf($photo_id, SizeVariantType::RAW, 0);
		$converted = $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 0);

		$this->uploadNamed(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'DSC1.jpg');

		self::assertSame([$photo_id], $this->photoIds());
		self::assertSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 0)->id);
		self::assertSame($converted->id, $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 1)->id);
		self::assertSame(1280, $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 0)->width);
		self::assertSame(0, SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->where('version', '=', 1)->where('type', '=', SizeVariantType::RAW)->count());
	}

	public function testANewRawShiftsTheCurrentOne(): void
	{
		$photo_id = $this->uploadFirst();
		$raw = $this->variantOf($photo_id, SizeVariantType::RAW, 0);

		$this->uploadNamed(TestConstants::SAMPLE_FILE_HEIF, 'DSC1.heic');

		self::assertSame([$photo_id], $this->photoIds());
		self::assertSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 1)->id);
		self::assertNotSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 0)->id);
	}

	/** Feature 136, S-136-11 (Q-136-01 B): the RAW variant has a row with the hash of the RAW file as uploaded. */
	public function testTheRawVariantKeepsTheHashOfTheRawFile(): void
	{
		$photo_id = $this->uploadFirst();
		$hash = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_HEIC));

		$row = DB::table('photo_version_checksums')->where('size_variant_id', '=', $this->variantOf($photo_id, SizeVariantType::RAW, 0)->id)->first();

		self::assertNotNull($row);
		self::assertSame([$hash, $hash], [$row->checksum, $row->original_checksum]);
	}

	/** Feature 136, S-136-11: the same RAW is a duplicate by its own hash, whatever its conversion gives. */
	public function testTheSameRawIsADuplicateByItsOwnHash(): void
	{
		$photo_id = $this->uploadFirst();
		// As if the converter gave other bytes this time: the original's pair matches nothing.
		DB::table('photo_version_checksums')
			->where('size_variant_id', '=', $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 0)->id)
			->update(['checksum' => str_repeat('a', 40), 'original_checksum' => str_repeat('b', 40)]);
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo_count = DB::table('photos')->count();

		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_HEIC, album_id: $album_b->id, file_name: 'other.heic'));

		self::assertSame($photo_count, DB::table('photos')->count(), 'no new photo');
		self::assertSame([$photo_id], DB::table('photo_album')->where('album_id', '=', $album_b->id)->pluck('photo_id')->all());
	}

	/** Feature 136, S-136-12 (Q-136-03 B): a RAW already in the library is recognised before it is converted. */
	public function testAKnownRawIsNotConvertedAgain(): void
	{
		$photo_id = $this->uploadFirst();
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$calls = $this->spyOnTheConverter();

		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_HEIC, album_id: $album_b->id, file_name: 'other.heic'));

		self::assertSame(0, $calls->count, 'no conversion for a duplicate');
		self::assertSame([$photo_id], DB::table('photo_album')->where('album_id', '=', $album_b->id)->pluck('photo_id')->all());
	}

	/** Feature 136, S-136-12: a resync reads the metadata of the converted file, so it converts first as before. */
	public function testAKnownRawIsConvertedForAResync(): void
	{
		$this->uploadFirst();
		$calls = $this->spyOnTheConverter();
		$create = new Create(new ImportMode(skip_duplicates: true, resync_metadata: true), $this->userMayUpload1->id, UserUploadTrustLevel::TRUSTED);

		try {
			$create->add(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_HEIC)), $this->album);
			self::fail('A duplicate is skipped or resynced.');
		} catch (PhotoSkippedException|PhotoResyncedException) {
			self::assertSame(1, $calls->count);
		}
	}

	/**
	 * @return object{count:int} how often the RAW converter ran from now on
	 */
	private function spyOnTheConverter(): object
	{
		$calls = new \stdClass();
		$calls->count = 0;
		$this->app->instance(RawToJpeg::class, new readonly class(resolve(ConfigManager::class), $calls) extends RawToJpeg {
			public function __construct(ConfigManager $config_manager, private \stdClass $calls)
			{
				parent::__construct($config_manager);
			}

			public function handle(NativeLocalFile $source_file): TemporaryJobFile
			{
				$this->calls->count++;

				return parent::handle($source_file);
			}
		});

		return $calls;
	}

	private function uploadFirst(): string
	{
		$this->uploadNamed(TestConstants::SAMPLE_FILE_HEIC, 'DSC1.heic');
		$ids = $this->photoIds();
		self::assertCount(1, $ids);
		$raw = SizeVariant::query()->where('photo_id', '=', $ids[0])->where('type', '=', SizeVariantType::RAW)->first();
		if ($raw === null) {
			self::markTestSkipped('This ImageMagick cannot convert HEIC: no RAW variant to version.');
		}

		return $ids[0];
	}

	private function uploadNamed(string $sample, string $name): void
	{
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album->id, file_name: $name));
	}

	/**
	 * @return string[]
	 */
	private function photoIds(): array
	{
		return DB::table('photo_album')->where('album_id', '=', $this->album->id)->pluck('photo_id')->all();
	}

	private function variantOf(string $photo_id, SizeVariantType $type, int $version): SizeVariant
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->where('type', '=', $type)->where('version', '=', $version)->firstOrFail();
	}
}
