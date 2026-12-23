<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models;

use App\Models\Extensions\ThrowsConsistentExceptions;
use App\Models\Extensions\UTCBasedTimes;
use Database\Factories\AlbumCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A comment on a regular album (Feature 133, DO-133-01), possibly about one
 * of its photos.
 *
 * @property int         $id
 * @property string      $album_id
 * @property string|null $photo_id
 * @property int|null    $user_id    `null` for a guest
 * @property string|null $guest_name set for a guest only
 * @property string      $content
 * @property Carbon|null $edited_at
 * @property Carbon      $created_at
 * @property Carbon      $updated_at
 * @property Album       $album
 * @property Photo|null  $photo
 * @property User|null   $user
 */
class AlbumComment extends Model
{
	/** @phpstan-use HasFactory<AlbumCommentFactory> */
	use HasFactory;
	use ThrowsConsistentExceptions;
	// Stored in UTC, whatever the server's zone.
	use UTCBasedTimes;

	protected $table = 'album_comments';

	protected $fillable = [
		'album_id',
		'photo_id',
		'user_id',
		'guest_name',
		'content',
		'edited_at',
	];

	protected $casts = [
		'id' => 'integer',
		'user_id' => 'integer',
		'edited_at' => 'datetime',
		'created_at' => 'datetime',
		'updated_at' => 'datetime',
	];

	/**
	 * @return BelongsTo<Album,$this>
	 */
	public function album(): BelongsTo
	{
		return $this->belongsTo(Album::class, 'album_id', 'id');
	}

	/**
	 * @return BelongsTo<Photo,$this>
	 */
	public function photo(): BelongsTo
	{
		return $this->belongsTo(Photo::class, 'photo_id', 'id');
	}

	/**
	 * @return BelongsTo<User,$this>
	 */
	public function user(): BelongsTo
	{
		return $this->belongsTo(User::class, 'user_id', 'id');
	}
}
