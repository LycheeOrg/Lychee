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

namespace Tests\Feature_v2\Base;

use App\Enum\UserGroupRole;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Palette;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\TagAlbum;
use App\Models\User;
use App\Models\UserGroup;
use Tests\Support\SharedFixtures;
use Tests\Traits\CleansPublicUploads;
use Tests\Traits\RequiresEmptyJobsHistory;
use Tests\Traits\RequiresEmptyLiveMetrics;
use Tests\Traits\RequiresEmptyOrders;
use Tests\Traits\RequiresEmptyPurchasables;
use Tests\Traits\RequiresEmptyRenamerRules;
use Tests\Traits\RequiresEmptyWebAuthnCredentials;

/**
 * BaseApiWithDataTest serves as a foundational testing class for Lychee's API features.
 *
 * Goal: This class provides a comprehensive test environment with pre-configured data
 * structures to simulate various user scenarios and permissions within the Lychee photo
 * management system.
 *
 * Architecture:
 * - Extends BaseApiTest for core API testing functionality
 * - Incorporates multiple traits for test environment setup and teardown
 * - Builds the data structure below once per PHPUnit process and shares it with every test, each test
 *   rolled back and given its own copies of the models (Feature 120, ADR-120-02)
 * - Creates a complete hierarchical data structure with users, albums, photos, permissions, and groups
 *
 * Data Structure Graph:
 * - 👥 Users:
 *   ├─ 👑 admin (god allmighty)
 *   │  └─ 📁 album5 (root)
 *   │
 *   ├─ 👤 userMayUpload1
 *   │  ├─ 📁 album1 (root)
 *   │  │  ├─ 🔑 perm1 (👤 userMayUpload2)
 *   │  │  ├─ 🔑 perm11 (👥 group1 → album1)
 *   │  │  ├─ 🖼️ photo1 (🏷️ `test`, 🎨 palette)
 *   │  │  ├─ 🖼️ photo1b
 *   │  │  └─ 📁 subAlbum1
 *   │  │     └─ 🖼️ subPhoto1
 *   │  ├─ 🏷️ tagAlbum1 (linked to `test`)
 *   │  └─ 🖼️ photoUnsorted
 *   │
 *   ├─ 👤 userMayUpload2
 *   │  └─ 📁 album2 (root)
 *   │     ├─ 🖼️ photo2
 *   │     └─ 📁 subAlbum2
 *   │        └─ 🖼️ subPhoto2
 *   │
 *   ├─ 👤 userNoUpload
 *   │  └─ 📁 album3 (root)
 *   │     └─ 🖼️ photo3
 *   │
 *   └─ 👤 userLocked
 *      └─ 📁 album4 (root)
 *         ├─ 🔑 perm4 (🌐 public visibility)
 *         ├─ 🖼️ photo4
 *         └─ 📁 subAlbum4 (🌐 public visibility)
 *            ├─ 🔑 perm44 (🌐 public visibility)
 *            └─ 🖼️ subPhoto4
 * - 👥 Groups:
 *   ├─ 👥 group1 (contains 👤 userWithGroup1, 👤 userWithGroupAdmin )
 *   └─ 👥 group2
 */
abstract class BaseApiWithDataTest extends BaseApiTest
{
	// The fixture tables are guarded by the shared fixtures (Tests\Support\SharedFixtures): these traits cover the rest.
	use RequiresEmptyPurchasables;
	use RequiresEmptyOrders;
	use RequiresEmptyLiveMetrics;
	use RequiresEmptyWebAuthnCredentials;
	use RequiresEmptyRenamerRules;
	use RequiresEmptyJobsHistory;
	use CleansPublicUploads;

	protected User $admin;
	protected User $userMayUpload1;
	protected User $userMayUpload2;
	protected User $userNoUpload;
	protected User $userLocked;

	// album 1 belongs to userMayUpload1
	protected Album $album1;
	protected Album $subAlbum1;
	protected TagAlbum $tagAlbum1;
	protected Photo $photo1;
	protected Photo $photo1b;
	protected Photo $subPhoto1;
	protected Photo $photoUnsorted;

	protected Palette $palette1;

	// album 2 belongs to userMayUpload2
	protected Album $album2;
	protected Album $subAlbum2;
	protected Photo $photo2;
	protected Photo $subPhoto2;

	// album 3 belongs to userNoUpload
	protected Album $album3;
	protected Photo $photo3;

	// Tags
	protected Tag $tag_test;

	// album 4 belongs to userLocked
	// album 4 is visible without being logged in
	protected Album $album4;
	protected Album $subAlbum4;
	protected Photo $photo4;
	protected Photo $subPhoto4;

	// album 5 belongs to admin and is empty
	protected Album $album5;

	protected AccessPermission $perm1;
	protected AccessPermission $perm4;
	protected AccessPermission $perm44;
	protected AccessPermission $perm11;

	protected UserGroup $group1;
	protected UserGroup $group2;
	protected User $userWithGroupAdmin;
	protected User $userWithGroup1;

	/**
	 * Set to `false` in a class whose tests commit, for example by changing the schema (Feature 120, FR-120-12).
	 * Such a class builds the fixtures for each test inside its transaction, as before Feature 120.
	 */
	protected static bool $share_fixtures = true;

	protected static function sharesFixtures(): bool
	{
		return static::$share_fixtures;
	}

