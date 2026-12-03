<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery\AlbumListing;

use App\Actions\Photo\StructOfArrays\QueryPhotoBuckets;
use App\Actions\Photo\StructOfArrays\QueryPhotoDetails;
use App\Actions\Photo\StructOfArrays\QueryPhotoExifCounts;
use App\Actions\Photo\StructOfArrays\QueryPhotoPlaceholders;
use App\Actions\Photo\StructOfArrays\QueryPhotoRatios;
use App\Actions\Photo\StructOfArrays\QueryPhotoUrls;
use App\Http\Requests\Photo\GetPhotoBucketsRequest;
use App\Http\Requests\Photo\GetPhotoDetailsRequest;
use App\Http\Requests\Photo\GetPhotoPlaceholdersRequest;
use App\Http\Requests\Photo\GetPhotoRatiosRequest;
use App\Http\Requests\Photo\GetPhotoStatisticsRequest;
use App\Http\Requests\Photo\GetPhotoUrlsRequest;
use App\Http\Resources\V3\AlbumExifStatisticsResource;
use App\Http\Resources\V3\PhotoBucketResource;
use App\Http\Resources\V3\PhotoDetailResource;
use App\Http\Resources\V3\PhotoPlaceholderResource;
use App\Http\Resources\V3\PhotoRatioResource;
use App\Http\Resources\V3\PhotoUrlResource;
use App\Models\User;
use App\Services\Cache\CacheKeyProvider;
use App\Services\Cache\ManagedCacheService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Serves the photo tier: `GET /api/v3/Albums/{album_id}/Photos`,
 * `/Albums/{album_id}/Photos/buckets`, `/Albums/{album_id}/Photos/details`,
 * `/Albums/{album_id}/Photos/urls`, `/Albums/{album_id}/Photos/statistics`.
 * Direct structural precedent:
 * {@see \App\Http\Controllers\Gallery\AlbumListing\AlbumChildrenController}.
 */
class PhotoChildrenController extends Controller
{
	public function __construct(
		protected QueryPhotoBuckets $query_photo_buckets,
		protected QueryPhotoRatios $query_photo_ratios,
		protected QueryPhotoDetails $query_photo_details,
		protected QueryPhotoUrls $query_photo_urls,
		protected QueryPhotoPlaceholders $query_photo_placeholders,
		protected ManagedCacheService $managed_cache_service,
		protected CacheKeyProvider $cache_key_provider,
	) {
	}

	// ── GET /Albums/{album_id}/Photos/buckets ──────────────────────

	public function buckets(GetPhotoBucketsRequest $request): PhotoBucketResource
	{
		$album = $request->album;
		/** @var User|null $user */
		$user = Auth::user();

		$unlocked_digest = $this->cache_key_provider->unlockedAlbumsDigest();
		$key = $this->cache_key_provider->photoBucketsKey($album->id, $user?->id, $unlocked_digest);
		$enabled = $request->configs()->getValueAsBool('managed_cache_albums_enabled');
		$ttl = $request->configs()->getValueAsInt('managed_cache_ttl');

		return $this->managed_cache_service->rememberIf(
			$enabled,
			$key,
			[
				$this->cache_key_provider->photoListingTag($album->id),
				$this->cache_key_provider->photoBucketsTierTag($album->id),
				$this->cache_key_provider->userTag($user?->id),
				$this->cache_key_provider->photoListingGlobalTag(),
			],
			fn (): PhotoBucketResource => $this->query_photo_buckets->do($album, $user),
			ttl: $ttl,
		);
	}

	// ── GET /Albums/{album_id}/Photos ───────────────────────────────

	public function index(GetPhotoRatiosRequest $request): PhotoRatioResource
	{
		$album = $request->album;
		/** @var User|null $user */
		$user = Auth::user();
		$bucket_ids = $request->bucket_ids;
		$photo_ids = $request->photo_ids;
		$limit = $request->limit;

		$scope_digest = $this->cache_key_provider->photoRatiosScopeDigest($bucket_ids, $photo_ids, $limit);
		$unlocked_digest = $this->cache_key_provider->unlockedAlbumsDigest();
		$key = $this->cache_key_provider->photoRatiosKey($album->id, $scope_digest, $user?->id, $unlocked_digest);
		$enabled = $request->configs()->getValueAsBool('managed_cache_albums_enabled');
		$ttl = $request->configs()->getValueAsInt('managed_cache_ttl');

		return $this->managed_cache_service->rememberIf(
			$enabled,
			$key,
			$this->photoRatiosTags($album->id, $bucket_ids, $user?->id),
			fn (): PhotoRatioResource => $this->query_photo_ratios->do($album, $user, $bucket_ids, $photo_ids, $limit),
			ttl: $ttl,
		);
	}

