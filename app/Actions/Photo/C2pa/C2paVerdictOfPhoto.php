<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Models\PhotoC2pa;
use App\Models\Scopes\CurrentVersionScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * The verdict on the Content Credentials of a photo (Feature 138, D17).
 *
 * A verdict belongs to a file (D16); the photo's is the row of its current
 * ORIGINAL, else of its current RAW. Both have one when an image was
 * uploaded as a new version while the RAW of an earlier upload stayed
 * current (ADR-134-01): the ORIGINAL is that image. Older versions and a
 * pending set are never the photo's.
 */
class C2paVerdictOfPhoto
{
	/**
	 * The photo's verdict, the report included.
	 */
	public function of(string $photo_id): ?PhotoC2pa
	{
		return $this->rowsOf([$photo_id])
			->select('photo_c2pa.*')
			// ORIGINAL (1) before RAW (0).
			->orderByDesc('size_variants.type')
			->first();
	}

	/**
	 * Whether the photo's verdict says its file carries a manifest (`has_c2pa`, FR-138-12).
	 */
	public function hasManifest(string $photo_id): bool
	{
		return $this->photosWithManifest([$photo_id]) !== [];
	}

	/**
	 * The photos among these whose verdict says their file carries a
	 * manifest, in one query (NFR-138-05). The report is not read.
	 *
	 * @param array<int,string> $photo_ids
	 *
	 * @return array<string,int> keyed by photo id
	 */
	public function photosWithManifest(array $photo_ids): array
	{
		if ($photo_ids === []) {
			return [];
		}

		/** @var array<string,array{type:int,state:string|null}> $chosen photo id → the row that is its verdict */
		$chosen = [];
		$rows = $this->rowsOf($photo_ids)
			->toBase()
			->select(['size_variants.photo_id', 'size_variants.type', 'photo_c2pa.state'])
			->get();
		foreach ($rows as $row) {
			$type = (int) $row->type;
			if (!isset($chosen[$row->photo_id]) || $type > $chosen[$row->photo_id]['type']) {
				$chosen[$row->photo_id] = ['type' => $type, 'state' => $row->state];
			}
		}

		$with_manifest = array_keys(array_filter(
			$chosen,
			fn (array $row): bool => in_array($row['state'], C2paState::withManifest(), true),
		));

		return array_flip(array_map(strval(...), $with_manifest));
	}

	/**
	 * The rows of the current ORIGINAL and RAW of these photos.
	 *
	 * @param array<int,string> $photo_ids
	 *
	 * @return Builder<PhotoC2pa>
	 */
	private function rowsOf(array $photo_ids): Builder
	{
		return PhotoC2pa::query()
			->join('size_variants', fn (JoinClause $join): JoinClause => CurrentVersionScope::only($join->on('size_variants.id', '=', 'photo_c2pa.size_variant_id'), 'size_variants.version'))
			->whereIn('size_variants.photo_id', $photo_ids)
			->whereIn('size_variants.type', [SizeVariantType::ORIGINAL->value, SizeVariantType::RAW->value]);
	}
}
