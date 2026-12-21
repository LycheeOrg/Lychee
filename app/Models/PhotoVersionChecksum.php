<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models;

use App\Models\Extensions\ThrowsConsistentExceptions;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\PhotoVersionChecksum.
 *
 * Feature 134 (DO-134-09, Q-134-24 A): the two hashes of an older version of
 * a photo, the ones the photo row held while that version was current. One
 * row per older version, none for the current one, whose pair is on `photos`.
 *
 * @property int    $size_variant_id   Primary key, foreign key to the `size_variants` row of the version's original (cascade on delete)
 * @property string $checksum          SHA-1 of the version's original as stored (after rotation, resize, metadata write), `photos.checksum` at the time
 * @property string $original_checksum SHA-1 of the version's file as received at upload, `photos.original_checksum` at the time
 *
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoVersionChecksum newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoVersionChecksum newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoVersionChecksum query()
 *
 * @mixin \Eloquent
 */
class PhotoVersionChecksum extends Model
{
	use ThrowsConsistentExceptions;

	public const TABLE = 'photo_version_checksums';

	protected $table = self::TABLE;

	protected $primaryKey = 'size_variant_id';

	public $incrementing = false;

	protected $keyType = 'int';

	public $timestamps = false;

	/**
	 * @var list<string>
	 */
	protected $fillable = [
		'size_variant_id',
		'checksum',
		'original_checksum',
	];

	/**
	 * @var array<string,string>
	 */
	protected $casts = [
		'size_variant_id' => 'integer',
	];
}
