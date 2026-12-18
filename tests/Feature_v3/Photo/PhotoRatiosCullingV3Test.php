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

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-01, FR-129-08, FR-129-15, FR-129-16, API-129-04,
 * S-129-11, S-129-17, T-129-18, T-129-22: the v3 ratio tier of a regular
 * album reads its own `photo_album` row; culling values for curators, on
 * every edition (Q-129-28).
 */
class PhotoRatiosCullingV3Test extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('rejected_photos_visibility', 'shown');
		Configs::set('culling_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testEditorsGetTheCullingValues(): void
	{
		$this->requirePro();
		$this->cullPhoto1();

		foreach ([$this->userMayUpload1, $this->userMayUpload2, $this->admin, $this->viewerWith(['grants_edit' => true])] as $curator) {
			$json = $this->ratios($curator);
			self::assertSame([CullStatus::PICKED->value], $this->valuesOf($json, 'cull_statuses'), 'cull for ' . $curator->id);
			self::assertSame(['green'], $this->valuesOf($json, 'colour_labels'), 'colour for ' . $curator->id);
		}
	}

	public function testNonEditorsGetNoCullingValuesUnderEditor(): void
	{
		$this->requirePro();
		$this->cullPhoto1();

		// Q-129-32 B: the cull right does not show the values.
		foreach ([$this->viewerWith([]), $this->viewerWith(['grants_highlight' => true]), $this->viewerWith(['grants_cull' => true])] as $visitor) {
			$json = $this->ratios($visitor);
			self::assertArrayNotHasKey('cull_statuses', $json);
			self::assertArrayNotHasKey('colour_labels', $json);
		}
	}

	public function testValuesSurviveLosingPro(): void
	{
		$this->cullPhoto1();

		// Q-129-28: without Pro the curator still reads the stored values.
		$json = $this->ratios($this->userMayUpload1);
		self::assertSame([CullStatus::PICKED->value], $this->valuesOf($json, 'cull_statuses'));
		self::assertSame(['green'], $this->valuesOf($json, 'colour_labels'));
		self::assertArrayNotHasKey('cull_statuses', $this->ratios($this->viewerWith([])));

		$this->requirePro();
		self::assertSame([CullStatus::PICKED->value], $this->valuesOf($this->ratios($this->userMayUpload1), 'cull_statuses'));
	}

	/**
	 * Q-129-32 B: under `authenticated` any logged-in viewer of the album gets them.
	 */
	public function testAuthenticatedLevelShowsThemToEveryViewer(): void
	{
		$this->cullPhoto1();
		Configs::set('culling_visibility', 'authenticated');

		self::assertSame([CullStatus::PICKED->value], $this->valuesOf($this->ratios($this->viewerWith([])), 'cull_statuses'));
	}

	private function cullPhoto1(): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['cull_status' => CullStatus::PICKED->value, 'colour_label' => 'green']);
	}

	/**
	 * @param array<string,bool> $grants
	 */
	private function viewerWith(array $grants): User
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album1)->visible()->create($grants);

		return $user;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function ratios(User $user): array
	{
		$response = $this->actingAs($user)->getJsonV3("Albums/{$this->album1->id}/Photos");
		$this->assertOk($response);

		return $response->json();
	}

	/**
	 * The value of photo1 only (album1 holds other photos).
	 *
	 * @param array<string,mixed> $json
	 *
	 * @return array<int,mixed>
	 */
	private function valuesOf(array $json, string $field): array
	{
		$index = array_search($this->photo1->id, $json['ids'], true);
		self::assertIsInt($index);
		self::assertArrayHasKey($field, $json);

		return [$json[$field][$index]];
	}

	public function testHighlightIsTheAlbumRows(): void
	{
		$x = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach([$x->id, $y->id]);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $y->id)->update(['is_highlighted' => true]);
		DB::table('photos')->where('id', '=', $photo->id)->update(['is_highlighted' => true]);

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$x->id}/Photos");
		$this->assertOk($response);
		self::assertSame([false], $response->json('is_highlighteds'));

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$y->id}/Photos");
		$this->assertOk($response);
		self::assertSame([true], $response->json('is_highlighteds'));
	}

	/**
	 * NFR-129-01: the culling values and the hiding condition read the
	 * `photo_album` row the listing already joins, in its one query.
	 */
	public function testListingReadsThePhotoAlbumRowItAlreadyJoins(): void
	{
		$this->requirePro();
		$this->cullPhoto1();
		Configs::set('rejected_photos_visibility', 'hidden_from_everyone');

		foreach (['curator' => $this->userMayUpload1, 'visitor' => $this->viewerWith([])] as $who => $user) {
			DB::flushQueryLog();
			DB::enableQueryLog();
			$this->ratios($user);
			$log = DB::getQueryLog();
			DB::flushQueryLog();
			DB::disableQueryLog();

			// The listing query is the one joining the size variants for the ratio (see PhotoRatiosV3Test).
			$listing = array_values(array_filter($log, fn (array $q): bool => str_contains(strtolower((string) $q['query']), 'sv_original')));
			self::assertCount(1, $listing, $who);
			$sql = strtolower((string) $listing[0]['query']);
			$joins = substr_count($sql, 'join "photo_album"') + substr_count($sql, 'join `photo_album`');
			$sub_queries = substr_count($sql, 'from "photo_album"') + substr_count($sql, 'from `photo_album`');
			self::assertSame(1, $joins, $who . ' joins photo_album once: ' . $sql);
			self::assertSame(0, $sub_queries, $who . ' reads no other photo_album row: ' . $sql);
		}
	}
}
