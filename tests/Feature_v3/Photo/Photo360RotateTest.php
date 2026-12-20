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
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 082 (FR-082-07): a 360° photo cannot be rotated.
 */
class Photo360RotateTest extends BaseApiWithDataTest
{
	private bool $editor_enabled;

	protected function setUp(): void
	{
		parent::setUp();
		// Configs::set() is not rolled back with the test transaction: restore it in tearDown().
		$this->editor_enabled = resolve(ConfigManager::class)->getValueAsBool('editor_enabled');
		Configs::set('editor_enabled', true);
	}

	protected function tearDown(): void
	{
		Configs::set('editor_enabled', $this->editor_enabled);
		parent::tearDown();
	}

	public function testRotatingA360PhotoIsRejected(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create(['is_360' => true]);
		$checksum = $photo->checksum;

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
			'photo_id' => $photo->id,
			'direction' => 1,
			'from_id' => $album->id,
		]);

		$this->assertUnprocessable($response);
		$response->assertJsonPath('message', '360° photos cannot be rotated');
		self::assertSame($checksum, $photo->fresh()->checksum);
	}

	/**
	 * Feature 126 (FR-126-15, S-126-29): the rotation checks the photo it
	 * read under the file lock, so an edit made while it waited counts.
	 */
	public function testA360FlagSetWhileTheRotationWaitsIsRejected(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create(['is_360' => false]);
		$checksum = $photo->checksum;
		$this->app->instance(PhotoFileLock::class, new class() extends PhotoFileLock {
			public function hold(string $photo_id, \Closure $callback): mixed
			{
				// An edit lands while the rotation waits for the lock.
				DB::table('photos')->where('id', '=', $photo_id)->update(['is_360' => true]);

				return parent::hold($photo_id, $callback);
			}
		});

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', [
			'photo_id' => $photo->id,
			'direction' => 1,
			'from_id' => $album->id,
		]);

		$this->assertUnprocessable($response);
		$response->assertJsonPath('message', '360° photos cannot be rotated');
		self::assertSame($checksum, $photo->fresh()->checksum);
	}
}
