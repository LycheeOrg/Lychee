<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models;

use App\Models\Extensions\ThrowsConsistentExceptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * App\Models\PhotoRating.
 *
 * @property int    $id
 * @property string $photo_id
 * @property int    $user_id
 * @property int    $rating
 * @property Photo  $photo
 * @property User   $user
 *
 * @method static Builder|PhotoRating newModelQuery()
 * @method static Builder|PhotoRating newQuery()
 * @method static Builder|PhotoRating query()
 * @method static Builder|PhotoRating wherePhotoId($value)
 * @method static Builder|PhotoRating whereUserId($value)
 * @method static Builder|PhotoRating whereRating($value)
 *
 * @mixin \Eloquent
 */
class PhotoRating extends Model
{
	use ThrowsConsistentExceptions;

	public $timestamps = false;

	protected $fillable = [
		'photo_id',
		'user_id',
		'rating',
	];

	protected $casts = [
		'rating' => 'integer',
		'user_id' => 'integer',
	];

	/**
	 * Get the photo that this rating belongs to.
	 *
	 * @return BelongsTo<Photo,$this>
	 */
	public function photo(): BelongsTo
	{
		return $this->belongsTo(Photo::class, 'photo_id', 'id');
	}

	/**
	 * Get the user who created this rating.
	 *
	 * @return BelongsTo<User,$this>
	 */
	public function user(): BelongsTo
	{
		return $this->belongsTo(User::class, 'user_id', 'id');
	}
}
