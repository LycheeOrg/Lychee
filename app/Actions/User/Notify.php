<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\User;

use App\Constants\AccessPermissionConstants as APC;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Exceptions\ConfigurationKeyMissingException;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\PhotoAdded;
use App\Repositories\ConfigManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class Notify
{
	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * Notify users that a new photo has been uploaded.
	 *
	 * @param Photo $photo
	 *
	 * @return void
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function do(Photo $photo): void
	{
		$this->doMany(collect([$photo]));
	}

	/**
	 * Notify users that new photos have been added to albums.
	 *
	 * Each photo notifies the admins, the owners of its albums and the users those albums are shared with,
	 * except the current user and users without an email address.
	 * The recipients are looked up once for all photos.
	 *
	 * @param Collection<int,Photo> $photos
	 *
	 * @return void
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function doMany(Collection $photos): void
	{
		if ($photos->isEmpty() || !$this->config_manager->getValueAsBool('new_photos_notification')) {
			return;
		}

		$album_ids_by_photo = $this->albumIdsByPhoto($photos->pluck('id')->all());
		$recipient_ids_by_album = $this->recipientIdsByAlbum(array_values(array_unique(array_merge(...array_values($album_ids_by_photo)))));
		$admin_ids = User::query()->where('may_administrate', '=', true)->pluck('id')->all();
		$users = $this->notifiableUsers(array_merge($admin_ids, ...array_values($recipient_ids_by_album)));

		foreach ($photos as $photo) {
			$recipient_ids = $admin_ids;
			foreach ($album_ids_by_photo[$photo->id] ?? [] as $album_id) {
				$recipient_ids = array_merge($recipient_ids, $recipient_ids_by_album[$album_id] ?? []);
			}
			$recipients = $users->only(array_unique($recipient_ids))->values();
			if ($recipients->isNotEmpty()) {
				Notification::send($recipients, new PhotoAdded($photo));
			}
		}
	}

	/**
	 * @param string[] $photo_ids
	 *
	 * @return array<string,string[]> the album ids of each photo
	 */
	private function albumIdsByPhoto(array $photo_ids): array
	{
		$result = [];
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$links = DB::table(PA::PHOTO_ALBUM)->whereIn(PA::PHOTO_ID, $chunk)->get([PA::PHOTO_ID, PA::ALBUM_ID]);
			foreach ($links as $link) {
				$result[$link->photo_id][] = $link->album_id;
			}
		}

		return $result;
	}

	/**
	 * @param string[] $album_ids
	 *
	 * @return array<string,int[]> the owner and the users each album is shared with
	 */
	private function recipientIdsByAlbum(array $album_ids): array
	{
		$result = [];
		foreach (array_chunk($album_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			foreach (DB::table('base_albums')->whereIn('id', $chunk)->get(['id', 'owner_id']) as $album) {
				$result[$album->id][] = intval($album->owner_id);
			}
			$shares = DB::table(APC::ACCESS_PERMISSIONS)
				->whereIn(APC::BASE_ALBUM_ID, $chunk)
				->whereNotNull(APC::USER_ID)
				->get([APC::BASE_ALBUM_ID, APC::USER_ID]);
			foreach ($shares as $share) {
				$result[$share->base_album_id][] = intval($share->user_id);
			}
		}

		return $result;
	}

	/**
	 * @param int[] $user_ids
	 *
	 * @return Collection<int,User> the users among `$user_ids` who can be notified, keyed by id
	 */
	private function notifiableUsers(array $user_ids): Collection
	{
		$current_user_id = Auth::id();
		$users = collect();
		foreach (array_chunk(array_values(array_unique($user_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$users = $users->merge(User::query()->whereIn('id', $chunk)->whereNotNull('email')->get());
		}

		return $users
			->reject(fn (User $user): bool => $user->id === $current_user_id)
			->keyBy('id');
	}
}
