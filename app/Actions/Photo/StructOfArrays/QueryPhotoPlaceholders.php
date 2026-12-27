<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\StructOfArrays;

use App\Contracts\Models\AbstractAlbum;
use App\Eloquent\FixedQueryBuilder;
use App\Enum\SizeVariantType;
use App\Http\Resources\V3\PhotoPlaceholderResource;
use App\Image\PlaceholderEncoder;
use App\Models\Scopes\CurrentVersionScope;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;

/**
 * Query logic for `GET /api/v3/Albums/{album_id}/Photos/placeholders`
 * (Feature 124, FR-124-01, FR-124-03, ADR-124-01).
 *
 * One query: the album's visible photos (same source and scope as
 * {@see QueryPhotoRatios}), left-joined to their placeholder row and ordered
 * for display. `offset`/`limit` slice the visible photos, photos without a
 * placeholder (or with one not encoded yet) included, so a slice lines up
 * with the `counts[]` of {@see QueryPhotoBuckets}; those photos are left out
 * of the answer afterwards.
 */
class QueryPhotoPlaceholders
{
	use ResolvesPhotoSource;

	/**
	 * Stands for "no limit" when only an offset is given: SQL has no
	 * `OFFSET` without `LIMIT` on MySQL and SQLite.
	 */
	private const int NO_LIMIT = PHP_INT_MAX;

	/**
	 * @param string[]|null $bucket_ids `null`: the whole album
	 * @param int           $offset     first photo of the slice, in display order
	 * @param int|null      $limit      photos in the slice, `null`: up to the end of the scope
	 */
	public function do(AbstractAlbum $album, ?User $user, ?array $bucket_ids, int $offset, ?int $limit): PhotoPlaceholderResource
	{
		$sorting = $this->resolveEffectiveSorting($album);
		$scheme = $this->resolveScheme($album, $sorting);

		$scope = $bucket_ids === null ? null : fn (FixedQueryBuilder $q) => $this->applyBucketWindow($q, $album, $scheme, $bucket_ids);
		$query = $this->resolvePhotoQuery($album, $user, $scope);
		// A row not encoded yet holds a storage path, not base64: it joins
		// nothing, so its photo still counts in the slice but is left out.
		$query->leftJoin('size_variants as sv_placeholder', function (JoinClause $join): void {
			$join->on('sv_placeholder.photo_id', '=', 'photos.id')
				->where('sv_placeholder.type', '=', SizeVariantType::PLACEHOLDER->value)
				->where('sv_placeholder.short_path', 'NOT LIKE', PlaceholderEncoder::UNENCODED_PATH_PATTERN);
			CurrentVersionScope::only($join, 'sv_placeholder.version');
		});
		$this->orderByBucket($query, $album, $scheme, $sorting);

		if ($offset > 0) {
			$query->offset($offset);
		}
		if ($limit !== null || $offset > 0) {
			$query->limit($limit ?? self::NO_LIMIT);
		}

		$rows = $query->select(['photos.id', 'sv_placeholder.short_path as placeholder'])->toBase()->get();

		$ids = [];
		$placeholders = [];
		foreach ($rows as $row) {
			if ($row->placeholder === null) {
				continue;
			}
			$ids[] = strval($row->id);
			$placeholders[] = strval($row->placeholder);
		}

		return new PhotoPlaceholderResource(ids: $ids, placeholders: $placeholders);
	}
}
