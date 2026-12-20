<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\XmpData;

use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The photos the XMP backfill takes (Feature 132, FR-132-12, FR-132-20),
 * shared by the maintenance card and `lychee:extract_xmp_data`: those not
 * checked yet (no `photo_lightroom_edits` row, D2) or, on a retry, those
 * whose file could not be read (`failure` set, Q-132-11 A). Photos in the
 * trash are left out, as everywhere else.
 */
class XmpBackfillCandidates
{
	/**
	 * @return Builder<Photo>
	 */
	public function unchecked(): Builder
	{
		return Photo::query()->whereDoesntHave('lightroom_edit');
	}

	/**
	 * @return Builder<PhotoLightroomEdit>
	 */
	public function failed(): Builder
	{
		return PhotoLightroomEdit::query()->whereNotNull('failure')->whereHas('photo');
	}

	/**
	 * The next `$limit` photo ids: unchecked by id, or failed ones tried
	 * least recently first (each try stamps the row, so photos that keep
	 * failing never hold back the others).
	 *
	 * @return Collection<int,string>
	 */
	public function next(bool $retry, int $limit): Collection
	{
		return $retry
			? $this->failed()->orderBy('updated_at')->orderBy('photo_id')->limit($limit)->pluck('photo_id')
			: $this->unchecked()->orderBy('id')->limit($limit)->pluck('id');
	}

	/**
	 * Every candidate id, read lazily by id: safe while queued jobs already
	 * change the rows.
	 *
	 * @return LazyCollection<int,string>
	 */
	public function all(bool $retry): LazyCollection
	{
		return $retry
			? $this->failed()->select('photo_id')->lazyById(500)->map(fn (PhotoLightroomEdit $edit): string => $edit->photo_id)
			: $this->unchecked()->select('id')->lazyById(500)->map(fn (Photo $photo): string => $photo->id);
	}
}
