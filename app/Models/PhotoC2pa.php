<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models;

use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Models\Extensions\ThrowsConsistentExceptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The verdict on the C2PA manifest ("Content Credentials") of a file of a
 * photo (Feature 138, DO-138-01), keyed by its size variant (D16): each
 * version of a photo keeps the verdict of its own file. The verdict of the
 * photo is read by {@see \App\Actions\Photo\C2pa\C2paVerdictOfPhoto} (D17).
 *
 * A checked file always has a row: `state` is `none` when it carries no
 * manifest, and `null` with `failure` set when it could not be checked
 * (D4). `report` is the validator's JSON report; the summary shown
 * to users is built from it at read time (D7). `is_upload_check` tells
 * whether the file was checked as uploaded; `is_file_modified` whether
 * Lychee rewrote the checked file since (FR-138-05).
 *
 * @property int                      $size_variant_id
 * @property C2paState|null           $state
 * @property C2paTrustList|null       $trust_list
 * @property bool                     $is_upload_check
 * @property bool                     $is_file_modified
 * @property array<string,mixed>|null $report
 * @property C2paFailure|null         $failure
 * @property string|null              $validator_version
 * @property string|null              $trust_revision
 * @property Carbon                   $created_at
 * @property Carbon                   $updated_at
 * @property SizeVariant|null         $size_variant
 *
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoC2pa newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoC2pa newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PhotoC2pa query()
 *
 * @mixin \Eloquent
 */
class PhotoC2pa extends Model
{
	use ThrowsConsistentExceptions;

	protected $table = 'photo_c2pa';

	protected $primaryKey = 'size_variant_id';

	protected $keyType = 'int';

	public $incrementing = false;

	protected $fillable = [
		'size_variant_id',
		'state',
		'trust_list',
		'is_upload_check',
		'is_file_modified',
		'report',
		'failure',
		'validator_version',
		'trust_revision',
	];

	protected $casts = [
		'size_variant_id' => 'integer',
		'state' => C2paState::class,
		'trust_list' => C2paTrustList::class,
		'is_upload_check' => 'boolean',
		'is_file_modified' => 'boolean',
		'report' => 'array',
		'failure' => C2paFailure::class,
	];

	/**
	 * The checked file; through `CurrentVersionScope`, only while it is of the current version.
	 *
	 * @return BelongsTo<SizeVariant,$this>
	 */
	public function size_variant(): BelongsTo
	{
		return $this->belongsTo(SizeVariant::class, 'size_variant_id', 'id');
	}
}
