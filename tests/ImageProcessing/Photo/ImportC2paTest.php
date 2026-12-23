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

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\Pipes\Standalone\StoreC2paVerdict;
use App\Actions\Photo\Pipes\Standalone\ValidateC2pa;
use App\Actions\Photo\Versions\VersionChecksums;
use App\DTO\ImageDimension;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\SizeVariantType;
use App\Enum\UserUploadTrustLevel;
use App\Events\PhotoSaved;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Metadata\C2pa\C2paVerdict;
use App\Metadata\C2pa\TrustStore;
use App\Metadata\Extractor;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use function Safe\file_get_contents;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-04, FR-138-05, NFR-138-01: the Content Credentials of
 * an upload are validated on the uploaded file and stored, and nothing in
 * that costs the photo (S-138-01, 05, 07, 08, 10).
 *
 * `c2patool` is faked with the outputs recorded on the real tool.
 */
class ImportC2paTest extends BaseApiWithDataTest
{
	/** @var list<list<string>> the validation runs, in order */
	private array $runs = [];
	/** @var list<string> SHA-1 of the file each run was given, taken when it ran */
	private array $checksums = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
	}

	protected function tearDown(): void
	{
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '2', 'c2patool_path' => '', 'keep_original_untouched' => '1']);
		parent::tearDown();
	}

	public function testFileWithoutManifestIsRecordedAsChecked(): void
	{
		$this->fake(fn () => self::error('no-claim'));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED));

		self::assertNotNull($row, 'a checked photo always gets a row (D4)');
		self::assertSame(C2paState::NONE, $row->state);
		self::assertNull($row->failure);
		self::assertNull($row->report);
		self::assertTrue($row->is_upload_check);
		self::assertFalse($row->is_file_modified);
		self::assertSame('0.27.23', $row->validator_version);
		self::assertSame(new TrustStore()->revision(), $row->trust_revision);
	}

	public function testTrustedUploadStoresTheListAndTheReport(): void
	{
		$this->fake(fn () => self::report('trusted'));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED));

		self::assertSame(C2paState::TRUSTED, $row?->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertSame('Trusted', $row->report['validation_state'] ?? null);
	}

	public function testAlteredFileIsAcceptedAndRecordedInvalid(): void
	{
		// Q-138-03 A: validation informs, it never refuses an upload.
		$this->fake(fn () => self::report('invalid'));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertSame(C2paState::INVALID, $this->rowOf($photo)?->state);
		self::assertNotNull($photo->size_variants->getOriginal());
	}

	public function testTheFileValidatedIsTheUploadBeforeItIsPlaced(): void
	{
		$this->fake(fn () => self::error('no-claim'));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertCount(1, $this->runs);
		self::assertSame([sha1_file(base_path(TestConstants::SAMPLE_FILE_XMP_REJECTED))], $this->checksums);
		// Not the stored original: that one does not exist yet when the validator runs.
		self::assertStringNotContainsString($photo->size_variants->getOriginal()->short_path, $this->runs[0][3]);
	}

	public function testNothingIsValidatedWhileTheSettingIsOff(): void
	{
		$this->configure(['c2pa_enabled' => '0']);
		$this->fake(fn () => self::report('trusted'));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertNull($this->rowOf($photo));
		self::assertSame([], $this->runs);
	}

	public function testNothingIsValidatedWithoutTheTool(): void
	{
		$this->configure(['has_c2patool' => '0']);
		$this->fake(fn () => self::report('trusted'));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertNull($this->rowOf($photo));
		self::assertSame([], $this->runs);
	}

	public function testTimeoutIsRecordedAndThePhotoKept(): void
	{
		$this->fake(fn () => throw new ProcessTimedOutException(new SymfonyTimedOutException(new SymfonyProcess(['c2patool']), SymfonyTimedOutException::TYPE_GENERAL), Process::result()));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED));

		self::assertNull($row?->state);
		self::assertSame(C2paFailure::TIMEOUT, $row->failure);
	}

	public function testGarbageAnswerIsRecordedAndThePhotoKept(): void
	{
		$this->fake(fn () => Process::result(output: '<html>', exitCode: 0));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED));

		self::assertNull($row?->state);
		self::assertSame(C2paFailure::UNREADABLE, $row->failure);
	}

	public function testValidatorThatThrowsNeverCostsThePhoto(): void
	{
		// NFR-138-01: whatever goes wrong, the import completes.
		$this->fake(fn () => throw new \RuntimeException('the validator blew up'));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertNull($this->rowOf($photo), 'unchecked: the backfill will try again');
	}

	public function testStoreThatThrowsNeverCostsThePhoto(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$this->app->bind(SaveC2paVerdict::class, fn () => new class() extends SaveC2paVerdict {
			public function do(int $size_variant_id, C2paVerdict $verdict, bool $is_upload_check, bool $is_file_modified): void
			{
				throw new \RuntimeException('the database blew up');
			}
		});

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertNull($this->rowOf($photo));
	}

	public function testDuplicateUploadIsNotValidatedAgain(): void
	{
		// D11: its bytes are those of the photo already there.
		$this->fake(fn () => self::error('no-claim'));
		$this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		$this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_XMP_REJECTED, album_id: $this->album1->id);

		self::assertCount(1, $this->runs);
	}

	public function testOrientationFixThatReplacesTheOriginalFlagsTheFile(): void
	{
		// FR-138-05: the stored original is a re-encoded file, no longer the one that was checked.
		$this->configure(['keep_original_untouched' => '0']);
		$this->fake(fn () => self::report('trusted'));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_ORIENTATION_90));

		self::assertSame(C2paState::TRUSTED, $row?->state, 'the verdict of the upload is kept');
		self::assertTrue($row->is_file_modified);
	}

	public function testOrientationFixThatKeepsTheOriginalDoesNot(): void
	{
		$this->configure(['keep_original_untouched' => '1']);
		$this->fake(fn () => self::report('trusted'));

		$row = $this->rowOf($this->uploadSample(TestConstants::SAMPLE_FILE_ORIENTATION_90));

		self::assertFalse($row?->is_file_modified);
	}

	public function testRawUploadIsValidatedAsRawAndNeverFlaggedByTheOrientationFix(): void
	{
		// D2: for a RAW upload Lychee converts, the RAW file is the one the user uploaded,
		// and it is kept as it is whatever happens to the converted original.
		$this->configure(['keep_original_untouched' => '0']);
		$this->fake(fn () => self::report('trusted'));
		$raw = new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_XMP_REJECTED));
		$state = new StandaloneDTO(
			photo: $this->photo1,
			source_file: new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)),
			exif_info: new Extractor(),
			album: null,
			intended_owner_id: $this->userMayUpload1->id,
			upload_trust_level: UserUploadTrustLevel::TRUSTED,
			shall_import_via_symlink: false,
			shall_delete_imported: false,
			shall_rename_photo_title: false,
			apply_watermark: null,
		);
		$state->raw_source_file = $raw;
		$state->backup_file = new FlysystemFile(Storage::disk('images'), 'backup-that-was-never-written.jpg');
		$raw_variant = $this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
		$next = fn (StandaloneDTO $state): StandaloneDTO => $state;

		resolve(ValidateC2pa::class)->handle($state, $next);
		resolve(StoreC2paVerdict::class)->handle($state, $next);

		self::assertSame($raw->getRealPath(), $this->runs[0][3]);
		// D16: the verdict sits on the RAW variant, the converted original has none.
		self::assertFalse(PhotoC2pa::query()->find($raw_variant->id)?->is_file_modified);
		self::assertNull($this->rowOf($this->photo1));
	}

	public function testAManifestAnnouncesThePhotoAgain(): void
	{
		// FR-138-04, FR-138-12: `SetParent` announced the photo before its variants, and so its verdict, existed.
		Event::fake([PhotoSaved::class]);
		$this->fake(fn () => self::report('trusted'));
		$state = $this->stateOf($this->photo1);

		resolve(ValidateC2pa::class)->handle($state, fn (StandaloneDTO $state): StandaloneDTO => $state);
		resolve(StoreC2paVerdict::class)->handle($state, fn (StandaloneDTO $state): StandaloneDTO => $state);

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event): bool => $event->photo_ids === [$this->photo1->id]);
	}

	public function testNoManifestAnnouncesNothing(): void
	{
		Event::fake([PhotoSaved::class]);
		$this->fake(fn () => self::error('no-claim'));
		$state = $this->stateOf($this->photo1);

		resolve(ValidateC2pa::class)->handle($state, fn (StandaloneDTO $state): StandaloneDTO => $state);
		resolve(StoreC2paVerdict::class)->handle($state, fn (StandaloneDTO $state): StandaloneDTO => $state);

		self::assertSame(C2paState::NONE, $this->rowOf($this->photo1)?->state);
		Event::assertNotDispatched(PhotoSaved::class);
	}

	/**
	 * A DTO at the point `StoreC2paVerdict` runs: the photo has its ORIGINAL row.
	 */
	private function stateOf(Photo $photo): StandaloneDTO
	{
		return new StandaloneDTO(
			photo: $photo,
			source_file: new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)),
			exif_info: new Extractor(),
			album: null,
			intended_owner_id: $this->userMayUpload1->id,
			upload_trust_level: UserUploadTrustLevel::TRUSTED,
			shall_import_via_symlink: false,
			shall_delete_imported: false,
			shall_rename_photo_title: false,
			apply_watermark: null,
		);
	}

	/**
	 * Fakes `c2patool`: `--version` answers 0.27.23; validation runs are
	 * recorded, with the checksum of the file they were given, and answered
	 * by the closure.
	 *
	 * @param \Closure():ProcessResult $answer
	 */
	private function fake(\Closure $answer): void
	{
		Process::fake(function (PendingProcess $process) use ($answer): ProcessResult {
			$command = (array) $process->command;
			if (($command[0] ?? null) !== 'c2patool') {
				return Process::result();
			}
			if (in_array('--version', $command, true)) {
				return Process::result(output: 'c2patool 0.27.23');
			}
			$this->runs[] = $command;
			$this->checksums[] = (string) sha1_file($command[3]);

			return $answer();
		});
	}

	private function uploadSample(string $sample): Photo
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);

		return Photo::query()->with('size_variants')->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path($sample))))->sole();
	}

	/**
	 * D16: the verdict of a non-RAW upload sits on the ORIGINAL it became.
	 */
	private function rowOf(Photo $photo): ?PhotoC2pa
	{
		return PhotoC2pa::query()->find($photo->size_variants->getOriginal()?->id);
	}

	/**
	 * @param array<string,string> $values
	 */
	private function configure(array $values): void
	{
		foreach ($values as $key => $value) {
			Configs::set($key, $value);
		}
		resolve(ConfigManager::class)->invalidateCache();
	}

	private static function report(string $name): ProcessResult
	{
		return Process::result(output: file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.json')), exitCode: 0);
	}

	private static function error(string $name): ProcessResult
	{
		return Process::result(errorOutput: file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.txt')), exitCode: 1);
	}
}
