<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Models;

use App\Enum\XmpReadFailure;
use App\Models\Extensions\ThrowsConsistentExceptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The Lightroom develop settings of a photo (Feature 131, DO-131-01).
 *
 * `settings` holds the raw `crs` settings as php-exif returns them
 * (`PHPExif\LightroomEdit::$rawSettings`); `new LightroomEdit($settings)`
 * rebuilds the edit (D1). It is `null` when the photo was checked and its
 * file has no develop edit (D2). `failure` tells why the backfill could not
 * read the file, `null` when it could (Q-131-11 A).
 *
 * @property string                   $photo_id
 * @property array<string,mixed>|null $settings
 * @property XmpReadFailure|null      $failure
 * @property Carbon                   $created_at
 * @property Carbon                   $updated_at
 * @property Photo                    $photo
 *
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoLightroomEdit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoLightroomEdit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoLightroomEdit query()
 *
 * @mixin \Eloquent
 */
class PhotoLightroomEdit extends Model
{
	use ThrowsConsistentExceptions;

	protected $table = 'photo_lightroom_edits';
	protected $primaryKey = 'photo_id';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'photo_id',
		'settings',
		'failure',
	];

	protected $casts = [
		'settings' => 'array',
		'failure' => XmpReadFailure::class,
	];

	/**
	 * @return BelongsTo<Photo,$this>
	 */
	public function photo(): BelongsTo
	{
		return $this->belongsTo(Photo::class, 'photo_id', 'id');
	}
}
