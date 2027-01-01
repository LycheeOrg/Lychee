<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Search;

use App\Events\PhotoListingCacheFlushRequested;
use App\Models\Configs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * `GET /api/v3/Search/Photos` compares a term only with the fields the viewer
 * is shown, and changing one of the settings that decide this evicts the
 * cached search results. The full matrix runs on the v2 route in
 * {@see \Tests\Feature_v2\Search\SearchHiddenFieldsTest}: both routes build
 * their query in `PhotoSearch::sqlQuery()`.
 */
class SearchV3HiddenFieldsTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();

		DB::table('photos')->where('id', $this->photo4->id)->update([
			'title' => 'Quiet garden',
			'description' => null,
			'location' => '17, Lindenweg, Musterdorf',
			'model' => 'Labmodel',
			'lens' => 'Labolens 35mm',
		]);

		Configs::set('search_public', '1');
		Configs::set('location_show', '1');
		Configs::set('location_show_public', '1');
		Configs::set('display_exif_data', '1');
		Configs::set('file_name_hidden', '0');
	}

	/**
	 * @param array<string,string> $hidden the settings that hide the field from a guest
	 */
	#[DataProvider('hiddenFields')]
	public function testPlainTextFindsAFieldOnlyWhileItIsShown(string $terms, array $hidden): void
	{
		self::assertContains($this->photo4->id, $this->search($terms), $terms);

		foreach ($hidden as $key => $value) {
			Configs::set($key, $value);
		}

		self::assertNotContains($this->photo4->id, $this->search($terms), $terms);
	}

	/**
	 * @return array<string,array{string,array<string,string>}>
	 */
	public static function hiddenFields(): array
	{
		return [
			'location' => ['Lindenweg', ['location_show_public' => '0']],
			'model' => ['Labmodel', ['display_exif_data' => '0']],
			'title' => ['"quiet garden"', ['file_name_hidden' => '1']],
		];
	}

	public function testTheModifierOfAHiddenFieldIsIgnored(): void
	{
		self::assertNotContains($this->photo4->id, $this->search('lens:Nomatch'));

		Configs::set('display_exif_data', '0');

		$found = $this->search('lens:Labolens');
		self::assertContains($this->photo4->id, $found);
		self::assertEqualsCanonicalizing($found, $this->search('lens:Nomatch'));
	}

	public function testHidingTheLocationFromGuestsEvictsTheirCachedSearch(): void
	{
		config(['features.enable-caching' => true]);
		Configs::set('managed_cache_enabled', '1');
		Configs::set('managed_cache_albums_enabled', '1');

		self::assertContains($this->photo4->id, $this->search('Lindenweg'));

		$this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [['key' => 'location_show_public', 'value' => '0']],
		])->assertOk();
		Auth::logout();

		self::assertNotContains($this->photo4->id, $this->search('Lindenweg'));
	}

	#[DataProvider('visibilitySettings')]
	public function testChangingAVisibilitySettingFlushesTheSearchResults(string $key, string $value): void
	{
		// `file_name_hidden` is a Supporter Edition setting.
		$this->requireSe();
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => $key, 'value' => $value]]]);

		$this->assertOk($response);
		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function visibilitySettings(): array
	{
		return [
			'location_show' => ['location_show', '0'],
			'location_show_public' => ['location_show_public', '0'],
			'display_exif_data' => ['display_exif_data', '0'],
			'file_name_hidden' => ['file_name_hidden', '1'],
		];
	}

	/**
	 * @return string[] the ids of the photos found
	 */
	private function search(string $terms): array
	{
		$response = $this->getJsonV3('Search/Photos', ['terms' => base64_encode($terms)]);
		$this->assertOk($response);

		return $response->json('ids');
	}
}
