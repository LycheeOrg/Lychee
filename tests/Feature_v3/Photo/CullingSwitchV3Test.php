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
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\PhotoListingCacheFlushRequested;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Configs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-21, S-129-36, S-129-37, T-129-116: the `culling_enabled`
 * switch, off by default (Q-129-42 A), turns cull statuses and colour labels
 * off altogether, reading and hiding included, on a Pro instance too
 * (Q-129-41 A); stored values are kept. The culling settings sit under Pro
 * and require it (Q-129-43 A).
 */
class CullingSwitchV3Test extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('culling_visibility', 'anonymous');
		Configs::set('rejected_photos_visibility', 'hidden_from_visitors');
		AccessPermission::factory()->public()->visible()->for_album($this->album1)->create();
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['cull_status' => CullStatus::REJECTED->value, 'colour_label' => 'green']);
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('culling_visibility', 'editor');
		Configs::set('rejected_photos_visibility', 'shown');
		$this->resetPro();
		parent::tearDown();
	}

	public function testSwitchIsAProSettingOffByDefault(): void
	{
		$row = DB::table('configs')->where('key', '=', 'culling_enabled')->first();
		self::assertNotNull($row);
		self::assertSame('0', $row->value);
		self::assertSame('0|1', $row->type_range);
		self::assertSame('Mod Pro', $row->cat);
		self::assertSame(2, (int) $row->level);
	}

	/**
	 * Q-129-43 A: highlight works on every edition, its setting stays in Gallery.
	 */
	public function testCullingSettingsSitUnderProAndRequireTheSwitch(): void
	{
		foreach (['culling_visibility', 'rejected_photos_visibility'] as $key) {
			$row = DB::table('configs')->where('key', '=', $key)->first();
			self::assertSame('Mod Pro', $row->cat, $key);
			self::assertSame('culling_enabled', $row->required_keys, $key);
		}
		$row = DB::table('configs')->where('key', '=', 'highlight_visibility')->first();
		self::assertSame('Gallery', $row->cat);
		self::assertNull($row->required_keys);
	}

	public function testWithoutProTheSwitchCannotBeChanged(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'culling_enabled', 'value' => '1']]]);
		$this->assertUnprocessable($response);
		self::assertSame('0', DB::table('configs')->where('key', '=', 'culling_enabled')->value('value'));
	}

	/**
	 * Values, hiding and `can_cull` change: photo and album listings are
	 * flushed; the automatic cover does not depend on the switch.
	 */
	public function testAChangeFlushesListingsAndRecomputesNoAlbum(): void
	{
		Queue::fake([RecomputeAlbumStatsJob::class]);
		Event::fake([PhotoListingCacheFlushRequested::class, AlbumListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'culling_enabled', 'value' => '1']]]);
		$this->assertOk($response);

		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
		Event::assertDispatched(AlbumListingCacheFlushRequested::class);
		Queue::assertNotPushed(RecomputeAlbumStatsJob::class);
	}

	public function testOffNobodyMayCullAdminsIncluded(): void
	{
		foreach ([$this->userMayUpload1, $this->admin] as $user) {
			$response = $this->actingAs($user)->postJson('Photo::cull', ['album_id' => $this->album1->id, 'photo_ids' => [$this->photo1->id], 'cull_status' => CullStatus::PICKED->value]);
			$this->assertForbidden($response);
			$response = $this->actingAs($user)->postJson('Photo::colourLabel', ['album_id' => $this->album1->id, 'photo_ids' => [$this->photo1->id], 'colour_label' => 'red']);
			$this->assertForbidden($response);

			$response = $this->actingAs($user)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
			$this->assertOk($response);
			$response->assertJsonPath('resource.rights.can_cull', false);
		}
		$this->assertStoredValuesKept();
	}

	public function testOffNobodyReceivesTheValuesAdminsIncluded(): void
	{
		foreach ([$this->userMayUpload1, $this->admin] as $user) {
			$response = $this->actingAs($user)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
			$this->assertOk($response);
			$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
			self::assertNull($photo['cull_status']);
			self::assertNull($photo['colour_label']);

			$response = $this->actingAs($user)->getJsonV3("Albums/{$this->album1->id}/Photos");
			$this->assertOk($response);
			self::assertArrayNotHasKey('cull_statuses', $response->json());
			self::assertArrayNotHasKey('colour_labels', $response->json());
		}
	}

	public function testOffSearchTokensFindNothing(): void
	{
		foreach ([$this->userMayUpload1, $this->admin] as $user) {
			foreach (['label:green', 'cull:rejected'] as $terms) {
				$response = $this->actingAs($user)->getJsonV3('Search/Photos', ['terms' => base64_encode($terms)]);
				$this->assertOk($response);
				self::assertSame([], $response->json('ids'), $terms);
			}
		}
	}

	public function testOffNothingIsHidden(): void
	{
		self::assertContains($this->photo1->id, $this->guestRatioIds());

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('config.rejected_photos_visibility', 'shown');
	}

	public function testOffCullGrantIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', [
			'user_ids' => [$this->userNoUpload->id],
			'group_ids' => [],
			'album_ids' => [$this->album1->id],
			'grants_edit' => false,
			'grants_move' => false,
			'grants_delete' => false,
			'grants_download' => false,
			'grants_full_photo_access' => false,
			'grants_upload' => false,
			'grants_highlight' => false,
			'grants_cull' => true,
		]);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', [
			'perm_id' => $this->perm1->id,
			'grants_edit' => false,
			'grants_move' => false,
			'grants_delete' => false,
			'grants_download' => false,
			'grants_full_photo_access' => false,
			'grants_upload' => false,
			'grants_highlight' => false,
			'grants_cull' => true,
		]);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', [
			'album_id' => $this->album1->id,
			'is_public' => true,
			'is_link_required' => false,
			'is_nsfw' => false,
			'grants_download' => false,
			'grants_upload' => false,
			'grants_full_photo_access' => false,
			'grants_highlight' => false,
			'grants_cull' => true,
		]);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);
	}

	public function testInitCarriesTheSwitch(): void
	{
		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJsonPath('is_culling_enabled', false);

		Configs::set('culling_enabled', true);
		$response = $this->getJson('Gallery::Init');
		$this->assertOk($response);
		$response->assertJsonPath('is_culling_enabled', true);
	}

	public function testOnBringsEveryEffectBack(): void
	{
		Configs::set('culling_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
		self::assertSame(CullStatus::REJECTED->value, $photo['cull_status']);
		self::assertSame('green', $photo['colour_label']);

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Search/Photos', ['terms' => base64_encode('label:green')]);
		$this->assertOk($response);
		self::assertSame([$this->photo1->id], $response->json('ids'));

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_cull', true);
		$response->assertJsonPath('config.rejected_photos_visibility', 'hidden_from_visitors');

		self::assertNotContains($this->photo1->id, $this->guestRatioIds());
	}

	private function assertStoredValuesKept(): void
	{
		$row = DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)->first();
		self::assertSame(CullStatus::REJECTED->value, (int) $row->cull_status);
		self::assertSame('green', $row->colour_label);
	}

	/**
	 * @return string[]
	 */
	private function guestRatioIds(): array
	{
		Auth::logout();
		$response = $this->getJsonV3("Albums/{$this->album1->id}/Photos");
		$this->assertOk($response);

		return $response->json('ids');
	}
}
