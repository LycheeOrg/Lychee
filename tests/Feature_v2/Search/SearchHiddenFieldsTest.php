<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v2\Search;

use App\Models\Configs;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The search matches a field only when the viewer is shown it: the decoded
 * location (`location_show`, `location_show_public` for guests), the camera
 * data (`display_exif_data`) and, for guests, the title (`file_name_hidden`).
 *
 * photo4 lies in the public album4, so a guest can find it.
 */
class SearchHiddenFieldsTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();

		DB::table('photos')->where('id', $this->photo4->id)->update([
			'title' => 'Quiet garden',
			'description' => null,
			'location' => '17, Lindenweg, Musterdorf',
			'make' => 'Labmake',
			'model' => 'Labmodel',
			'lens' => 'Labolens 35mm',
			'aperture' => 'f/7.1',
			'iso' => '6400',
			'shutter' => '1/321 s',
			'focal' => '123 mm',
		]);

		Configs::set('search_public', '1');
		Configs::set('location_show', '1');
		Configs::set('location_show_public', '1');
		Configs::set('display_exif_data', '1');
		Configs::set('file_name_hidden', '0');
	}

	// ---------------------------------------------------------------------------
	// Location
	// ---------------------------------------------------------------------------

	#[DataProvider('locationTerms')]
	public function testGuestFindsTheLocationWhenItIsShownToGuests(string $terms): void
	{
		$this->assertSearchFinds($terms, null);
	}

	#[DataProvider('locationTerms')]
	public function testGuestDoesNotFindTheLocationHiddenFromGuests(string $terms): void
	{
		Configs::set('location_show_public', '0');

		$this->assertSearchMisses($terms, null);
	}

	#[DataProvider('locationTerms')]
	public function testUserFindsTheLocationHiddenOnlyFromGuests(string $terms): void
	{
		Configs::set('location_show_public', '0');

		$this->assertSearchFinds($terms, $this->userMayUpload1);
	}

	#[DataProvider('locationTerms')]
	public function testUserDoesNotFindTheLocationHiddenFromEverybody(string $terms): void
	{
		Configs::set('location_show', '0');

		$this->assertSearchMisses($terms, $this->userMayUpload1);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function locationTerms(): array
	{
		return [
			'modifier' => ['location:Lindenweg'],
			'modifier prefix' => ['location:17*'],
			'plain' => ['Lindenweg'],
		];
	}

	// ---------------------------------------------------------------------------
	// Camera data
	// ---------------------------------------------------------------------------

	#[DataProvider('cameraTerms')]
	public function testCameraDataIsFoundWhileItIsShown(string $terms): void
	{
		$this->assertSearchFinds($terms, null);
	}

	#[DataProvider('cameraTerms')]
	public function testGuestDoesNotFindHiddenCameraData(string $terms): void
	{
		Configs::set('display_exif_data', '0');

		$this->assertSearchMisses($terms, null);
	}

	#[DataProvider('cameraTerms')]
	public function testUserDoesNotFindHiddenCameraData(string $terms): void
	{
		Configs::set('display_exif_data', '0');

		$this->assertSearchMisses($terms, $this->userMayUpload1);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function cameraTerms(): array
	{
		return [
			'make' => ['make:Labmake'],
			'model' => ['model:Labmodel'],
			'lens' => ['lens:Labolens*'],
			'aperture' => ['aperture:7.1'],
			'iso' => ['iso:6400'],
			'shutter' => ['shutter:1/321'],
			'focal' => ['focal:123'],
			'plain, model' => ['Labmodel'],
		];
	}

	// ---------------------------------------------------------------------------
	// Title
	// ---------------------------------------------------------------------------

	#[DataProvider('titleTerms')]
	public function testGuestFindsTheTitleWhileItIsShown(string $terms): void
	{
		$this->assertSearchFinds($terms, null);
	}

	#[DataProvider('titleTerms')]
	public function testGuestDoesNotFindTheHiddenTitle(string $terms): void
	{
		Configs::set('file_name_hidden', '1');

		$this->assertSearchMisses($terms, null);
	}

	#[DataProvider('titleTerms')]
	public function testUserFindsTheTitleHiddenOnlyFromGuests(string $terms): void
	{
		Configs::set('file_name_hidden', '1');

		$this->assertSearchFinds($terms, $this->userMayUpload1);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function titleTerms(): array
	{
		return [
			'modifier' => ['title:Quiet*'],
			'plain' => ['"quiet garden"'],
		];
	}

	// ---------------------------------------------------------------------------
	// Fields that stay searchable
	// ---------------------------------------------------------------------------

	public function testTheDescriptionStaysSearchableWhenTheOtherFieldsAreHidden(): void
	{
		Configs::set('location_show', '0');
		Configs::set('display_exif_data', '0');
		Configs::set('file_name_hidden', '1');
		DB::table('photos')->where('id', $this->photo4->id)->update(['description' => 'Rosebed']);

		$this->assertSearchFinds('rosebed', null);
	}

	private function assertSearchFinds(string $terms, ?User $user): void
	{
		self::assertContains($this->photo4->id, $this->search($terms, $user), $terms);
	}

	private function assertSearchMisses(string $terms, ?User $user): void
	{
		self::assertNotContains($this->photo4->id, $this->search($terms, $user), $terms);
	}

	/**
	 * @return string[] the ids of the photos found
	 */
	private function search(string $terms, ?User $user): array
	{
		$request = $user === null ? $this : $this->actingAs($user);
		$response = $request->getJsonWithData('Search', [
			'album_id' => null,
			'terms' => base64_encode($terms),
		]);
		$this->assertOk($response);

		return collect($response->json('photos'))->pluck('id')->all();
	}
}
