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
use App\Enum\C2paState;
use App\Http\Resources\C2pa\C2paResource;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paReport;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Repositories\ConfigManager;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequiresC2patool;

/**
 * Feature 138, FR-138-04, FR-138-16 (S-138-01, S-138-04): an upload through
 * the whole pipeline with the real `c2patool`, what is shown of it, and the
 * check of the stored file. Skipped where the tool is not installed.
 *
 * The other import tests fake the tool: this one shows that the file the
 * pipeline hands over, under its temporary upload name, is one the tool
 * reads.
 */
class ImportC2paRealBinaryTest extends BaseApiWithDataTest
{
	use RequiresC2patool;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresC2patool();
		$this->assertHasC2patoolOrSkip();
		Configs::set('c2pa_enabled', '1');
		Configs::set('c2patool_path', '');
		resolve(ConfigManager::class)->invalidateCache();
		// No refreshed list: the shipped snapshot is used.
		config(['c2pa.refreshed_anchors_path' => sys_get_temp_dir() . '/lychee-no-refreshed-anchors.pem']);
	}

	protected function tearDown(): void
	{
		$this->tearDownRequiresC2patool();
		parent::tearDown();
	}

	public function testSignedUploadIsValidatedAndShown(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_C2PA_SIGNED);

		// The development certificate of the fixture is on no trust list.
		$row = PhotoC2pa::query()->find($photo->size_variants->getOriginal()->id);
		self::assertSame(C2paState::VALID, $row?->state);
		self::assertTrue($row->is_upload_check);
		self::assertFalse($row->is_file_modified);
		self::assertSame('C2PA Signer', C2paReport::fromArray($row->report)->signer);
		self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', (string) $row->validator_version);

		// What the read endpoint answers for it (`C2paReadTest` covers the endpoint itself).
		$shown = C2paResource::fromModel($row);
		self::assertSame(C2paState::VALID, $shown?->state);
		self::assertSame('Lychee test fixture 1.0', $shown->generator);
		self::assertSame('digitalCapture', $shown->source_type);
		self::assertSame(['c2pa.created', 'c2pa.cropped'], $shown->actions);
	}

	public function testUnsignedUploadIsRecordedWithoutCredentials(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);

		$row = PhotoC2pa::query()->find($photo->size_variants->getOriginal()->id);
		self::assertSame(C2paState::NONE, $row?->state);
		self::assertNull($row->failure);
	}

	public function testStoredFileStillVerifiesWhenCheckedLater(): void
	{
		// Lychee stores the upload untouched: the check of the stored file agrees with the one of the upload.
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_C2PA_SIGNED);
		PhotoC2pa::query()->whereKey($photo->size_variants->getOriginal()->id)->delete();

		ValidateC2paJob::dispatchSync($photo->size_variants->getOriginal()->id);

		$row = PhotoC2pa::query()->find($photo->size_variants->getOriginal()->id);
		self::assertSame(C2paState::VALID, $row?->state);
		self::assertFalse($row->is_upload_check);
		self::assertFalse($row->is_file_modified);
	}

	private function uploadSample(string $sample): Photo
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);

		return Photo::query()->with('size_variants')->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path($sample))))->sole();
	}
}
