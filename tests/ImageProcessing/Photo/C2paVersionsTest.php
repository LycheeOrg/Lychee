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

use App\Actions\Photo\C2pa\C2paVerdictOfPhoto;
use App\Actions\Photo\Pipes\Version\AbstractVersionPipe;
use App\Actions\Photo\Pipes\Version\CreateVersionSizeVariants;
use App\Actions\Photo\PurgeTrash;
use App\DTO\PhotoCreate\VersionDTO;
use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Enum\SmartAlbumType;
use App\Exceptions\MediaFileOperationException;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use function Safe\file_get_contents;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 138, D16, D17 (Q-138-09 B): each version of a photo keeps the
 * verdict of its own file, and the photo shows that of its current one
 * (S-138-18, S-138-22 … 24; S-138-25 in {@see C2paVersionsRawTest}).
 *
 * `c2patool` is faked with the outputs recorded on the real tool.
 */
class C2paVersionsTest extends BaseApiWithDataTest
{
	use RequireSE;

	/** @var list<list<string>> the validation runs, in order */
	private array $runs = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		$this->configure(['photo_versioning_enabled' => '1', 'c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
	}

	protected function tearDown(): void
	{
		$this->configure(['photo_versioning_enabled' => '0', 'c2pa_enabled' => '1', 'has_c2patool' => '2', 'c2patool_path' => '']);
		$this->resetSe();
		parent::tearDown();
	}

	/** S-138-22 */
	public function testASignedVersionGetsItsOwnVerdict(): void
	{
		$this->fake(fn () => self::error('no-claim'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::report('trusted'));
		$this->runs = [];

		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));

		$current = $this->rowOf($photo->id, 0);
		self::assertSame(C2paState::TRUSTED, $current?->state);
		self::assertTrue($current->is_upload_check);
		self::assertSame(C2paState::NONE, $this->rowOf($photo->id, 1)?->state, 'the previous version keeps its own');
		self::assertSame(C2paState::TRUSTED, $this->verdicts()->of($photo->id)?->state);
		self::assertTrue($this->verdicts()->hasManifest($photo->id));
		self::assertCount(1, $this->runs, 'the version upload was validated once');
	}

	/** S-138-22 */
	public function testAnUnsignedVersionHasNoCredentials(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::error('no-claim'));

		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));

		self::assertSame(C2paState::NONE, $this->verdicts()->of($photo->id)?->state);
		self::assertFalse($this->verdicts()->hasManifest($photo->id));
		self::assertSame(C2paState::TRUSTED, $this->rowOf($photo->id, 1)?->state);
	}

	/** S-138-22, NFR-138-01: whatever goes wrong in validation, the version is made. */
	public function testAValidatorThatThrowsNeverCostsTheVersion(): void
	{
		$this->fake(fn () => self::error('no-claim'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => throw new \RuntimeException('the validator blew up'));

		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));

		self::assertSame([0, 1], $this->versions($photo->id));
		self::assertNull($this->rowOf($photo->id, 0), 'unchecked: the backfill will try');
		self::assertNull($this->verdicts()->of($photo->id));
	}

	/** S-138-23 */
	public function testARestoreShowsTheVerdictOfTheRestoredFileWithoutValidating(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::error('no-claim'));
		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		$this->runs = [];

		$this->restore($photo->id, $this->originalId($photo->id, 1));

		self::assertSame(C2paState::TRUSTED, $this->verdicts()->of($photo->id)?->state);
		self::assertSame([], $this->runs, 'nothing validated again');

		$this->restore($photo->id, $this->originalId($photo->id, 1));

		self::assertSame(C2paState::NONE, $this->verdicts()->of($photo->id)?->state);
		self::assertSame([], $this->runs);
	}

	/** S-138-24 */
	public function testAFailedVersionLeavesNoRow(): void
	{
		$this->fake(fn () => self::error('no-claim'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::report('trusted'));
		$this->app->bind(CreateVersionSizeVariants::class, fn () => new class() extends AbstractVersionPipe {
			protected function execute(VersionDTO $state, \Closure $next): VersionDTO
			{
				throw new MediaFileOperationException('size variants failed on purpose');
			}

			protected function getSpanName(): string
			{
				return 'test.failing_size_variants';
			}
		});

		$this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE);
		$this->app->terminate();

		self::assertSame([0], $this->versions($photo->id));
		self::assertSame(1, PhotoC2pa::query()->count(), 'only the row of the photo as it was');
		self::assertSame(C2paState::NONE, $this->verdicts()->of($photo->id)?->state);
	}

	/** S-138-24 */
	public function testDeletingAnOlderVersionDeletesItsRow(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::error('no-claim'));
		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		$older = $this->originalId($photo->id, 1);

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $photo->id, 'size_variant_id' => $older]));

		self::assertNull(PhotoC2pa::query()->find($older));
		self::assertSame(C2paState::NONE, $this->verdicts()->of($photo->id)?->state, 'the current one stays');
	}

	/** S-138-18: the purge takes the rows of every version. */
	public function testThePurgeDeletesTheRowsOfEveryVersion(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$this->fake(fn () => self::error('no-claim'));
		$this->assertCreated($this->uploadVersion($photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		self::assertSame(2, PhotoC2pa::query()->count());
		// The files stay: only the rows are looked at.
		Bus::fake();

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo', ['photo_ids' => [$photo->id], 'from_id' => SmartAlbumType::UNSORTED->value]));
		new PurgeTrash()->run();

		self::assertSame(0, PhotoC2pa::query()->count());
	}

	private function verdicts(): C2paVerdictOfPhoto
	{
		return resolve(C2paVerdictOfPhoto::class);
	}

	private function rowOf(string $photo_id, int $version): ?PhotoC2pa
	{
		return PhotoC2pa::query()->find($this->originalId($photo_id, $version));
	}

	private function originalId(string $photo_id, int $version): int
	{
		return SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', $version)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			->firstOrFail()
			->id;
	}

	/**
	 * @return int[]
	 */
	private function versions(string $photo_id): array
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->distinct()->orderBy('version')->pluck('version')->map(fn ($v): int => (int) $v)->all();
	}

	private function uploadPhoto(string $sample): Photo
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: null);
		$this->assertCreated($response);

		return Photo::query()->findOrFail($response->json('expected_id'));
	}

	private function uploadVersion(string $photo_id, string $sample): TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->upload('Photo::version', data: [
			'photo_id' => $photo_id,
			'file' => static::createUploadedFile($sample),
			'file_last_modified_time' => 1678824303000,
			'file_name' => 'edit-final.jpg',
			'uuid_name' => '',
			'extension' => '',
			'chunk_number' => 1,
			'total_chunks' => 1,
		]);
	}

	private function restore(string $photo_id, int $size_variant_id): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo_id, 'size_variant_id' => $size_variant_id, 'from_id' => null]);
		self::assertContains($response->getStatusCode(), [200, 201]);
	}

	/**
	 * Fakes `c2patool`: `--version` answers 0.27.23; validation runs are
	 * recorded and answered by the closure.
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
