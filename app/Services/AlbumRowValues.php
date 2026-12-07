<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Assets\DbBool;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\CullStatus;
use App\Enum\SmartAlbumType;
use App\Models\Album;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Per photo-in-album values (`is_highlighted`, `cull_status`, `colour_label`)
 * that linking photos carries to their new rows (Feature 129, FR-129-10).
 *
 * Values are partial arrays keyed by column: a missing key means "not
 * carried", so {@see self::rowFor()} falls back to the destination's own
 * value, then to the default.
 *
 * @phpstan-type RowValues array{is_highlighted?:bool,cull_status?:int,colour_label?:string|null}
 * @phpstan-type Row array{is_highlighted:bool,cull_status:int,colour_label:string|null}
 */
class AlbumRowValues
{
	/** @var array{is_highlighted:bool,cull_status:int,colour_label:null} */
	public const DEFAULTS = [
		'is_highlighted' => false,
		'cull_status' => CullStatus::UNFLAGGED->value,
		'colour_label' => null,
	];

	public function __construct(
		private readonly AlbumPolicy $album_policy,
	) {
	}

	/**
	 * Every value of the photos' rows in the album, one query per chunk; none
	 * without an album or for a smart album, which has no rows. Also what
	 * `PhotoResource` producers pass in (API-129-10, Q-129-30).
	 *
	 * @param string[] $photo_ids
	 *
	 * @return array<string,Row>
	 */
	public function of(array $photo_ids, ?string $album_id): array
	{
		if ($album_id === null || SmartAlbumType::tryFrom($album_id) !== null) {
			return [];
		}

		$values = [];
		foreach (array_chunk(array_values(array_unique($photo_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$rows = DB::table(PA::PHOTO_ALBUM)
				->select([PA::PHOTO_ID, PA::IS_HIGHLIGHTED, PA::CULL_STATUS, PA::COLOUR_LABEL])
				->where(PA::ALBUM_ID, '=', $album_id)
				->whereIn(PA::PHOTO_ID, $chunk)
				->get();
			foreach ($rows as $row) {
				$values[$row->photo_id] = [
					'is_highlighted' => DbBool::parse($row->is_highlighted),
					'cull_status' => intval($row->cull_status),
					'colour_label' => $row->colour_label,
				];
			}
		}

		return $values;
	}

	/**
	 * The values of the photos' rows in $source the current user may carry
	 * (Q-129-21 B): the highlight when they may access $source, cull status and
	 * colour label when they are its curator.
	 *
	 * @param string[] $photo_ids
	 *
	 * @return array<string,RowValues>
	 */
	public function carriedFrom(array $photo_ids, Album $source): array
	{
		/** @var User|null $user */
		$user = Auth::user();
		$fields = [
			...(Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $source]) ? ['is_highlighted'] : []),
			...($this->album_policy->canSeeCulling($user, $source) ? ['cull_status', 'colour_label'] : []),
		];

		return array_map(
			fn (array $row) => array_intersect_key($row, array_flip($fields)),
			$this->of($photo_ids, $source->id)
		);
	}

	/**
	 * The values of a new row: carried values first, then the destination's
	 * existing values, then the defaults.
	 *
	 * @param RowValues|null $carried
	 * @param RowValues|null $existing
	 *
	 * @return array{is_highlighted:bool,cull_status:int,colour_label:string|null}
	 */
	public static function rowFor(?array $carried, ?array $existing): array
	{
		/** @var array{is_highlighted:bool,cull_status:int,colour_label:string|null} */
		return array_merge(self::DEFAULTS, $existing ?? [], $carried ?? []);
	}
}
