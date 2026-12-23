<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Enum\SizeVariantType;
use App\Exceptions\Internal\LycheeLogicException;
use App\Exceptions\Internal\QueryBuilderException;
use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\Scopes\CurrentVersionScope;
use App\Models\Scopes\NotTrashedScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Look for duplicates in the database.
 */
class DuplicateFinder
{
	/**
	 * Quickly count the number of duplicates candidates.
	 *
	 * @param bool $must_be_within_same_album Requires the duplicates to be in the same album
	 * @param bool $must_have_same_checksum   Requires the duplicates to have the same checksum
	 * @param bool $must_have_same_title      Requires the duplicates to have the same title
	 */
	public function checkCount(
		bool $must_be_within_same_album,
		bool $must_have_same_checksum,
		bool $must_have_same_title,
	): int {
		return $this->query($must_be_within_same_album, $must_have_same_checksum, $must_have_same_title)
			->count();
	}

	/**
	 * Return the list of duplicates candidate.
	 *
	 * @param bool $must_be_within_same_album Requires the duplicates to be in the same album
	 * @param bool $must_have_same_checksum   Requires the duplicates to have the same checksum
	 * @param bool $must_have_same_title      Requires the duplicates to have the same title
	 *
	 * @return Collection<int,covariant object{album_id:string,album_title:string,photo_id:string,photo_title:string,checksum:string,short_path:string|null,storage_disk:string|null}>
	 */
	public function search(
		bool $must_be_within_same_album,
		bool $must_have_same_checksum,
		bool $must_have_same_title,
	): Collection {
		/** Collection<int,object{album_id:string,album_title:string,photo_id:string,photo_title:string,checksum:string,short_path:string|null,storage_disk:string|null}&\stdClass> */
		return $this->query($must_be_within_same_album, $must_have_same_checksum, $must_have_same_title)
			->get();
	}

	/**
	 * @param bool $must_be_within_same_album Requires the duplicates to be in the same album
	 * @param bool $must_have_same_checksum   Requires the duplicates to have the same checksum
	 * @param bool $must_have_same_title      Requires the duplicates to have the same title
	 *
	 * @throws LycheeLogicException
	 * @throws QueryBuilderException
	 */
	private function query(
		bool $must_be_within_same_album,
		bool $must_have_same_checksum,
		bool $must_have_same_title,
	): Builder {
		if (!$must_be_within_same_album && !$must_have_same_checksum && !$must_have_same_title) {
			throw new LycheeLogicException('At least one constraint must be enabled.');
		}

		return Photo::query()
			->join(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'photos.id')
			->join('base_albums', 'base_albums.id', '=', PA::ALBUM_ID)
			->leftJoin(
				'size_variants',
				fn (JoinClause $join): JoinClause => CurrentVersionScope::only(
					$join->on('size_variants.photo_id', '=', 'photos.id'),
					'size_variants.version',
				)
			)
			// Feature 136, FR-136-07: the stored hash is the current original's.
			->leftJoinSub($this->storedHashes(), 'hashes', 'hashes.photo_id', '=', 'photos.id')
			->whereIn('photos.id', $this->getDuplicatesIdsQuery($must_be_within_same_album, $must_have_same_checksum, $must_have_same_title))
			->where('size_variants.type', '=', 4)
			->select([
				'base_albums.id as album_id',
				'base_albums.title as album_title',
				'photos.id as photo_id',
				'photos.title as photo_title',
				'photos.created_at as photo_created_at',
				// '' while a rotation is recreating the original and its hash row (FR-136-08).
				DB::raw("COALESCE(hashes.checksum, '') as checksum"),
				'size_variants.short_path as short_path',
				'size_variants.storage_disk as storage_disk',
			])
			->when($must_have_same_checksum, fn ($q) => $q->orderBy('hashes.checksum', 'asc'))
			->when(!$must_have_same_checksum, fn ($q) => $q->orderBy('photos.title', 'asc'))
			->toBase();
	}

	private function getDuplicatesIdsQuery(
		bool $must_be_within_same_album,
		bool $must_have_same_checksum,
		bool $must_have_same_title,
	): Builder {
		// Neither side of a pair may be a photo waiting in the trash (Feature 119).
		$query = DB::table('photos', 'p1')->select('p1.id')
			->joinSub(DB::table(PA::PHOTO_ALBUM), 'pa1', 'pa1.photo_id', '=', 'p1.id', 'left')
			->when($must_have_same_checksum, fn ($q) => $q->joinSub($this->storedHashes(), 'h1', 'h1.photo_id', '=', 'p1.id'))
			->join(
				'photos as p2',
				fn ($join) => $join->on('p1.id', '<>', 'p2.id')
					->joinSub(DB::table(PA::PHOTO_ALBUM), 'pa2', 'pa2.photo_id', '=', 'p2.id', 'left')
					->when($must_have_same_title, fn ($q) => $q->on('p1.title', '=', 'p2.title'))
					->when($must_have_same_checksum, fn ($q) => $q->joinSub($this->storedHashes(), 'h2', 'h2.photo_id', '=', 'p2.id')->on('h1.checksum', '=', 'h2.checksum'))
					->when($must_be_within_same_album, fn ($q) => $q->on('pa1.album_id', '=', 'pa2.album_id'))
			);
		NotTrashedScope::exclude($query, 'p1.id');

		return NotTrashedScope::exclude($query, 'p2.id');
	}

	/**
	 * Photo id and stored hash of each photo's current original (Feature 136, FR-136-07).
	 */
	private function storedHashes(): Builder
	{
		return DB::table(PhotoVersionChecksum::TABLE, 'hashes')
			->join('size_variants', 'size_variants.id', '=', 'hashes.size_variant_id')
			->where('size_variants.type', '=', SizeVariantType::ORIGINAL)
			->where(fn (Builder $query): Builder => CurrentVersionScope::only($query, 'size_variants.version'))
			->select(['size_variants.photo_id', 'hashes.checksum']);
	}
}