	/**
	 * Cache tags for one `ratios` response: the coarse per-album tag,
	 * always; plus one fine per-bucket tag (FR-066-09) for each requested
	 * bucket, so a bucket-scoped request's cache entry can be evicted
	 * without thrashing every other cached bucket for the same album.
	 * A whole-scope (`$bucket_ids === null`) or `photo_ids[]`-scoped
	 * request carries only the coarse tag - there is no fixed bucket set to
	 * name a fine tag after.
	 *
	 * @param string[]|null $bucket_ids
	 *
	 * @return string[]
	 */
	private function photoRatiosTags(string $album_id, ?array $bucket_ids, int|string|null $user_id): array
	{
		$tags = [
			$this->cache_key_provider->photoListingTag($album_id),
			$this->cache_key_provider->userTag($user_id),
			$this->cache_key_provider->photoListingGlobalTag(),
		];

		if ($bucket_ids !== null) {
			$tags = array_merge($tags, $this->cache_key_provider->photoListingBucketTags($album_id, $bucket_ids));
		}

		return $tags;
	}

	// ── GET /Albums/{album_id}/Photos/details ───────────────────────

	public function details(GetPhotoDetailsRequest $request): PhotoDetailResource
	{
		$album = $request->album;
		/** @var User|null $user */
		$user = Auth::user();
		$bucket_id = $request->bucket_id;

		$scope_digest = $this->cache_key_provider->photoDetailsScopeDigest($bucket_id, $request->photo_ids);
		$unlocked_digest = $this->cache_key_provider->unlockedAlbumsDigest();
		$key = $this->cache_key_provider->photoDetailsKey($album->id, $scope_digest, $user?->id, $unlocked_digest);
		$enabled = $request->configs()->getValueAsBool('managed_cache_albums_enabled');
		$ttl = $request->configs()->getValueAsInt('managed_cache_ttl');

		$tags = [
			$this->cache_key_provider->photoListingTag($album->id),
			$this->cache_key_provider->userTag($user?->id),
			$this->cache_key_provider->photoListingGlobalTag(),
		];
		if ($bucket_id !== null) {
			// Fine per-bucket tag (FR-066-09) - a `photo_ids[]`-scoped
			// request has no single fixed bucket to name a fine tag after,
			// so it carries only the coarse tag, same as before.
			$tags[] = $this->cache_key_provider->photoListingBucketTag($album->id, $bucket_id);
		}

		return $this->managed_cache_service->rememberIf(
			$enabled,
			$key,
			$tags,
			fn (): PhotoDetailResource => $this->query_photo_details->do($album, $user, $bucket_id, $request->photo_ids),
			ttl: $ttl,
		);
	}

	// ── GET /Albums/{album_id}/Photos/statistics ────────────────────

	/**
	 * EXIF counts of the album's direct photos (Feature 122, ADR-122-01).
	 * Not cached (N-122-03): opened rarely, must reflect edits at once.
	 */
	public function statistics(GetPhotoStatisticsRequest $request, QueryPhotoExifCounts $query_photo_exif_counts): AlbumExifStatisticsResource
	{
		/** @var User|null $user */
		$user = Auth::user();

		return $query_photo_exif_counts->do($request->album, $user);
	}

	// ── GET /Albums/{album_id}/Photos/urls ──────────────────────────

	/**
	 * Direct tile URLs (Feature 102, ADR-102-01). Not cached: S3 presigned
	 * URLs expire.
	 */
	public function urls(GetPhotoUrlsRequest $request): PhotoUrlResource
	{
		/** @var User|null $user */
		$user = Auth::user();

		return $this->query_photo_urls->do($request->album, $user, $request->photo_ids, $request->density);
	}

	// ── GET /Albums/{album_id}/Photos/placeholders ──────────────────

	/**
	 * Placeholders of the album's visible photos (Feature 124, ADR-124-01).
	 * The setting is read before the cache, so turning it off takes effect
	 * at once (FR-124-02); entries carry the same tags as the ratios tier
	 * (FR-124-04).
	 */
	public function placeholders(GetPhotoPlaceholdersRequest $request): PhotoPlaceholderResource
	{
		if (!$request->configs()->getValueAsBool('low_quality_image_placeholder')) {
			return PhotoPlaceholderResource::none();
		}

		$album = $request->album;
		/** @var User|null $user */
		$user = Auth::user();
		$bucket_ids = $request->bucket_ids;
		$offset = $request->offset;
		$limit = $request->limit;

		$scope_digest = $this->cache_key_provider->photoPlaceholdersScopeDigest($bucket_ids, $offset, $limit);
		$unlocked_digest = $this->cache_key_provider->unlockedAlbumsDigest();
		$key = $this->cache_key_provider->photoPlaceholdersKey($album->id, $scope_digest, $user?->id, $unlocked_digest);
		$enabled = $request->configs()->getValueAsBool('managed_cache_albums_enabled');
		$ttl = $request->configs()->getValueAsInt('managed_cache_ttl');

		return $this->managed_cache_service->rememberIf(
			$enabled,
			$key,
			$this->photoRatiosTags($album->id, $bucket_ids, $user?->id),
			fn (): PhotoPlaceholderResource => $this->query_photo_placeholders->do($album, $user, $bucket_ids, $offset, $limit),
			ttl: $ttl,
		);
	}
}
