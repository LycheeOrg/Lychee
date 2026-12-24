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
use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use function Safe\file_get_contents;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;
use Tests\Traits\RequiresImageHandler;

/**
 * Feature 138, D16, D17 (S-138-25): a RAW upload is checked as RAW; an image
 * uploaded as a new version of it, while the RAW stays current
 * (ADR-134-01), is the photo's verdict. HEIC is a convertible RAW format.
 *
 * `c2patool` is faked with the outputs recorded on the real tool.
 */
class C2paVersionsRawTest extends BaseApiWithDataTest
{
	use RequireSE;
	use RequiresImageHandler;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
		$this->requireSe();
		$this->configure(['photo_versioning_enabled' => '1', 'c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
	}

	protected function tearDown(): void
	{
		$this->configure(['photo_versioning_enabled' => '0', 'c2pa_enabled' => '1', 'has_c2patool' => '2', 'c2patool_path' => '']);
		$this->resetSe();
		parent::tearDown();
	}

	public function testAnImageOverARawShowsTheImagesVerdict(): void
	{
		$this->fake(fn () => self::report('trusted'));
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_HEIC, album_id: null);
		$this->assertCreated($response);
		$photo = Photo::query()->findOrFail($response->json('expected_id'));
		$raw = $this->current($photo->id, SizeVariantType::RAW);
		self::assertSame(C2paState::TRUSTED, PhotoC2pa::query()->find($raw->id)?->state, 'D16: a RAW upload is checked as RAW');
		self::assertNull(PhotoC2pa::query()->find($this->current($photo->id, SizeVariantType::ORIGINAL)->id), 'the converted original has no row');
		self::assertSame(C2paState::TRUSTED, resolve(C2paVerdictOfPhoto::class)->of($photo->id)?->state);
		$this->fake(fn () => self::error('no-claim'));

		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo::version', data: [
			'photo_id' => $photo->id,
			'file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_TRAIN_IMAGE),
			'file_last_modified_time' => 1678824303000,
			'file_name' => 'export.jpg',
			'uuid_name' => '',
			'extension' => '',
			'chunk_number' => 1,
			'total_chunks' => 1,
		]));

		self::assertSame($raw->id, $this->current($photo->id, SizeVariantType::RAW)->id, 'the RAW stays current');
		self::assertSame(C2paState::NONE, resolve(C2paVerdictOfPhoto::class)->of($photo->id)?->state, 'D17: the ORIGINAL is the image');
		self::assertFalse(resolve(C2paVerdictOfPhoto::class)->hasManifest($photo->id));
	}

	private function current(string $photo_id, SizeVariantType $type): SizeVariant
	{
		return SizeVariant::query()->where('photo_id', '=', $photo_id)->where('type', '=', $type->value)->firstOrFail();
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
