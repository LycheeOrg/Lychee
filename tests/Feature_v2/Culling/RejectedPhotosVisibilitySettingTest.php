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
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Album;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-18, DO-129-06, API-129-09, S-129-21, T-129-24: the
 * hide-rejected setting, instance default and album override.
 */
class RejectedPhotosVisibilitySettingTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function tearDown(): void
	{
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::SHOWN->value);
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

	public function testAlbumValueSetClearedAndKeptWhenOmitted(): void
	{
		$this->requirePro();

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => 'hidden_from_visitors']));
		$this->assertOk($response);
		$response->assertJsonPath('rejected_photos_visibility', 'hidden_from_visitors');
		self::assertSame(RejectedPhotosVisibility::HIDDEN_FROM_VISITORS, $this->fresh()->rejected_photos_visibility);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload());
		$this->assertOk($response);
		self::assertSame(RejectedPhotosVisibility::HIDDEN_FROM_VISITORS, $this->fresh()->rejected_photos_visibility);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => null]));
		$this->assertOk($response);
		self::assertNull($this->fresh()->rejected_photos_visibility);
	}

	public function testInvalidValueIsRefused(): void
	{
		$this->requirePro();

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => 'hidden']));
		$this->assertUnprocessable($response);
	}

	public function testNonNullValueWithoutProIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => 'hidden_from_everyone']));
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => null]));
		$this->assertOk($response);
	}

	public function testEffectiveValueFallsBackToTheInstanceConfig(): void
	{
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE->value);

		self::assertSame(RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE, $this->fresh()->getEffectiveRejectedPhotosVisibility());

		DB::table('albums')->where('id', '=', $this->album1->id)->update(['rejected_photos_visibility' => 'shown']);
		self::assertSame(RejectedPhotosVisibility::SHOWN, $this->fresh()->getEffectiveRejectedPhotosVisibility());
	}

	/**
	 * The album edit drawer labels its "Default" entry with the instance value,
	 * also while the album overrides it (UI mock-up of FR-129-18).
	 */
	public function testEditableAlbumCarriesItsOwnValueAndTheInstanceDefault(): void
	{
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::HIDDEN_FROM_VISITORS->value);
		DB::table('albums')->where('id', '=', $this->album1->id)->update(['rejected_photos_visibility' => 'hidden_from_everyone']);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.editable.rejected_photos_visibility', 'hidden_from_everyone');
		$response->assertJsonPath('resource.editable.rejected_photos_visibility_default', 'hidden_from_visitors');
	}

	public function testAlbumConfigExposesTheEffectiveValueOnPro(): void
	{
		DB::table('albums')->where('id', '=', $this->album1->id)->update(['rejected_photos_visibility' => 'hidden_from_everyone']);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('config.rejected_photos_visibility', 'shown');

		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('config.rejected_photos_visibility', 'hidden_from_everyone');
	}

	public function testAlbumChangeRecomputesTheAlbum(): void
	{
		$this->requirePro();
		Queue::fake([RecomputeAlbumStatsJob::class]);

		$this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['rejected_photos_visibility' => 'hidden_from_visitors']));

		Queue::assertPushed(RecomputeAlbumStatsJob::class, fn (RecomputeAlbumStatsJob $job) => $job->album_id === $this->album1->id);
	}

	public function testInstanceChangeRecomputesTheAlbumsOnDefault(): void
	{
		$this->requirePro();
		DB::table('albums')->where('id', '=', $this->album2->id)->update(['rejected_photos_visibility' => 'shown']);
		Queue::fake([RecomputeAlbumStatsJob::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', [
			'configs' => [['key' => 'rejected_photos_visibility', 'value' => 'hidden_from_visitors']],
		]);
		$this->assertOk($response);

		Queue::assertPushed(RecomputeAlbumStatsJob::class, fn (RecomputeAlbumStatsJob $job) => $job->album_id === $this->album1->id);
		Queue::assertNotPushed(RecomputeAlbumStatsJob::class, fn (RecomputeAlbumStatsJob $job) => $job->album_id === $this->album2->id);
	}

	private function fresh(): Album
	{
		return Album::query()->findOrFail($this->album1->id);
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
