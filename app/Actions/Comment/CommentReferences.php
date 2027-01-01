<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Comment;

use App\Constants\QueryLimits;
use Illuminate\Support\Facades\DB;

/**
 * Keeps album comments consistent when photos leave albums and albums are
 * merged (Feature 133, FR-133-06, D19). One query per chunk of ids, never
 * one per comment (NFR-133-07). Callers run it inside their transaction.
 */
final class CommentReferences
{
	private const string TABLE = 'album_comments';

	/**
	 * The photos left the album: its comments about them keep their text and
	 * lose the reference (Q-133-08 A).
	 *
	 * @param string[] $photo_ids
	 */
	public function clearForLinks(string $album_id, array $photo_ids): void
	{
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			DB::table(self::TABLE)->where('album_id', '=', $album_id)->whereIn('photo_id', $chunk)->update(['photo_id' => null]);
		}
	}

	/**
	 * The photos left every album.
	 *
	 * @param string[] $photo_ids
	 */
	public function clearForPhotos(array $photo_ids): void
	{
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			DB::table(self::TABLE)->whereIn('photo_id', $chunk)->update(['photo_id' => null]);
		}
	}

	/**
	 * The albums are merged into the target and about to be deleted: their
	 * comments now belong to the target; their photos moved along, so the
	 * references stay valid (D19).
	 *
	 * @param string[] $origin_ids
	 */
	public function moveAlbums(array $origin_ids, string $target_id): void
	{
		foreach (array_chunk($origin_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			DB::table(self::TABLE)->whereIn('album_id', $chunk)->update(['album_id' => $target_id]);
		}
	}
}
