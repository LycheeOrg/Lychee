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
use App\Events\PhotoCullingChanged;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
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

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testSetAndClearInThisAlbumOnly(): void
	{
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($y->id);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		$this->assertNoContent($response);
		self::assertSame('picked', $this->cullStatusOf($this->photo1, $this->album1));
		self::assertNull($this->cullStatusOf($this->photo1, $y));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], null));
		$this->assertNoContent($response);
		self::assertNull($this->cullStatusOf($this->photo1, $this->album1));
	}

	public function testInvalidValueIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'unflagged'));
		$this->assertUnprocessable($response);
	}

	public function testAlbumMustBeRegularAndHoldThePhotos(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', [
			'album_id' => $this->tagAlbum1->id, 'photo_ids' => [$this->photo1->id], 'cull_status' => 'picked',
		]);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->subPhoto1], 'picked'));
		$this->assertUnprocessable($response);
	}

	public function testRights(): void
	{
		$response = $this->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		$this->assertForbidden($response);

		$highlighter = User::factory()->create();
		AccessPermission::factory()->for_user($highlighter)->for_album($this->album1)->visible()->create(['grants_highlight' => true]);
		$response = $this->actingAs($highlighter)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		$this->assertForbidden($response);

		$culler = User::factory()->create();
		AccessPermission::factory()->for_user($culler)->for_album($this->album1)->visible()->create(['grants_cull' => true]);
		$response = $this->actingAs($culler)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'rejected'));
		$this->assertNoContent($response);
		self::assertSame('rejected', $this->cullStatusOf($this->photo1, $this->album1));
	}

	public function testNonProIsRefused(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		$this->assertSupporterRequired($response);
		self::assertNull($this->cullStatusOf($this->photo1, $this->album1));
	}

	public function testEventAndStatsRecompute(): void
	{
		Event::fake([PhotoCullingChanged::class]);
		Queue::fake([RecomputeAlbumStatsJob::class]);

		$this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'picked'));
		Event::assertDispatched(PhotoCullingChanged::class, fn (PhotoCullingChanged $e) => $e->album_id === $this->album1->id && $e->photo_ids === [$this->photo1->id]);
		Queue::assertNotPushed(RecomputeAlbumStatsJob::class);

		$this->actingAs($this->userMayUpload1)->postJson('Photo::cull', $this->payload($this->album1, [$this->photo1], 'rejected'));
		Queue::assertPushed(RecomputeAlbumStatsJob::class, fn (RecomputeAlbumStatsJob $job) => $job->album_id === $this->album1->id);
	}

	/**
	 * @param Photo[] $photos
	 *
	 * @return array<string,mixed>
	 */
	private function payload(Album $album, array $photos, ?string $status): array
	{
		return ['album_id' => $album->id, 'photo_ids' => array_map(fn (Photo $p) => $p->id, $photos), 'cull_status' => $status];
	}

	private function cullStatusOf(Photo $photo, Album $album): ?string
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->value('cull_status');
	}
}
