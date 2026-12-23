<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Enum\C2paCheckMode;
use App\Enum\C2paState;
use App\Metadata\C2pa\TrustStore;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The stored photos a Content Credentials check takes (Feature 138,
 * FR-138-16, FR-138-18), shared by the maintenance card and
 * `lychee:validate_c2pa`: those not checked yet (no `photo_c2pa` row, D4),
 * those whose file could not be checked (`failure` set), or, for a
 * re-check, those whose verdict a newer trust list can change. Photos in
 * the trash are left out, as everywhere else.
 */
class C2paBackfillCandidates
{
	public function __construct(
		private readonly TrustStore $trust_store,
	) {
	}

	/**
	 * @return Builder<Photo>
	 */
	public function unchecked(): Builder
	{
		return Photo::query()->whereDoesntHave('c2pa');
	}

	/**
	 * @return Builder<PhotoC2pa>
	 */
	public function failed(): Builder
	{
		return PhotoC2pa::query()->whereNotNull('failure')->whereHas('photo');
	}

	/**
	 * Intact manifests checked against another revision of the trust list,
	 * whose file is still the one that was checked: a signer can have
	 * joined the list, or left it. A file Lychee rewrote keeps the verdict
	 * of its upload; a manifest that does not match its file stays invalid
	 * whatever the list.
	 *
	 * @return Builder<PhotoC2pa>
	 */
	public function recheckable(): Builder
	{
		$revision = $this->trust_store->revision();

		return PhotoC2pa::query()
			->whereIn('state', [C2paState::VALID->value, C2paState::TRUSTED->value])
			->where('is_file_modified', '=', false)
			->where(fn (Builder $query) => $query->whereNull('trust_revision')->orWhere('trust_revision', '!=', $revision))
			->whereHas('photo');
	}

	/**
	 * The next `$limit` photo ids: unchecked by id; failed ones tried least
	 * recently first (each try stamps the row, so photos that keep failing
	 * never hold back the others); re-checks oldest check first.
	 *
	 * @return Collection<int,string>
	 */
	public function next(C2paCheckMode $mode, int $limit): Collection
	{
		return match ($mode) {
			C2paCheckMode::UNCHECKED => $this->unchecked()->orderBy('id')->limit($limit)->pluck('id'),
			C2paCheckMode::FAILED => $this->failed()->orderBy('updated_at')->orderBy('photo_id')->limit($limit)->pluck('photo_id'),
			C2paCheckMode::RECHECK => $this->recheckable()->orderBy('updated_at')->orderBy('photo_id')->limit($limit)->pluck('photo_id'),
		};
	}

	/**
	 * Every candidate id, read lazily by id: safe while queued jobs already
	 * change the rows.
	 *
	 * @return LazyCollection<int,string>
	 */
	public function all(C2paCheckMode $mode): LazyCollection
	{
		return match ($mode) {
			C2paCheckMode::UNCHECKED => $this->unchecked()->select('id')->lazyById(500)->map(fn (Photo $photo): string => $photo->id),
			C2paCheckMode::FAILED => $this->failed()->select('photo_id')->lazyById(500)->map(fn (PhotoC2pa $row): string => $row->photo_id),
			C2paCheckMode::RECHECK => $this->recheckable()->select('photo_id')->lazyById(500)->map(fn (PhotoC2pa $row): string => $row->photo_id),
		};
	}
}
