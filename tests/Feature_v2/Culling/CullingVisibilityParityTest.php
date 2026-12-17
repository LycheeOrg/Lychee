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

use App\Actions\Search\Strategies\CullingValueStrategy;
use App\Constants\PhotoAlbum as PA;
use App\Contracts\Models\AbstractAlbum;
use App\DTO\Search\SearchToken;
use App\Enum\CullStatus;
use App\Enum\SearchModifier;
use App\Enum\VisibilityLevel;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Services\RejectedPhotosScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 129, NFR-129-06, Q-129-32, Q-129-39: the SQL side of "the viewer
 * receives this album's culling values" keeps, among the albums the viewer
 * may access, exactly the albums {@see AlbumPolicy::canSeeCulling()} allows,
 * at every level. Every `photo_album` row is rejected, and both SQL callers
 * run as they do in production: the `cull:rejected` search token
 * ({@see CullingValueStrategy}) and {@see RejectedPhotosScope} under
 * `hidden_from_everyone`.
 */
class CullingVisibilityParityTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		DB::table(PA::PHOTO_ALBUM)->update(['cull_status' => CullStatus::REJECTED->value]);
		Configs::set('rejected_photos_visibility', 'hidden_from_everyone');
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('culling_visibility', 'editor');
		Configs::set('rejected_photos_visibility', 'shown');
		parent::tearDown();
	}

	public function testOwnerWithUpload(): void
	{
		$this->assertParityAtEveryLevel($this->userMayUpload1);
	}

	public function testOwnerWithoutUpload(): void
	{
		$this->assertParityAtEveryLevel($this->userNoUpload);
	}

	public function testUserEditGrant(): void
	{
		$this->assertParityAtEveryLevel($this->userMayUpload2);
	}

	public function testGroupEditGrant(): void
	{
		$this->assertParityAtEveryLevel($this->userWithGroup1);
	}

	public function testCullAndHighlightGrants(): void
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create(['grants_cull' => true]);
		AccessPermission::factory()->for_user($user)->for_album($this->album3)->visible()->create(['grants_highlight' => true]);

		$this->assertParityAtEveryLevel($user);
	}

	public function testGuest(): void
	{
		$this->assertParityAtEveryLevel(null);
	}

	public function testGuestOnLockedAlbumBeforeAndAfterUnlock(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_edit' => true, 'password' => Hash::make('secret')]);

		$this->assertParityAtEveryLevel(null);

		Session::put(AlbumPolicy::UNLOCKED_ALBUMS_SESSION_KEY, [$this->album4->id]);
		$this->assertParityAtEveryLevel(null);
	}

	public function testAdmin(): void
	{
		$this->assertParityAtEveryLevel($this->admin);
	}

	private function assertParityAtEveryLevel(?User $user): void
	{
		foreach (VisibilityLevel::cases() as $visibility) {
			Configs::set('culling_visibility', $visibility->value);
			$this->assertParity($user, $visibility);
		}
	}

	private function assertParity(?User $user, VisibilityLevel $visibility): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}

		$albums = Album::query()->whereIn('albums.id', fn ($q) => $q->select('album_id')->from(PA::PHOTO_ALBUM))->get();
		$accessible = $albums->filter(fn (Album $a) => Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $a]))->pluck('id')->all();
		$gate = $albums->filter(fn (Album $a) => Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $a]))->pluck('id')->sort()->values()->all();

		self::assertSame($gate, $this->keptAmong($accessible, $this->searchedAlbumIds()), 'The cull: search token diverges from AlbumPolicy::canSeeCulling() under ' . $visibility->value);
		self::assertSame($gate, $this->keptAmong($accessible, $this->unhiddenAlbumIds($user)), 'RejectedPhotosScope diverges from AlbumPolicy::canSeeCulling() under ' . $visibility->value);
	}

	/**
	 * The albums with a row the `cull:rejected` token keeps, for the logged-in viewer.
	 *
	 * @return string[]
	 */
	private function searchedAlbumIds(): array
	{
		$query = Photo::query()->join(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'photos.id')->select(PA::ALBUM_ID);
		(new CullingValueStrategy('cull_status', CullStatus::fromToken(...)))->apply($query, new SearchToken(SearchModifier::CULL, null, null, 'rejected', false));

		return $query->toBase()->distinct()->pluck('album_id')->all();
	}

	/**
	 * The albums with a row {@see RejectedPhotosScope} keeps.
	 *
	 * @return string[]
	 */
	private function unhiddenAlbumIds(?User $user): array
	{
		$query = DB::table(PA::PHOTO_ALBUM)->select(PA::ALBUM_ID)->distinct();
		resolve(RejectedPhotosScope::class)->apply($query, $user);

		return $query->pluck('album_id')->all();
	}

	/**
	 * @param string[] $accessible
	 * @param string[] $kept
	 *
	 * @return string[]
	 */
	private function keptAmong(array $accessible, array $kept): array
	{
		$ids = array_values(array_intersect($accessible, $kept));
		sort($ids);

		return $ids;
	}
}
