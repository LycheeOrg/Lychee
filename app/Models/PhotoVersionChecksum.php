<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Models;

use App\Models\Extensions\ThrowsConsistentExceptions;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\PhotoVersionChecksum.
 *
 * Feature 136 (FR-136-01), Feature 134 (DO-134-09): the two hashes of a
 * photo's file. One row per original, of the current version and of each
 * older one; a RAW variant has one too, both hashes the RAW file's.
 *
 * @property int    $size_variant_id   Primary key, foreign key to the `size_variants` row of the original or RAW (cascade on delete)
 * @property string $checksum          SHA-1 of the file as stored (after rotation, resize, metadata write)
 * @property string $original_checksum SHA-1 of the file as received at upload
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
