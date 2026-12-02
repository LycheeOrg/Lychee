import axios, { type AxiosResponse } from "axios";
import { AxiosCacheInstance } from "axios-cache-interceptor";
import Constants from "./constants";

export type PhotoBucketResource = App.Http.Resources.V3.PhotoBucketResource;
export type PhotoRatioResource = App.Http.Resources.V3.PhotoRatioResource;
export type PhotoDetailResource = App.Http.Resources.V3.PhotoDetailResource;
export type PhotoUrlResource = App.Http.Resources.V3.PhotoUrlResource;
export type PhotoPlaceholderResource = App.Http.Resources.V3.PhotoPlaceholderResource;
export type AlbumExifStatisticsResource = App.Http.Resources.V3.AlbumExifStatisticsResource;

export type PhotoDetailsScope = { bucketId: string } | { photoIds: string[] };

/**
 * Scope of one `Photos/placeholders` request (Feature 124, FR-124-01): some
 * buckets, or the whole album when `bucketIds` is absent, then an optional
 * `offset`/`limit` slice (at most 1,000 photos) in display order.
 */
export type PhotoPlaceholdersScope = { bucketIds?: string[]; offset?: number; limit?: number };

/**
 * `ratios`' own optional, mutually exclusive scoping (FR-066-06) — `bucketIds`
 * (uncapped, any number of buckets in one request) or `photoIds` (capped at
 * 300 server-side, mirrors `PhotoDetailsScope`'s own `{photoIds}` variant), or
 * `limit` (Feature 068, FR-068-03) — caps the whole-scope result to the first
 * N rows, used by Flow's per-card photo preview. Omitting the scope entirely
 * preserves today's whole-scope behaviour byte-for-byte (NFR-066-03) — every
 * existing album caller of `getRatios()` keeps calling it with zero arguments.
 */
export type PhotoRatiosScope = { bucketIds: string[] } | { photoIds: string[] } | { limit: number };

/**
 * Consumes Feature 064's three `GET /api/v3/Albums/{album_id}/Photos*`
 * endpoints, plus Feature 102's `/Photos/urls` and Feature 122's `/Photos/statistics`. Cached the same way `AlbumChildrenV3Service`'s calls are — via
 * `axios-cache-interceptor`'s enumerable `id`s — rather than a bespoke
 * store-level cache.
 */
const PhotoChildrenV3Service = {
	getBuckets(album_id: string): Promise<AxiosResponse<PhotoBucketResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos/buckets`, {
			data: {},
			id: `photo_v3_buckets_${album_id}`,
		});
	},

	/**
	 * `scope` mirrors `getDetails()`'s own mutually-exclusive scoping — see
	 * `PhotoRatiosScope`. Omitted (every existing album caller), the request/
	 * cache `id` is byte-identical to before this feature (NFR-066-03); a
	 * scope folds a digest into the `id` so two different bucket windows (or
	 * a bucket window vs. the whole scope) for the same album never collide
	 * in the axios-cache-interceptor client cache — mirrors `getDetails()`'s
	 * own `cacheDigest` construction exactly (Feature 066, FR-066-11).
	 */
	getRatios(album_id: string, scope?: PhotoRatiosScope): Promise<AxiosResponse<PhotoRatioResource>> {
		const requester = axios as unknown as AxiosCacheInstance;

		let param = "";
		let cacheDigest = "";
		if (scope !== undefined) {
			if ("bucketIds" in scope) {
				const sortedIds = [...scope.bucketIds].sort();
				param = `?${sortedIds.map((id) => `bucket_ids[]=${encodeURIComponent(id)}`).join("&")}`;
				cacheDigest = `_buckets_${sortedIds.join(",")}`;
			} else if ("photoIds" in scope) {
				const sortedIds = [...scope.photoIds].sort();
				param = `?${sortedIds.map((id) => `photo_ids[]=${encodeURIComponent(id)}`).join("&")}`;
				cacheDigest = `_ids_${sortedIds.join(",")}`;
			} else {
				param = `?limit=${scope.limit}`;
				cacheDigest = `_limit_${scope.limit}`;
			}
		}

		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos${param}`, {
			data: {},
			id: `photo_v3_ratios_${album_id}${cacheDigest}`,
		});
	},

	/**
	 * `scope` is exactly-one-of `{bucketId}` (uncapped, no truncation) or
	 * `{photoIds}` (capped at 300 as input by the backend, 422 above) —
	 * mirrors `GetPhotoDetailsRequest`'s own mutually-exclusive validation.
	 * This feature only ever calls it in `{photoIds}` mode (Q-065-03), a
	 * handful of ids at a time.
	 */
	getDetails(album_id: string, scope: PhotoDetailsScope): Promise<AxiosResponse<PhotoDetailResource>> {
		const requester = axios as unknown as AxiosCacheInstance;

		let param = "";
		let cacheDigest = "";
		if ("bucketId" in scope) {
			param = `?bucket_id=${encodeURIComponent(scope.bucketId)}`;
			cacheDigest = `bucket_${scope.bucketId}`;
		} else {
			const sortedIds = [...scope.photoIds].sort();
			param = `?${sortedIds.map((id) => `photo_ids[]=${encodeURIComponent(id)}`).join("&")}`;
			cacheDigest = `ids_${sortedIds.join(",")}`;
		}

		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos/details${param}`, {
			data: {},
			id: `photo_v3_details_${album_id}_${cacheDigest}`,
		});
	},

	/**
	 * Direct tile URLs of at most 300 photos (Feature 102, FR-102-05). Not
	 * cached: the tile URL loader asks for each id once per load of the
	 * album's photos, and S3 presigned URLs expire. `density` picks `small`
	 * (1) or `small2x` (2) first for the grid URLs.
	 */
	getUrls(album_id: string, photo_ids: string[], density: 1 | 2): Promise<AxiosResponse<PhotoUrlResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		const param = photo_ids.map((id) => `photo_ids[]=${encodeURIComponent(id)}`).join("&") + `&density=${density}`;

		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos/urls?${param}`, {
			data: {},
			cache: false,
		});
	},

	/**
	 * Placeholders of the album's photos (Feature 124, FR-124-01). Not cached
	 * here (FR-124-04): the placeholder store keeps every answer by photo id
	 * for the page's lifetime, and per-window cache ids could not be cleared
	 * by `AlbumService.clearCache()` after an upload.
	 */
	getPlaceholders(album_id: string, scope: PhotoPlaceholdersScope = {}): Promise<AxiosResponse<PhotoPlaceholderResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		const params = (scope.bucketIds ?? []).map((id) => `bucket_ids[]=${encodeURIComponent(id)}`);
		if (scope.offset !== undefined && scope.offset > 0) {
			params.push(`offset=${scope.offset}`);
		}
		if (scope.limit !== undefined) {
			params.push(`limit=${scope.limit}`);
		}
		const query = params.length > 0 ? `?${params.join("&")}` : "";

		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos/placeholders${query}`, {
			data: {},
			cache: false,
		});
	},

	/**
	 * EXIF counts of the album's direct photos for the statistics drawer
	 * (Feature 122, ADR-122-01). Not cached: the drawer asks again each time
	 * it opens, so edits show at once.
	 */
	getStatistics(album_id: string): Promise<AxiosResponse<AlbumExifStatisticsResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/Photos/statistics`, {
			data: {},
			cache: false,
		});
	},
};

export default PhotoChildrenV3Service;
