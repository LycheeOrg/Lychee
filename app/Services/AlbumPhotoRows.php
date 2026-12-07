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
use App\Enum\SmartAlbumType;
use App\Models\Album;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Request-scoped reader of the `photo_album` row a photo resource shows
 * (Feature 129, FR-129-08, API-129-10): batch producers prime it with one
 * query per album, single producers read one row on demand.
 */
class AlbumPhotoRows
{
	/** @var array<string,array<string,array{is_highlighted:bool,cull_status:int,colour_label:string|null}|null>> album id → photo id → row */
	private array $rows = [];

	/** @var array<string,bool> album id → the current user is a curator */
	private array $curators = [];

	/**
	 * Load the rows of these photos in the album with one query per chunk.
	 *
	 * @param string[] $photo_ids
	 */
	public function prime(array $photo_ids, ?string $album_id): void
	{
		if (!self::isRegularAlbumId($album_id)) {
			return;
		}

		// Always the whole batch: one query per chunk, whatever an earlier batch loaded.
		foreach (array_chunk(array_values(array_unique($photo_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			foreach ($chunk as $id) {
				$this->rows[$album_id][$id] = null;
			}
			$found = DB::table(PA::PHOTO_ALBUM)
				->select([PA::PHOTO_ID, PA::IS_HIGHLIGHTED, PA::CULL_STATUS, PA::COLOUR_LABEL])
				->where(PA::ALBUM_ID, '=', $album_id)
				->whereIn(PA::PHOTO_ID, $chunk)
				->get();
			foreach ($found as $row) {
				$this->rows[$album_id][$row->photo_id] = [
					'is_highlighted' => DbBool::parse($row->is_highlighted),
					'cull_status' => intval($row->cull_status),
					'colour_label' => $row->colour_label,
				];
			}
		}
	}

	/**
	 * The photo's row in the album, or null when the album is not a regular
	 * album or does not hold the photo.
	 *
	 * @return array{is_highlighted:bool,cull_status:int,colour_label:string|null}|null
	 */
	public function row(string $photo_id, ?string $album_id): ?array
	{
		if (!self::isRegularAlbumId($album_id)) {
			return null;
		}
		if (!array_key_exists($photo_id, $this->rows[$album_id] ?? [])) {
			$this->prime([$photo_id], $album_id);
		}

		return $this->rows[$album_id][$photo_id] ?? null;
	}

	/**
	 * Whether the current user may read the album's culling values (curator, every edition).
	 */
	public function isCurator(string $album_id): bool
	{
		return $this->curators[$album_id] ??= $this->checkCurator($album_id);
	}

	private function checkCurator(string $album_id): bool
	{
		$album = Album::query()->with(['access_permissions'])->find($album_id);

		return $album !== null && Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $album]);
	}

	/**
	 * @phpstan-assert-if-true string $album_id
	 */
	private static function isRegularAlbumId(?string $album_id): bool
	{
		return $album_id !== null && SmartAlbumType::tryFrom($album_id) === null;
	}
}
