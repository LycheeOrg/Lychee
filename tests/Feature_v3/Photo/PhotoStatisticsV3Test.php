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

use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Covers `GET /Albums/{album_id}/Photos/statistics` (Feature 122,
 * S-122-01 … S-122-14).
 *
 * Every photo is created on an album of its own: the factory defaults are
 * lens `EF200mm f/2L IS`, model `Canon EOS R`, aperture `f/2`, shutter
 * `1/320 s`, ISO `100`.
 */
class PhotoStatisticsV3Test extends BaseApiWithDataTest
{
	private const FIELDS = ['lens', 'shutter', 'aperture', 'iso', 'model'];

	private Album $album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		$this->resetSe();
		parent::tearDown();
	}

	// ── Counts ─────────────────────────────────────────────────────

	/** S-122-01, S-122-06 */
	public function testCountsEachFieldMostFrequentFirst(): void
	{
		$this->photo([]);
		$this->photo([]);
		$this->photo([]);
		$this->photo(['lens' => 'RF50mm F1.8 STM', 'model' => 'Canon EOS R6', 'aperture' => 'f/4', 'shutter' => '1/125 s', 'iso' => '400']);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertExactJson([
			'lens' => ['keys' => ['EF200mm f/2L IS', 'RF50mm F1.8 STM'], 'counts' => [3, 1]],
			'shutter' => ['keys' => ['1/320 sec', '1/125 sec'], 'counts' => [3, 1]],
			'aperture' => ['keys' => ['2', '4'], 'counts' => [3, 1]],
			'iso' => ['keys' => ['ISO 100', 'ISO 400'], 'counts' => [3, 1]],
			'model' => ['keys' => ['Canon EOS R', 'Canon EOS R6'], 'counts' => [3, 1]],
		]);
	}

	/** S-122-01 */
	public function testTiesAreOrderedByKey(): void
	{
		$this->photo(['lens' => 'Lens B']);
		$this->photo(['lens' => 'Lens A']);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertJsonPath('lens.keys', ['Lens A', 'Lens B']);
		$response->assertJsonPath('lens.counts', [1, 1]);
	}

	/** S-122-02 */
	public function testVideosAndRawFilesAreNotCounted(): void
	{
		$this->photo([]);
		$this->photo(['mime_type' => 'video/mp4', 'lens' => 'Video lens']);
		$this->photo(['mime_type' => 'image/x-canon-cr2', 'lens' => 'Raw lens']);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertJsonPath('lens.keys', ['EF200mm f/2L IS']);
		$response->assertJsonPath('model.counts', [1]);
	}

	/** S-122-03 */
	public function testSubAlbumPhotosAreNotCounted(): void
	{
		$sub_album = Album::factory()->children_of($this->album)->owned_by($this->userMayUpload1)->create();
		$this->photo([]);
		$this->photo(['lens' => 'Sub-album lens'], $sub_album);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertJsonPath('lens.keys', ['EF200mm f/2L IS']);
		$response->assertJsonPath('lens.counts', [1]);
	}

	/** S-122-04 */
	public function testEmptyValuesAreNotCounted(): void
	{
		$this->photo([]);
		$this->photo(['lens' => null]);
		$this->photo(['lens' => '']);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertJsonPath('lens.keys', ['EF200mm f/2L IS']);
		$response->assertJsonPath('lens.counts', [1]);
		$response->assertJsonPath('model.counts', [3]);
	}

	/** S-122-05 */
	public function testRawValuesWithTheSameLabelAreMerged(): void
	{
		$this->photo(['aperture' => 'f/2']);
		$this->photo(['aperture' => '2']);

		$response = $this->statistics();

		$this->assertOk($response);
		$response->assertJsonPath('aperture.keys', ['2']);
		$response->assertJsonPath('aperture.counts', [2]);
	}

	/** S-122-07 */
	public function testNothingIsCountedWhenExifIsHidden(): void
	{
		$this->photo([]);
		Configs::set('display_exif_data', '0');

		try {
			$response = $this->statistics();
		} finally {
			Configs::set('display_exif_data', '1');
		}

		$this->assertOk($response);
		foreach (self::FIELDS as $field) {
			$response->assertJsonPath($field . '.keys', []);
			$response->assertJsonPath($field . '.counts', []);
		}
	}

	/** S-122-08 */
	public function testPhotosAwaitingValidationAreCountedForAdminsOnly(): void
	{
		$this->photo([]);
		$this->photo(['lens' => 'Pending lens', 'is_validated' => false], owner: $this->userMayUpload2);

		$owner_response = $this->statistics();
		$this->assertOk($owner_response);
		$owner_response->assertJsonPath('lens.keys', ['EF200mm f/2L IS']);

		$admin_response = $this->statistics($this->admin);
		$this->assertOk($admin_response);
		$admin_response->assertJsonPath('lens.keys', ['EF200mm f/2L IS', 'Pending lens']);
	}

	/** S-122-14 */
	public function testOneGroupedQueryPerField(): void
	{
		$this->photo([]);

		DB::enableQueryLog();
		$response = $this->statistics();
		$grouped = array_filter(DB::getQueryLog(), fn (array $query): bool => stripos($query['query'], 'group by') !== false);
		DB::disableQueryLog();

		$this->assertOk($response);
		self::assertCount(count(self::FIELDS), $grouped);
	}

	/** NFR-122-01: the album's covers and their size variants are not loaded. */
	public function testAlbumIsLoadedWithoutItsCovers(): void
	{
		$this->album->cover_id = $this->photo([])->id;
		$this->album->save();

		DB::enableQueryLog();
		$response = $this->statistics();
		$size_variant_queries = array_filter(DB::getQueryLog(), fn (array $query): bool => stripos($query['query'], 'size_variants') !== false);
		DB::disableQueryLog();

		$this->assertOk($response);
		self::assertCount(0, $size_variant_queries);
	}

	// ── Access ─────────────────────────────────────────────────────

	/** S-122-09 */
	public function testWithoutSupporterEditionPaymentIsRequired(): void
	{
		$this->resetSe();

		$this->statistics()->assertStatus(402);
	}

	/** S-122-10 */
	public function testGuestIsUnauthenticated(): void
	{
		$this->assertUnauthorized($this->getJsonV3("Albums/{$this->album->id}/Photos/statistics"));
	}

	/** S-122-11 */
	public function testUserWithoutAccessIsForbidden(): void
	{
		$this->assertForbidden($this->statistics($this->userMayUpload2));
	}

	/** S-122-12 */
	public function testFlagOffIsForbidden(): void
	{
		config(['features.v8' => false]);

		$this->assertForbidden($this->statistics());
	}

	/** S-122-13 */
	public function testTagAlbumIsNotFound(): void
	{
		$this->assertNotFound($this->statistics(album_id: $this->tagAlbum1->id));
	}

	/** S-122-13 */
	public function testSmartAlbumIsUnprocessable(): void
	{
		$this->assertUnprocessable($this->statistics(album_id: 'unsorted'));
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	private function photo(array $attributes, ?Album $album = null, ?User $owner = null): Photo
	{
		return Photo::factory()->owned_by($owner ?? $this->userMayUpload1)->in($album ?? $this->album)->create($attributes);
	}

	private function statistics(?User $user = null, ?string $album_id = null): TestResponse
	{
		return $this->actingAs($user ?? $this->userMayUpload1)->getJsonV3('Albums/' . ($album_id ?? $this->album->id) . '/Photos/statistics');
	}
}
