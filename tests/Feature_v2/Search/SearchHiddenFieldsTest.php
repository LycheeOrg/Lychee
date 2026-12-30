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
 * The search compares a term only with the fields the viewer is shown: the
 * decoded location (`location_show`, `location_show_public` for guests), the
 * camera data (`display_exif_data`) and, for guests, the title
 * (`file_name_hidden`). Plain text leaves a hidden field out, and the
 * modifier of a hidden field is ignored: the result is the same whatever
 * value it asks for.
 *
 * photo4 lies in the public album4, so a guest can find it.
 */
class SearchHiddenFieldsTest extends BaseApiWithDataTest
{
	private const NO_MATCH = 'Nomatch';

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

	public function testTheLocationModifierFiltersWhileTheLocationIsShown(): void
	{
		$this->assertSearchMisses('location:' . self::NO_MATCH, null);
	}

	#[DataProvider('locationValues')]
	public function testGuestLocationModifierIsIgnoredWhileTheLocationIsHiddenFromGuests(string $value): void
	{
		Configs::set('location_show_public', '0');

		$this->assertModifierIgnored('location', $value, null);
	}

	public function testGuestPlainTextDoesNotFindTheLocationHiddenFromGuests(): void
	{
		Configs::set('location_show_public', '0');

		$this->assertSearchMisses('Lindenweg', null);
	}

	#[DataProvider('locationTerms')]
	public function testUserFindsTheLocationHiddenOnlyFromGuests(string $terms): void
	{
		Configs::set('location_show_public', '0');

		$this->assertSearchFinds($terms, $this->userMayUpload1);
	}

	public function testUserLocationModifierIsIgnoredWhileTheLocationIsHiddenFromEverybody(): void
	{
		Configs::set('location_show', '0');

		$this->assertModifierIgnored('location', 'Lindenweg', $this->userMayUpload1);
	}

	public function testUserPlainTextDoesNotFindTheLocationHiddenFromEverybody(): void
	{
		Configs::set('location_show', '0');

		$this->assertSearchMisses('Lindenweg', $this->userMayUpload1);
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

	/**
	 * @return array<string,array{string}>
	 */
	public static function locationValues(): array
	{
		return [
			'contains' => ['Lindenweg'],
			'prefix' => ['17*'],
		];
	}

	// ---------------------------------------------------------------------------
	// Camera data
	// ---------------------------------------------------------------------------

	#[DataProvider('cameraModifiers')]
	public function testCameraModifierFiltersWhileTheCameraDataIsShown(string $modifier, string $value): void
	{
		$this->assertSearchFinds($modifier . ':' . $value, null);
		$this->assertSearchMisses($modifier . ':' . self::NO_MATCH, null);
	}

	#[DataProvider('cameraModifiers')]
	public function testGuestCameraModifierIsIgnoredWhileTheCameraDataIsHidden(string $modifier, string $value): void
	{
		Configs::set('display_exif_data', '0');

		$this->assertModifierIgnored($modifier, $value, null);
	}

	#[DataProvider('cameraModifiers')]
	public function testUserCameraModifierIsIgnoredWhileTheCameraDataIsHidden(string $modifier, string $value): void
	{
		Configs::set('display_exif_data', '0');

		$this->assertModifierIgnored($modifier, $value, $this->userMayUpload1);
	}

	public function testPlainTextFindsTheModelWhileItIsShown(): void
	{
		$this->assertSearchFinds('Labmodel', null);
	}

	public function testPlainTextDoesNotFindTheHiddenModel(): void
	{
		Configs::set('display_exif_data', '0');

		$this->assertSearchMisses('Labmodel', null);
		$this->assertSearchMisses('Labmodel', $this->userMayUpload1);
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function cameraModifiers(): array
	{
		return [
			'make' => ['make', 'Labmake'],
			'model' => ['model', 'Labmodel'],
			'lens' => ['lens', 'Labolens*'],
			'aperture' => ['aperture', '7.1'],
			'iso' => ['iso', '6400'],
			'shutter' => ['shutter', '1/321'],
			'focal' => ['focal', '123'],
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

	public function testTheTitleModifierFiltersWhileTheTitleIsShown(): void
	{
		$this->assertSearchMisses('title:' . self::NO_MATCH, null);
	}

	public function testGuestTitleModifierIsIgnoredWhileTheTitleIsHidden(): void
	{
		Configs::set('file_name_hidden', '1');

		$this->assertModifierIgnored('title', 'Quiet*', null);
	}

	public function testGuestPlainTextDoesNotFindTheHiddenTitle(): void
	{
		Configs::set('file_name_hidden', '1');

		$this->assertSearchMisses('"quiet garden"', null);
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
	 * The modifier adds no condition: the matching and a non-matching value
	 * return the same photos, photo4 among them.
	 */
	private function assertModifierIgnored(string $modifier, string $value, ?User $user): void
	{
		$found = $this->search($modifier . ':' . $value, $user);

		self::assertContains($this->photo4->id, $found, $modifier);
		self::assertEqualsCanonicalizing($found, $this->search($modifier . ':' . self::NO_MATCH, $user), $modifier);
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
