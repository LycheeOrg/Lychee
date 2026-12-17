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

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Events\PhotoCullingChanged;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-02, FR-129-05, FR-129-15, S-129-02, S-129-04 … 06,
 * S-129-16, T-129-20: `POST /api/v2/Photo::cull`.
 */
class PhotoCullTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testSetAndClearInThisAlbumOnly(): void
	{
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($y->id);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		$this->assertNoContent($response);
		self::assertSame(CullStatus::PICKED, $this->cullStatusOf($this->photo1, $this->album1));
		self::assertSame(CullStatus::UNFLAGGED, $this->cullStatusOf($this->photo1, $y));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::UNFLAGGED->value));
		$this->assertNoContent($response);
		self::assertSame(CullStatus::UNFLAGGED, $this->cullStatusOf($this->photo1, $this->album1));
	}

	/**
	 * Q-129-23 A: only -1, 0 and 1; no null, no words.
	 */
	public function testInvalidValueIsRefused(): void
	{
		foreach ([2, null, 'picked', 'unflagged'] as $value) {
			$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], $value));
			$this->assertUnprocessable($response);
		}
	}

	public function testAlbumMustBeRegularAndHoldThePhotos(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', [
			'album_id' => $this->tagAlbum1->id, 'photo_ids' => [$this->photo1->id], 'cull_status' => CullStatus::PICKED->value,
		]);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->subPhoto1], CullStatus::PICKED->value));
		$this->assertUnprocessable($response);
	}

	public function testRights(): void
	{
		$response = $this->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		$this->assertForbidden($response);

		$highlighter = User::factory()->create();
		AccessPermission::factory()->for_user($highlighter)->for_album($this->album1)->visible()->create(['grants_highlight' => true]);
		$response = $this->actingAs($highlighter)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		$this->assertForbidden($response);

		$culler = User::factory()->create();
		AccessPermission::factory()->for_user($culler)->for_album($this->album1)->visible()->create(['grants_cull' => true]);
		$response = $this->actingAs($culler)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::REJECTED->value));
		$this->assertNoContent($response);
		self::assertSame(CullStatus::REJECTED, $this->cullStatusOf($this->photo1, $this->album1));
	}

	public function testNonProIsRefused(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		$this->assertSupporterRequired($response);
		self::assertSame(CullStatus::UNFLAGGED, $this->cullStatusOf($this->photo1, $this->album1));
	}

	public function testEventAndStatsRecompute(): void
	{
		Event::fake([PhotoCullingChanged::class]);
		Queue::fake([RecomputeAlbumStatsJob::class]);

		$this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::PICKED->value));
		Event::assertDispatched(PhotoCullingChanged::class, fn (PhotoCullingChanged $e): bool => $e->album_id === $this->album1->id && $e->photo_ids === [$this->photo1->id]);
		Queue::assertNotPushed(RecomputeAlbumStatsJob::class);

		$this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], CullStatus::REJECTED->value));
		Queue::assertPushed(RecomputeAlbumStatsJob::class, fn (RecomputeAlbumStatsJob $job): bool => $job->album_id === $this->album1->id);
	}

	/**
	 * @param Photo[] $photos
	 *
	 * @return array<string,mixed>
	 */
	private function payload(Album $album, array $photos, mixed $status): array
	{
		return ['album_id' => $album->id, 'photo_ids' => array_map(fn (Photo $p) => $p->id, $photos), 'cull_status' => $status];
	}

	private function cullStatusOf(Photo $photo, Album $album): CullStatus
	{
		return CullStatus::from((int) DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->value('cull_status'));
	}
}