	/**
	 * Builds the fixture set described above. Every subclass shares it, built once per PHPUnit process
	 * and committed (Feature 120, ADR-120-02).
	 *
	 * @return array<string,mixed> the fixture models, keyed by the name of the property they go to
	 */
	protected static function buildSharedFixtures(): array
	{
		$admin = User::factory()->may_administrate()->create();
		$userMayUpload1 = User::factory()->may_upload()->create();
		$userMayUpload2 = User::factory()->may_upload()->create();
		$userNoUpload = User::factory()->create();
		$userLocked = User::factory()->locked()->create();

		$group1 = UserGroup::factory()->create();
		$group2 = UserGroup::factory()->create();
		$userWithGroup1 = User::factory()->with_group($group1)->create();
		$userWithGroupAdmin = User::factory()->with_group($group1, UserGroupRole::ADMIN)->create();

		$tag_test = Tag::factory()->with_name('test')->create();

		$album1 = Album::factory()->as_root()->owned_by($userMayUpload1)->create();
		$photo1 = Photo::factory()->owned_by($userMayUpload1)->with_GPS_coordinates()->with_tags([$tag_test])->with_palette()->in($album1)->create();
		$palette1 = $photo1->palette;
		$photo1b = Photo::factory()->owned_by($userMayUpload1)->with_subGPS_coordinates()->in($album1)->create();
		$subAlbum1 = Album::factory()->children_of($album1)->owned_by($userMayUpload1)->create();
		$subPhoto1 = Photo::factory()->owned_by($userMayUpload1)->with_GPS_coordinates()->in($subAlbum1)->create();
		$tagAlbum1 = TagAlbum::factory()->owned_by($userMayUpload1)->of_tags([$tag_test])->create();

		$album2 = Album::factory()->as_root()->owned_by($userMayUpload2)->create();
		$photo2 = Photo::factory()->owned_by($userMayUpload2)->with_GPS_coordinates()->in($album2)->create();

		$subAlbum2 = Album::factory()->children_of($album2)->owned_by($userMayUpload2)->create();
		$subPhoto2 = Photo::factory()->owned_by($userMayUpload2)->with_GPS_coordinates()->in($subAlbum2)->create();

		$photoUnsorted = Photo::factory()->owned_by($userMayUpload1)->with_GPS_coordinates()->create();

		$album3 = Album::factory()->as_root()->owned_by($userNoUpload)->create();
		$photo3 = Photo::factory()->owned_by($userNoUpload)->with_GPS_coordinates()->in($album3)->create();

		$album4 = Album::factory()->as_root()->owned_by($userLocked)->create();
		$photo4 = Photo::factory()->owned_by($userLocked)->with_GPS_coordinates()->in($album4)->create();
		$subAlbum4 = Album::factory()->children_of($album4)->owned_by($userLocked)->create();
		$subPhoto4 = Photo::factory()->owned_by($userLocked)->with_GPS_coordinates()->in($subAlbum4)->create();

		$perm4 = AccessPermission::factory()->public()->visible()->for_album($album4)->create();
		$perm44 = AccessPermission::factory()->public()->visible()->for_album($subAlbum4)->create();

		$perm1 = AccessPermission::factory()
			->for_user($userMayUpload2)
			->for_album($album1)
			->visible()
			->grants_edit()
			->grants_delete()
			->grants_move()
			->grants_upload()
			->grants_download()
			->grants_full_photo()
			->create();

		$perm11 = AccessPermission::factory()
			->for_user_group($group1)
			->for_album($album1)
			->visible()
			->grants_edit()
			->grants_delete()
			->grants_move()
			->grants_upload()
			->grants_download()
			->grants_full_photo()
			->create();

		$album5 = Album::factory()->as_root()->owned_by($admin)->create();

		$jobs = [
			new RecomputeAlbumStatsJob($subAlbum1->id),
			new RecomputeAlbumStatsJob($subAlbum2->id),
			new RecomputeAlbumStatsJob($album3->id),
			new RecomputeAlbumStatsJob($subAlbum4->id),
			new RecomputeAlbumStatsJob($album5->id),
		];
		foreach ($jobs as $job) {
			$job->handle();
		}

		Configs::set('owner_id', $admin->id);

		return [
			'admin' => $admin,
			'userMayUpload1' => $userMayUpload1,
			'userMayUpload2' => $userMayUpload2,
			'userNoUpload' => $userNoUpload,
			'userLocked' => $userLocked,
			'group1' => $group1,
			'group2' => $group2,
			'userWithGroup1' => $userWithGroup1,
			'userWithGroupAdmin' => $userWithGroupAdmin,
			'tag_test' => $tag_test,
			'album1' => $album1,
			'photo1' => $photo1,
			'palette1' => $palette1,
			'photo1b' => $photo1b,
			'subAlbum1' => $subAlbum1,
			'subPhoto1' => $subPhoto1,
			'tagAlbum1' => $tagAlbum1,
			'album2' => $album2,
			'photo2' => $photo2,
			'subAlbum2' => $subAlbum2,
			'subPhoto2' => $subPhoto2,
			'photoUnsorted' => $photoUnsorted,
			'album3' => $album3,
			'photo3' => $photo3,
			'album4' => $album4,
			'photo4' => $photo4,
			'subAlbum4' => $subAlbum4,
			'subPhoto4' => $subPhoto4,
			'perm4' => $perm4,
			'perm44' => $perm44,
			'perm1' => $perm1,
			'perm11' => $perm11,
			'album5' => $album5,
		];
	}

	protected function setUp(): void
	{
		parent::setUp();

		if (static::sharesFixtures()) {
			$fixtures = SharedFixtures::restore();
		} else {
			$fixtures = static::buildSharedFixtures();
			// An opted-out test commits: remove its rows once the transaction is rolled back.
			$this->beforeApplicationDestroyed(fn () => SharedFixtures::wipe());
		}
		foreach ($fixtures as $property => $model) {
			$this->{$property} = $model;
		}

		$this->withoutVite();
	}
}
