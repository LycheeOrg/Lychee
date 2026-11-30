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

namespace Tests\Unit\Actions\Photo;

use App\Actions\Photo\MoveOrDuplicate;
use App\Actions\Shop\PurchasableService;
use App\Contracts\Models\AbstractAlbum;
use App\Events\AlbumSaved;
use App\Events\PhotoDeleted;
use App\Events\PhotoMoved;
use App\Events\PhotoSaved;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Models\PurchasablePrice;
use App\Models\User;
use App\Notifications\PhotoAdded;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\AbstractTestCase;

class MoveOrDuplicateTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/**
	 * Regression test: moving photos to the root album (i.e. $to_album ===
	 * null) must still dispatch PhotoSaved for the moved photos so that
	 * listeners depending on a photo's containing albums (e.g. the
	 * PersonAlbum "matching albums" cache) are invalidated. Before the fix,
	 * PhotoSaved was only dispatched when a link was gained ($to_album !==
	 * null), so a move to root silently skipped it.
	 */
	public function testMoveToRootAlbumDispatchesPhotoSaved(): void
	{
		// Fake only the app-level events dispatched by MoveOrDuplicate::do():
		// a blanket Event::fake() would also intercept Eloquent's internal
		// model lifecycle events (creating/saved/...), which the nested-set
		// album factories in this test rely on.
		Event::fake([AlbumSaved::class, PhotoDeleted::class, PhotoSaved::class, PhotoMoved::class]);

		$user = User::factory()->create();
		/** @var Album&AbstractAlbum $album */
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$photo->albums()->attach($album->id);

		$move_action = new MoveOrDuplicate(resolve(PurchasableService::class));
		$move_action->do(collect([$photo]), $album, null);

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event) => $event->photo_ids === [$photo->id]);
		// A move to root is not a cross-album move: PhotoMoved must not fire.
		Event::assertNotDispatched(PhotoMoved::class);
	}

	public function testCrossAlbumMoveDispatchesPhotoSavedAndPhotoMoved(): void
	{
		// Fake only the app-level events dispatched by MoveOrDuplicate::do():
		// a blanket Event::fake() would also intercept Eloquent's internal
		// model lifecycle events (creating/saved/...), which the nested-set
		// album factories in this test rely on.
		Event::fake([AlbumSaved::class, PhotoDeleted::class, PhotoSaved::class, PhotoMoved::class]);

		$user = User::factory()->create();
		/** @var Album&AbstractAlbum $source_album */
		$source_album = Album::factory()->as_root()->owned_by($user)->create();
		$dest_album = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$photo->albums()->attach($source_album->id);

		$move_action = new MoveOrDuplicate(resolve(PurchasableService::class));
		$move_action->do(collect([$photo]), $source_album, $dest_album);

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event) => $event->photo_ids === [$photo->id]);
		Event::assertDispatched(PhotoMoved::class, fn (PhotoMoved $event) => $event->photo_ids === [$photo->id] &&
			$event->from_album_id === $source_album->id &&
			$event->to_album_id === $dest_album->id);
	}

	/**
	 * Each moved photo notifies the admins, the owner of its albums and the users they are shared with,
	 * but never the user who moved it nor a user without an email address.
	 */
	public function testMoveNotifiesAdminsOwnersAndSharedUsersOncePerPhoto(): void
	{
		$this->fakeMoveEvents();
		Notification::fake();
		Configs::set('new_photos_notification', true);

		$actor = User::factory()->may_upload()->create();
		$admin = User::factory()->may_administrate()->create();
		$dest_owner = User::factory()->create();
		$shared_user = User::factory()->create();
		$shared_user_without_email = User::factory()->create(['email' => null]);

		/** @var Album&AbstractAlbum $source_album */
		$source_album = Album::factory()->as_root()->owned_by($actor)->create();
		$dest_album = Album::factory()->as_root()->owned_by($dest_owner)->create();
		AccessPermission::factory()->for_user($shared_user)->for_album($dest_album)->create();
		AccessPermission::factory()->for_user($shared_user_without_email)->for_album($dest_album)->create();
		$photos = $this->photosIn($source_album, $actor, 2);

		$this->actingAs($actor);
		$this->moveAction()->do($photos, $source_album, $dest_album);
		Configs::set('new_photos_notification', false);

		foreach ([$admin, $dest_owner, $shared_user] as $recipient) {
			Notification::assertSentToTimes($recipient, PhotoAdded::class, 2);
			foreach ($photos as $photo) {
				Notification::assertSentTo($recipient, PhotoAdded::class, fn (PhotoAdded $notification) => $notification->toArray($recipient)['id'] === $photo->id);
			}
		}
		Notification::assertNotSentTo($actor, PhotoAdded::class);
		Notification::assertNotSentTo($shared_user_without_email, PhotoAdded::class);
	}

	/**
	 * The notification and purchasable lookups run once per move, not once per photo.
	 */
	public function testMoveQueryCountDoesNotGrowWithPhotos(): void
	{
		$this->fakeMoveEvents();
		Notification::fake();
		Configs::set('new_photos_notification', true);

		$actor = User::factory()->may_upload()->create();
		User::factory()->may_administrate()->create();
		$dest_owner = User::factory()->create();
		$shared_user = User::factory()->create();
		$this->actingAs($actor);

		// Warm-up: the first move fills the caches the later ones reuse.
		$this->countMoveQueries($actor, $dest_owner, $shared_user, 1);
		$one = $this->countMoveQueries($actor, $dest_owner, $shared_user, 1);
		$three = $this->countMoveQueries($actor, $dest_owner, $shared_user, 3);
		Configs::set('new_photos_notification', false);

		static::assertSame($one, $three);
	}

	/**
	 * A moved photo takes its purchasable along, unless the destination already has one for it:
	 * then the source purchasable is deleted and the destination one kept.
	 */
	public function testMoveCarriesOrDropsPurchasables(): void
	{
		$this->fakeMoveEvents();
		$user = User::factory()->may_upload()->create();
		/** @var Album&AbstractAlbum $source_album */
		$source_album = Album::factory()->as_root()->owned_by($user)->create();
		$dest_album = Album::factory()->as_root()->owned_by($user)->create();
		[$carried, $dropped, $plain] = $this->photosIn($source_album, $user, 3)->all();

		$carried_purchasable = Purchasable::factory()->forPhoto($carried->id, $source_album->id)->create();
		$dropped_purchasable = Purchasable::factory()->forPhoto($dropped->id, $source_album->id)->withPrices()->create();
		$kept_purchasable = Purchasable::factory()->forPhoto($dropped->id, $dest_album->id)->create();

		$this->actingAs($user);
		$this->moveAction()->do(collect([$carried, $dropped, $plain]), $source_album, $dest_album);

		static::assertSame($dest_album->id, Purchasable::query()->findOrFail($carried_purchasable->id)->album_id);
		static::assertNull(Purchasable::query()->find($dropped_purchasable->id));
		static::assertSame(0, PurchasablePrice::query()->where('purchasable_id', '=', $dropped_purchasable->id)->count());
		static::assertSame($dest_album->id, Purchasable::query()->findOrFail($kept_purchasable->id)->album_id);
		static::assertSame(0, Purchasable::query()->where('photo_id', '=', $plain->id)->count());
	}

	public function testMoveToRootDeletesPurchasables(): void
	{
		$this->fakeMoveEvents();
		$user = User::factory()->may_upload()->create();
		/** @var Album&AbstractAlbum $source_album */
		$source_album = Album::factory()->as_root()->owned_by($user)->create();
		$photos = $this->photosIn($source_album, $user, 2);
		$purchasable_ids = $photos->map(fn (Photo $photo) => Purchasable::factory()->forPhoto($photo->id, $source_album->id)->withPrices()->create()->id)->all();

		$this->actingAs($user);
		$this->moveAction()->do($photos, $source_album, null);

		static::assertSame(0, Purchasable::query()->whereIn('id', $purchasable_ids)->count());
		static::assertSame(0, PurchasablePrice::query()->whereIn('purchasable_id', $purchasable_ids)->count());
	}

	private function countMoveQueries(User $actor, User $dest_owner, User $shared_user, int $num_photos): int
	{
		/** @var Album&AbstractAlbum $source_album */
		$source_album = Album::factory()->as_root()->owned_by($actor)->create();
		$dest_album = Album::factory()->as_root()->owned_by($dest_owner)->create();
		AccessPermission::factory()->for_user($shared_user)->for_album($dest_album)->create();
		$photos = $this->photosIn($source_album, $actor, $num_photos);

		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->moveAction()->do($photos, $source_album, $dest_album);
		$count = count(DB::getQueryLog());
		DB::disableQueryLog();

		return $count;
	}

	/**
	 * Fake only the app-level events dispatched by MoveOrDuplicate::do():
	 * the nested-set album factories rely on Eloquent's own model events.
	 */
	private function fakeMoveEvents(): void
	{
		Event::fake([AlbumSaved::class, PhotoDeleted::class, PhotoSaved::class, PhotoMoved::class]);
	}

	private function moveAction(): MoveOrDuplicate
	{
		return new MoveOrDuplicate(resolve(PurchasableService::class));
	}

	/**
	 * @return Collection<int,Photo>
	 */
	private function photosIn(Album $album, User $owner, int $count): Collection
	{
		return collect(range(1, $count))->map(function () use ($album, $owner): Photo {
			$photo = Photo::factory()->owned_by($owner)->create();
			$photo->albums()->attach($album->id);

			return $photo;
		});
	}
}
