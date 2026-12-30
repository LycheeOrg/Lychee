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

namespace Tests\ImageProcessing\Commands;

use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Image\PlaceholderEncoder;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Assert;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\CreatePhoto;

class EncodePlaceholdersTest extends BaseApiWithDataTest
{
	use CreatePhoto;

	public const COMMAND = 'lychee:encode_placeholders';
	public const GENERATE_THUMBS_COMMAND = 'lychee:generate_thumbs';

	public function testNoPlaceholdersUnencoded(): void
	{
		$this->artisan(self::COMMAND)
			->expectsOutput('No placeholders require encoding.')
			->assertExitCode(0);
	}

	public function testPlaceholderEncoding(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$originalConfig = $config_manager->getValueAsBool('low_quality_image_placeholder');
		Configs::set('low_quality_image_placeholder', true);

		$photo1 = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		// Remove the size variant "placeholder" from DB
		DB::table('size_variants')
			->where('photo_id', '=', $photo1['id'])
			->where('type', '=', SizeVariantType::PLACEHOLDER)
			->delete();

		// Re-create it without encoding
		$this->artisan(self::GENERATE_THUMBS_COMMAND, ['type' => 'placeholder'])
			->assertExitCode(0);

		// Attempt to encode using command
		$this->artisan(self::COMMAND)
			->assertExitCode(0);

		// Get updated photo and check if placeholder was encoded
		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$photo2 = $response->json('photos.0');

		// check for the file signature in the decoded base64 data.
		Assert::assertStringContainsString('WEBPVP8', \Safe\base64_decode($photo2['size_variants']['placeholder']['url']));

		Configs::set('low_quality_image_placeholder', $originalConfig);
	}

	/**
	 * Feature 136, S-136-18 (FR-136-09): the image of an encoded placeholder
	 * stays while a placeholder row of another photo still names it; that
	 * row is then encoded from it, and the image goes.
	 */
	public function testAnImageAnotherPlaceholderRowNamesIsKept(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$original_config = $config_manager->getValueAsBool('low_quality_image_placeholder');
		Configs::set('low_quality_image_placeholder', true);

		try {
			$photo = $this->createPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
			DB::table('size_variants')->where('photo_id', '=', $photo['id'])->where('type', '=', SizeVariantType::PLACEHOLDER)->delete();
			$this->artisan(self::GENERATE_THUMBS_COMMAND, ['type' => 'placeholder'])->assertExitCode(0);
			$first = SizeVariant::query()->where('photo_id', '=', $photo['id'])->where('type', '=', SizeVariantType::PLACEHOLDER)->firstOrFail();
			$image = $first->short_path;
			$disk = Storage::disk(StorageDiskType::LOCAL->value);
			self::assertTrue($disk->exists($image));

			$twin = Photo::factory()->owned_by($this->userMayUpload2)->create();
			$row = (array) DB::table('size_variants')->where('id', '=', $first->id)->first();
			unset($row['id']);
			$row['photo_id'] = $twin->id;
			DB::table('size_variants')->insert($row);
			$second = SizeVariant::query()->where('photo_id', '=', $twin->id)->where('type', '=', SizeVariantType::PLACEHOLDER)->firstOrFail();

			new PlaceholderEncoder()->do($first);

			self::assertNotSame($image, $first->fresh()->short_path);
			self::assertTrue($disk->exists($image), 'the other row still names the image');

			new PlaceholderEncoder()->do($second);

			self::assertNotSame($image, $second->fresh()->short_path);
			self::assertFalse($disk->exists($image));
		} finally {
			Configs::set('low_quality_image_placeholder', $original_config);
		}
	}
}
