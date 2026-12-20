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

namespace Tests\Feature_v2\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\StatisticsIntegrityCheck;
use App\DTO\DiagnosticData;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class StatisticsIntegrityCheckTest extends BaseApiWithDataTest
{
	public function setUp(): void
	{
		parent::setUp();
		Configs::set('metrics_enabled', '1');

		// Every album and photo starts with its statistics.
		foreach (DB::table('base_albums')->leftJoin('statistics', 'base_albums.id', '=', 'statistics.album_id')->whereNull('statistics.id')->pluck('base_albums.id') as $album_id) {
			DB::table('statistics')->insert(['album_id' => $album_id]);
		}
		foreach (DB::table('photos')->leftJoin('statistics', 'photos.id', '=', 'statistics.photo_id')->whereNull('statistics.id')->pluck('photos.id') as $photo_id) {
			DB::table('statistics')->insert(['photo_id' => $photo_id]);
		}
	}

	public function tearDown(): void
	{
		Configs::set('metrics_enabled', '0');
		parent::tearDown();
	}

	public function testMissingPhotoStatisticsWarnAboutPhotos(): void
	{
		DB::table('statistics')->where('photo_id', '=', $this->photo1->id)->delete();

		self::assertSame(['There are 1 photos without statistics.'], $this->messages());
	}

	public function testMissingAlbumStatisticsWarnAboutAlbums(): void
	{
		DB::table('statistics')->where('album_id', '=', $this->album1->id)->delete();

		self::assertSame(['There are 1 albums without statistics.'], $this->messages());
	}

	public function testMaintenanceReportsEachCountUnderItsName(): void
	{
		DB::table('statistics')->where('photo_id', '=', $this->photo1->id)->delete();

		$response = $this->actingAs($this->admin)->getJson('Maintenance::statisticsIntegrity');
		$this->assertOk($response);
		$response->assertJson(['missing_photos' => 1, 'missing_albums' => 0]);
	}

	/**
	 * @return string[]
	 */
	private function messages(): array
	{
		$data = [];
		$result = resolve(StatisticsIntegrityCheck::class)->handle($data, fn (array $data): array => $data);

		return array_map(fn (DiagnosticData $d): string => $d->message, $result);
	}
}
