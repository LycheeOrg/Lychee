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

namespace Tests\ImageProcessing\Jobs;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\Versions\VersionChecksums;
use App\DTO\ImageDimension;
use App\Enum\C2paCheckMode;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\SizeVariantType;
use App\Events\PhotoSaved;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paVerdict;
use App\Metadata\C2pa\TrustStore;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use function Safe\chmod;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-16, FR-138-18 (S-138-15): the check of one stored
 * photo, as if it had been imported before Feature 138, its retry and its
 * re-check. `c2patool` is faked with outputs recorded on the real tool.
 */
class ValidateC2paJobTest extends BaseApiWithDataTest
{
	/**
	 * A revision of the trust list other than the current one, 16 hexadecimal
	 * characters as every revision (D9): `trust_revision` is `char(16)`, which
	 * PostgreSQL pads with spaces.
	 */
	private const OLDER_REVISION = '0000000000000000';

	/** @var list<list<string>> the validation runs, in order */
	private array $runs = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
	}

	protected function tearDown(): void
	{
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '2', 'c2patool_path' => '']);
		parent::tearDown();
	}

	public function testStoresTheVerdictOfTheStoredFile(): void
	{
		$photo = $this->importedBefore();
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		$row = PhotoC2pa::query()->find(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row?->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertFalse($row->is_upload_check, 'checked on the stored file, after upload');
		self::assertFalse($row->is_file_modified);
		self::assertSame('Trusted', $row->report['validation_state'] ?? null);
		// The stored original is the file that was validated.
		self::assertSame($photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath(), $this->runs[0][3]);
	}

	public function testFileWithoutManifestIsRecordedAsChecked(): void
	{
		$photo = $this->importedBefore();
		$this->fake(fn () => self::error('no-claim'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		self::assertSame(C2paState::NONE, PhotoC2pa::query()->find(self::originalId($photo))?->state);
	}

	public function testAMissingFileIsRecordedAsAFailure(): void
	{
		// Factory photos have size variants without files.
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($this->photo1));

		$row = PhotoC2pa::query()->find(self::originalId($this->photo1));
		self::assertNull($row?->state);
		self::assertSame(C2paFailure::MISSING_FILE, $row->failure);
		self::assertSame([], $this->runs);
	}

	public function testAnUnreadableFileIsRecordedAsAFailure(): void
	{
		if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
			self::markTestSkipped('root reads every file whatever its mode.');
		}
		$photo = $this->importedBefore();
		$this->fake(fn () => self::report('trusted'));
		$path = $photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath();
		chmod($path, 0000);

		try {
			ValidateC2paJob::dispatchSync(self::originalId($photo));
		} finally {
			chmod($path, 0644);
		}

		self::assertSame(C2paFailure::UNREADABLE, PhotoC2pa::query()->find(self::originalId($photo))?->failure);
		self::assertSame([], $this->runs);
	}

	public function testASuccessfulCheckClearsTheFailure(): void
	{
		$photo = $this->importedBefore();
		$this->store($photo, C2paVerdict::failed(C2paFailure::TIMEOUT));
		$this->fake(fn () => self::report('valid'));

		ValidateC2paJob::dispatchSync(self::originalId($photo), C2paCheckMode::FAILED);

		$row = PhotoC2pa::query()->find(self::originalId($photo));
		self::assertSame(C2paState::VALID, $row?->state);
		self::assertNull($row->failure);
		self::assertFalse($row->is_upload_check);
	}

	public function testARepeatedFailureStampsTheRow(): void
	{
		// Retries take the photos tried least recently first.
		$this->store($this->photo1, C2paVerdict::failed(C2paFailure::MISSING_FILE));
		$before = PhotoC2pa::query()->findOrFail(self::originalId($this->photo1))->updated_at;
		$this->fake(fn () => self::report('trusted'));
		Carbon::setTestNow(now()->addHour());

		ValidateC2paJob::dispatchSync(self::originalId($this->photo1), C2paCheckMode::FAILED);

		self::assertTrue(PhotoC2pa::query()->findOrFail(self::originalId($this->photo1))->updated_at->greaterThan($before));
		Carbon::setTestNow();
	}

	public function testACompletedCheckIsNeverReplaced(): void
	{
		// The import, which saw the upload itself, got there first.
		$photo = $this->importedBefore();
		$this->store($photo, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL));
		$this->fake(fn () => self::report('invalid'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertTrue($row->is_upload_check);
		self::assertSame([], $this->runs, 'nothing to do, nothing run');
	}

	public function testChecksumThatIsNoLongerTheUploadsFlagsTheFile(): void
	{
		// FR-138-16: Lychee rewrote the stored original since it was uploaded.
		$photo = $this->importedBefore();
		$original = $photo->size_variants->getOriginal();
		DB::table('photo_version_checksums')->where('size_variant_id', '=', $original->id)->update(['checksum' => str_repeat('0', 40)]);
		$this->fake(fn () => self::report('invalid'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::INVALID, $row->state);
		self::assertTrue($row->is_file_modified);
		self::assertFalse($row->is_upload_check);
	}

	public function testAFileRewrittenDuringTheCheckIsFlagged(): void
	{
		// The rewrite flags the row, but on a first check there is none yet.
		$photo = $this->importedBefore();
		$path = $photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath();
		$this->fake(function () use ($path) {
			file_put_contents($path, 'rewritten by Lychee');

			return self::report('trusted');
		});

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertTrue($row->is_file_modified);
	}

	public function testAFileResizedDuringTheCheckIsFlagged(): void
	{
		// A resize keeps the variant and gives it another file.
		$photo = $this->importedBefore();
		$this->store($photo, C2paVerdict::failed(C2paFailure::TIMEOUT));
		$this->fake(function () use ($photo) {
			DB::table('size_variants')->where('id', '=', self::originalId($photo))->update(['short_path' => 'original/resized.jpg']);

			return self::report('valid');
		});

		ValidateC2paJob::dispatchSync(self::originalId($photo), C2paCheckMode::FAILED);

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::VALID, $row->state);
		self::assertTrue($row->is_file_modified);
	}

	public function testRecheckOfAFileRewrittenMeanwhileKeepsTheVerdict(): void
	{
		$photo = $this->importedBefore();
		$this->store($photo, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL, trust_revision: self::OLDER_REVISION));
		$path = $photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath();
		$this->fake(function () use ($path) {
			file_put_contents($path, 'rewritten by Lychee');

			return self::report('invalid');
		});

		ValidateC2paJob::dispatchSync(self::originalId($photo), C2paCheckMode::RECHECK);

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(self::OLDER_REVISION, $row->trust_revision);
	}

	public function testChecksumOfTheOriginalSaysNothingAboutARawFile(): void
	{
		// D2: the file checked is the RAW variant, which Lychee stores as uploaded.
		$photo = $this->importedBefore();
		$original = $photo->size_variants->getOriginal();
		$raw = $photo->size_variants->create(SizeVariantType::RAW, $original->short_path, new ImageDimension(10, 10), 100);
		DB::table('photo_version_checksums')->where('size_variant_id', '=', $original->id)->update(['checksum' => str_repeat('0', 40)]);
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync($raw->id);

		// D16: the verdict sits on the RAW variant.
		self::assertFalse(PhotoC2pa::query()->findOrFail($raw->id)->is_file_modified);
		self::assertNull(PhotoC2pa::query()->find($original->id));
	}

	public function testAFoundManifestRefreshesTheCachedTiers(): void
	{
		$photo = $this->importedBefore();
		$this->fake(fn () => self::report('valid'));
		Event::fake([PhotoSaved::class]);

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		Event::assertDispatched(PhotoSaved::class);
	}

	public function testNoManifestLeavesTheCachedTiersAlone(): void
	{
		$photo = $this->importedBefore();
		$this->fake(fn () => self::error('no-claim'));
		Event::fake([PhotoSaved::class]);

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		Event::assertNotDispatched(PhotoSaved::class);
	}

	public function testNothingWithoutTheValidator(): void
	{
		$photo = $this->importedBefore();
		$this->configure(['has_c2patool' => '0']);
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		self::assertNull(PhotoC2pa::query()->find(self::originalId($photo)));
	}

	public function testUnknownVariantIsLeftAlone(): void
	{
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(999_999_999);

		self::assertSame(0, PhotoC2pa::query()->count());
	}

	public function testAVariantNoLongerCurrentIsSkipped(): void
	{
		// D16: another version became current after the job was queued (FR-138-16).
		$photo = $this->importedBefore();
		$original_id = self::originalId($photo);
		DB::table('size_variants')->where('photo_id', '=', $photo->id)->update(['version' => 1]);
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync($original_id);

		self::assertNull(PhotoC2pa::query()->find($original_id));
		self::assertSame([], $this->runs);
	}

	public function testAPhotoInTheTrashIsSkipped(): void
	{
		$photo = $this->importedBefore();
		DB::table('trashed_photos')->insert(['photo_id' => $photo->id, 'trashed_at' => now()]);
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($photo));

		self::assertNull(PhotoC2pa::query()->find(self::originalId($photo)));
		self::assertSame([], $this->runs);
	}

	public function testRecheckAppliesTheNewTrustList(): void
	{
		// The signer joined the list since: valid becomes trusted. The check stays the one of the upload.
		$photo = $this->importedBefore();
		$this->store($photo, new C2paVerdict(C2paState::VALID, trust_revision: self::OLDER_REVISION));
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($photo), C2paCheckMode::RECHECK);

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertSame(new TrustStore()->revision(), $row->trust_revision);
		self::assertTrue($row->is_upload_check);
	}

	public function testRecheckNeverJudgesAFileLycheeRewrote(): void
	{
		// The stored file would read as invalid: the verdict of the upload is all there is.
		$photo = $this->importedBefore();
		resolve(SaveC2paVerdict::class)->do(self::originalId($photo), new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL, trust_revision: self::OLDER_REVISION), is_upload_check: true, is_file_modified: true);
		$this->fake(fn () => self::report('invalid'));

		ValidateC2paJob::dispatchSync(self::originalId($photo), C2paCheckMode::RECHECK);

		$row = PhotoC2pa::query()->findOrFail(self::originalId($photo));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(self::OLDER_REVISION, $row->trust_revision);
	}

	public function testRecheckThatCannotReadTheFileKeepsTheVerdict(): void
	{
		$this->store($this->photo1, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL, trust_revision: self::OLDER_REVISION));
		$this->fake(fn () => self::report('trusted'));

		ValidateC2paJob::dispatchSync(self::originalId($this->photo1), C2paCheckMode::RECHECK);

		$row = PhotoC2pa::query()->findOrFail(self::originalId($this->photo1));
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertNull($row->failure);
	}

	/**
	 * A job that finally fails is reported by Laravel through `failed()` if
	 * the job has such a method: none of the job's own helpers may take that
	 * name (as `ExtractXmpDataJob`).
	 */
	public function testAJobThatFinallyFailsIsReportedWithoutASecondError(): void
	{
		resolve(CallQueuedHandler::class)->failed(['command' => serialize(new ValidateC2paJob(self::originalId($this->photo1)))], new \RuntimeException('database gone'), 'uuid');

		self::assertFalse(method_exists(ValidateC2paJob::class, 'failed'));
	}

	/**
	 * Uploads the signed fixture into album1 while the validator is not
	 * there, as a photo imported before Feature 138.
	 */
	private function importedBefore(): Photo
	{
		$sample = TestConstants::SAMPLE_FILE_C2PA_SIGNED;
		$this->configure(['has_c2patool' => '0']);
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);
		$this->configure(['has_c2patool' => '1']);

		$photo = Photo::query()->with('size_variants')->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path($sample))))->sole();
		self::assertNull(PhotoC2pa::query()->find(self::originalId($photo)));

		return $photo;
	}

	/**
	 * The size variant the backfill checks for a photo without RAW (D16).
	 */
	private static function originalId(Photo $photo): int
	{
		return $photo->size_variants->getOriginal()->id;
	}

	private function store(Photo $photo, C2paVerdict $verdict): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalId($photo), $verdict, is_upload_check: true, is_file_modified: false);
	}

	/**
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

			return $answer();
		});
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
