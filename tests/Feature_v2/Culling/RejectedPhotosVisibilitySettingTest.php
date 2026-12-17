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

namespace Tests\Feature_v2\Culling;

use App\Enum\RejectedPhotosVisibility;
use App\Events\PhotoListingCacheFlushRequested;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-18, DO-129-06, API-129-09, S-129-21, T-129-24, T-129-40:
 * the hide-rejected setting is one instance config; albums carry no value of
 * their own (Q-129-22). With `culling_visibility` (DO-129-08), both culling
 * settings are Pro to change (level 2) and apply on every edition
 * (Q-129-28, Q-129-34, S-129-34).
 */
class RejectedPhotosVisibilitySettingTest extends BaseApiWithDataTest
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
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::SHOWN->value);
		Configs::set('culling_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testConfigIsAProSettingDefaultingToShown(): void
	{
		$row = DB::table('configs')->where('key', '=', 'rejected_photos_visibility')->first();
		self::assertNotNull($row);
		self::assertSame('shown', $row->value);
		self::assertSame(2, (int) $row->level);
	}

	public function testCullingVisibilityIsAProSettingDefaultingToEditor(): void
	{
		$row = DB::table('configs')->where('key', '=', 'culling_visibility')->first();
		self::assertNotNull($row);
		self::assertSame('editor', $row->value);
		self::assertSame('anonymous|authenticated|editor', $row->type_range);
		self::assertSame(2, (int) $row->level);
	}

	/**
	 * Q-129-34 A: without Pro the stored values apply but cannot be changed.
	 */
	public function testWithoutProTheSettingsCannotBeChanged(): void
	{
		foreach (['rejected_photos_visibility' => 'hidden_from_visitors', 'culling_visibility' => 'anonymous'] as $key => $value) {
			$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => $key, 'value' => $value]]]);
			$this->assertUnprocessable($response);
		}
		self::assertSame('shown', DB::table('configs')->where('key', '=', 'rejected_photos_visibility')->value('value'));
		self::assertSame('editor', DB::table('configs')->where('key', '=', 'culling_visibility')->value('value'));
	}

	public function testAlbumUpdateTakesNoHideRejectedValue(): void
	{
		$this->requirePro();

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => 'hidden_from_visitors']));
		$this->assertOk($response);
		$response->assertJsonMissingPath('rejected_photos_visibility');
		$response->assertJsonMissingPath('rejected_photos_visibility_default');
	}

	public function testEditableAlbumCarriesNoHideRejectedValue(): void
	{
		$this->requirePro();

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonMissingPath('resource.editable.rejected_photos_visibility');
		$response->assertJsonMissingPath('resource.editable.rejected_photos_visibility_default');
	}

	public function testAlbumConfigSendsTheInstanceSettingOnEveryEdition(): void
	{
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE->value);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('config.rejected_photos_visibility', 'hidden_from_everyone');

		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('config.rejected_photos_visibility', 'hidden_from_everyone');
	}

	/**
	 * `num_photos` counts rejects (Q-129-22): a change of the setting only
	 * flushes the photo listings. The admin changes it without Pro (Q-129-28).
	 */
	public function testInstanceChangeFlushesListingsAndRecomputesNoAlbum(): void
	{
		$this->requirePro();
		foreach (['rejected_photos_visibility' => 'hidden_from_visitors', 'culling_visibility' => 'authenticated'] as $key => $value) {
			Queue::fake([RecomputeAlbumStatsJob::class]);
			Event::fake([PhotoListingCacheFlushRequested::class]);

			$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => $key, 'value' => $value]]]);
			$this->assertOk($response);

			Queue::assertNotPushed(RecomputeAlbumStatsJob::class);
			Event::assertDispatched(PhotoListingCacheFlushRequested::class);
			self::assertSame($value, DB::table('configs')->where('key', '=', $key)->value('value'), $key);
		}
	}

	/**
	 * @param array<string,mixed> $extra
	 *
	 * @return array<string,mixed>
	 */
	private function payload(array $extra = []): array
	{
		return array_merge([
			'album_id' => $this->album1->id,
			'title' => $this->album1->title,
			'license' => 'none',
			'description' => '',
			'tags' => [],
			'photo_sorting_column' => null,
			'photo_sorting_order' => null,
			'album_sorting_column' => null,
			'album_sorting_order' => null,
			'album_aspect_ratio' => null,
			'photo_layout' => null,
			'copyright' => '',
			'is_compact' => false,
			'is_map_header' => false,
			'is_pinned' => false,
			'header_id' => null,
			'cover_id' => null,
			'album_timeline' => null,
			'photo_timeline' => null,
		], $extra);
	}
}
