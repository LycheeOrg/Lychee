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

namespace Tests\Precomputing\CoverSelection;

use App\Constants\PhotoAlbum as PA;
use App\DTO\PhotoSortingCriterion;
use App\Enum\ColumnSortingType;
use App\Enum\CullStatus;
use App\Enum\OrderSortingType;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Precomputing\Base\BasePrecomputingTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-05, FR-129-15, S-129-07, S-129-08, S-129-20, S-129-25,
 * T-129-17, T-129-23: covers and highlight sorting read the album's own row;
 * the automatic cover skips rejected photos on every edition (Q-129-26).
 */
class CoverCullingTest extends BasePrecomputingTest
{
	use RequirePro;

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	private User $owner;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->owner = User::factory()->may_upload()->create();
	}

	public function testCoverPrefersThePhotoHighlightedInThisAlbum(): void
	{
		$x = $this->album();
		$y = $this->album();
		$highlighted_in_y_only = $this->photoIn([$x, $y], taken: '2026-06-01');
		$highlighted_in_x = $this->photoIn([$x], taken: '2020-01-01');
		$this->highlight($highlighted_in_y_only, $y);
		$this->highlight($highlighted_in_x, $x);

		$this->recompute($x);

		self::assertSame($highlighted_in_x->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testADescendantRowHighlightCountsForTheCover(): void
	{
		$x = $this->album();
		$child = Album::factory()->children_of($x)->owned_by($this->owner)->create();
		$in_both = $this->photoIn([$x, $child], taken: '2026-06-01');
		$plain = $this->photoIn([$x], taken: '2020-01-01');
		// Highlighted in the child only: the child's row ranks it as highlighted for X (Q-129-27).
		$this->highlight($in_both, $child);
		$this->highlight($plain, $x);

		$this->recompute($x);

		self::assertSame($in_both->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testDescendantRowCountsForPhotosOnlyInTheDescendant(): void
	{
		$x = $this->album();
		$child = Album::factory()->children_of($x)->owned_by($this->owner)->create();
		$only_in_child = $this->photoIn([$child], taken: '2020-01-01');
		$this->photoIn([$x], taken: '2026-06-01');
		$this->highlight($only_in_child, $child);

		$this->recompute($x);

		self::assertSame($only_in_child->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testAlbumSortedByHighlightUsesItsOwnRows(): void
	{
		$x = $this->album(sorted_by_highlight: true);
		$y = $this->album(sorted_by_highlight: true);
		$first = $this->photoIn([$x, $y], taken: '2020-01-01');
		$second = $this->photoIn([$x, $y], taken: '2026-06-01');
		$this->highlight($first, $x);
		$this->highlight($second, $y);

		$response = $this->actingAs($this->owner)->getJsonWithData('Album::photos', ['album_id' => $x->id]);
		$this->assertOk($response);
		self::assertSame($first->id, $response->json('photos.0.id'));

		$response = $this->actingAs($this->owner)->getJsonWithData('Album::photos', ['album_id' => $y->id]);
		$this->assertOk($response);
		self::assertSame($second->id, $response->json('photos.0.id'));
	}

	public function testCoverSkipsRejectedPhotosOnPro(): void
	{
		$this->requirePro();
		$x = $this->album();
		$rejected = $this->photoIn([$x], taken: '2026-06-01');
		$kept = $this->photoIn([$x], taken: '2020-01-01');
		$this->highlight($rejected, $x);
		$this->reject($rejected, $x);

		$this->recompute($x);

		self::assertSame($kept->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testRejectingInADescendantOnlyCountsForPhotosOnlyThere(): void
	{
		$this->requirePro();
		$x = $this->album();
		$child = Album::factory()->children_of($x)->owned_by($this->owner)->create();
		$in_both = $this->photoIn([$x, $child], taken: '2026-06-01');
		$this->photoIn([$x], taken: '2020-01-01');
		// Rejected in the child only: its row in X is not rejected.
		$this->reject($in_both, $child);

		$this->recompute($x);

		self::assertSame($in_both->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testRejectedInXMayStillBeTheCoverThroughADescendantRow(): void
	{
		$this->requirePro();
		$x = $this->album();
		$child = Album::factory()->children_of($x)->owned_by($this->owner)->create();
		$in_both = $this->photoIn([$x, $child], taken: '2026-06-01');
		$this->photoIn([$x], taken: '2020-01-01');
		// Rejected in X only: the child's row is not rejected, so it stays a candidate (Q-129-27).
		$this->reject($in_both, $x);

		$this->recompute($x);

		self::assertSame($in_both->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testRejectingTheCoverPicksAnotherThroughTheEndpoint(): void
	{
		$this->requirePro();
		$x = $this->album();
		$newest = $this->photoIn([$x], taken: '2026-06-01');
		$older = $this->photoIn([$x], taken: '2020-01-01');
		$this->recompute($x);
		self::assertSame($newest->id, $x->refresh()->auto_cover_id_max_privilege);

		$response = $this->actingAs($this->owner)->postJson('Photo::cull', ['album_id' => $x->id, 'photo_ids' => [$newest->id], 'cull_status' => CullStatus::REJECTED->value]);
		$this->assertNoContent($response);

		self::assertSame($older->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	public function testExplicitCoverStaysEvenWhenRejected(): void
	{
		$this->requirePro();
		$x = $this->album();
		$cover = $this->photoIn([$x], taken: '2020-01-01');
		$this->photoIn([$x], taken: '2026-06-01');
		$x->cover_id = $cover->id;
		$x->save();
		$this->reject($cover, $x);

		$this->recompute($x);

		self::assertSame($cover->id, $x->refresh()->cover_id);
	}

	public function testWithoutProAStoredRejectIsStillNotTheCover(): void
	{
		// Q-129-26: rejects left from a lapsed Pro stay off the automatic cover.
		$x = $this->album();
		$rejected = $this->photoIn([$x], taken: '2026-06-01');
		$kept = $this->photoIn([$x], taken: '2020-01-01');
		$this->reject($rejected, $x);

		$this->recompute($x);

		self::assertSame($kept->id, $x->refresh()->auto_cover_id_max_privilege);
	}

	private function reject(Photo $photo, Album $album): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->update(['cull_status' => CullStatus::REJECTED->value]);
	}

	private function album(bool $sorted_by_highlight = false): Album
	{
		$album = Album::factory()->as_root()->owned_by($this->owner)->create();
		// Newest first: on a tie of the photo-wide highlight, the newer photo would win.
		$album->photo_sorting = $sorted_by_highlight ?
			new PhotoSortingCriterion(ColumnSortingType::IS_HIGHLIGHTED, OrderSortingType::DESC) :
			new PhotoSortingCriterion(ColumnSortingType::TAKEN_AT, OrderSortingType::DESC);
		$album->save();

		return $album;
	}

	/**
	 * @param Album[] $albums
	 */
	private function photoIn(array $albums, string $taken): Photo
	{
		$photo = Photo::factory()->owned_by($this->owner)->create(['taken_at' => Carbon::parse($taken . ' 12:00:00')]);
		$photo->albums()->attach(array_map(fn (Album $a) => $a->id, $albums));

		return $photo;
	}

	private function highlight(Photo $photo, Album $album): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->update(['is_highlighted' => true]);
		DB::table('photos')->where('id', '=', $photo->id)->update(['is_highlighted' => true]);
	}

	private function recompute(Album $album): void
	{
		new RecomputeAlbumStatsJob($album->id)->handle();
	}
}
