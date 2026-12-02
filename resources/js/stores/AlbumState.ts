import { ALL } from "@/config/constants";
import AlbumService from "@/services/album-service";
import AlbumChildrenV3Service from "@/services/album-children-v3-service";
import FaceDetectionService from "@/services/face-detection-service";
import { defineStore } from "pinia";
import { useTogglablesStateStore } from "./ModalsState";
import { usePhotosStore } from "./PhotosState";
import { useAlbumsStore } from "./AlbumsState";
import { useLycheeStateStore } from "./LycheeState";
import { useLayoutStore } from "./LayoutState";
import { useUserStore } from "./UserState";
import { computeBucketBoundaries, type AlbumBucketBoundary } from "@/v8/utils/albumBucketBoundaries";
import { adaptAlbumChildTile, combineAlbumChildRights, isRegularAlbumParentOwner, DEFAULT_ALBUM_CHILD_RIGHTS } from "@/v8/utils/adaptAlbumChildTile";
import PhotoChildrenV3Service, { type PhotoBucketResource } from "@/services/photo-children-v3-service";
import { adaptPhotoTile, linkNeighbours, mergePhotoDetail, tileIndexById } from "@/v8/utils/adaptPhotoTile";
import { createDetailRequests } from "@/utils/detailRequests";
import { useTilePlaceholdersStore } from "./TilePlaceholdersState";
import { bucketWindowsOf, buildWholeAlbumWindows, type PlaceholderWindow } from "@/v8/utils/placeholderWindows";

export type AlbumStore = ReturnType<typeof useAlbumStore>;

/** In-flight tier-3 requests of album photos (FR-103-08). */
const albumDetailRequests = createDetailRequests();

export const useAlbumStore = defineStore("album-store", {
	state: () => ({
		albumId: undefined as string | undefined,
		modelAlbum: undefined as App.Http.Resources.Models.HeadAlbumResource | undefined,
		tagAlbum: undefined as App.Http.Resources.Models.HeadTagAlbumResource | undefined,
		personAlbum: undefined as App.Http.Resources.Models.HeadPersonAlbumResource | undefined,
		smartAlbum: undefined as App.Http.Resources.Models.HeadSmartAlbumResource | undefined,

		isPasswordProtected: false as boolean,
		config: undefined as App.Http.Resources.GalleryConfigs.AlbumConfig | undefined,
		isLoading: false as boolean,
		_loadingAlbumId: undefined as undefined | string,
		_loadingPage: undefined as undefined | number,

		// Legacy pagination state (for Smart albums via /Album endpoint)
		current_page: 1,
		last_page: 0,
		per_page: 0,
		total: 0,

		// New pagination state for photos (via /Album::photos endpoint)
		photos_current_page: 1,
		photos_last_page: 0,
		photos_per_page: 0,
		photos_total: 0,
		photos_loading: false as boolean,
		/** Earliest page that has been loaded into the photos store (used for background prepend tracking). */
		photos_min_page: 1,

		// New pagination state for albums (via /Album::albums endpoint)
		albums_current_page: 1,
		albums_last_page: 0,
		albums_per_page: 0,
		albums_total: 0,
		albums_loading: false as boolean,

		// Tier 1 (buckets) + derived boundary metadata for the
		// flag-on virtualized subalbum grid/list. Tier 2 itself isn't kept
		// separately once adapted — albumsStore.albums (AdaptedAlbumTile[])
		// is the actual display source.
		bucketsV3: undefined as App.Http.Resources.V3.AlbumBucketResource | undefined,
		boundariesV3: null as AlbumBucketBoundary[] | null,

		// Tier 1 (buckets) + derived boundary metadata + raw per-tile aspect
		// ratios for the flag-on virtualized photo grid (Feature 065) — named
		// distinctly from the album-child fields above since one navigation
		// can show both an album's sub-albums and its own direct photos
		// simultaneously (FR-065-03). `photoRatiosV3` is the one piece tier 2
		// carries that has no place on a `PhotoResource`-shaped tile itself
		// (no such field exists on the real model) — kept as a parallel,
		// index-aligned array instead, consumed only by
		// `computePhotoLayout()`.
		photoBucketsV3: undefined as PhotoBucketResource | undefined,
		photoBoundariesV3: null as AlbumBucketBoundary[] | null,
		photoRatiosV3: [] as number[],
		// Ids already resolved via `loadPhotoDetails()` for the
		// currently-browsed album — dedupes repeat fetches within one album
		// visit; cleared on every navigation (NFR-065-09), never grows
		// across albums.
		photoDetailsResolvedIds: {} as Record<string, boolean>,

		// Tag filter state for photos
		active_tag_filter: null as { tag_ids: number[]; tag_logic: string } | null,

		// Person filter state for photos
		active_person_filter: null as string | null,

		// Bumped whenever the tags of the photos of this album have been edited.
		// Components displaying the album tag list watch it to refetch that list.
		// Intentionally not cleared by reset(): it is a monotonic change signal.
		tags_revision: 0,

		// People in this album (loaded lazily)
		album_people: [] as App.Http.Resources.Models.PersonResource[],
		album_people_total: 0 as number,
		album_people_loaded: false as boolean,
	}),
	actions: {
		refresh(): Promise<void> {
			// After an upload, move or delete: the album's placeholder windows
			// are asked again (Feature 124, Q-124-09).
			if (this.albumId !== undefined) {
				useTilePlaceholdersStore().forget(this.albumId);
			}
			this.reset();
			return this.load();
		},
		bumpTagsRevision() {
			this.tags_revision++;
		},
		reset() {
			this.modelAlbum = undefined;
			this.tagAlbum = undefined;
			this.personAlbum = undefined;
			this.smartAlbum = undefined;
			this.isPasswordProtected = false;
			this.config = undefined;
			this.isLoading = false;
			// Reset pagination state
			this.photos_current_page = 1;
			this.photos_last_page = 0;
			this.photos_per_page = 0;
			this.photos_total = 0;
			this.photos_loading = false;
			this.photos_min_page = 1;
			this.albums_current_page = 1;
			this.albums_last_page = 0;
			this.albums_per_page = 0;
			this.albums_total = 0;
			this.albums_loading = false;
			this.bucketsV3 = undefined;
			this.boundariesV3 = null;
			this.photoBucketsV3 = undefined;
			this.photoBoundariesV3 = null;
			this.photoRatiosV3 = [];
			this.photoDetailsResolvedIds = {};
			// Reset tag filter
			this.active_tag_filter = null;
			// Reset person filter and people list
			this.active_person_filter = null;
			this.album_people = [];
			this.album_people_total = 0;
			this.album_people_loaded = false;
		},

		/**
		 * Load album metadata without children/photos arrays.
		 * Uses the new /Album::head pagination endpoint for efficient loading.
		 *
		 * Handles:
		 * - Model albums (regular albums with children and photos)
		 * - Tag albums (albums based on photo tags)
		 * - Smart albums (Recent, Highlighted, On This Day, Unsorted, Untagged)
		 * - Password-protected albums
		 * - Race conditions when user navigates quickly between albums
		 */
		loadHead(): Promise<void> {
			const togglableState = useTogglablesStateStore();
			const layoutStore = useLayoutStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			// Capture the album ID we're loading to detect race conditions
			const requestedAlbumId = this.albumId;
			// Track which album is currently being loaded
			this._loadingAlbumId = requestedAlbumId;
			this.isLoading = true;

			return AlbumService.getHead(requestedAlbumId)
				.then((data) => {
					// Race condition check #1: User navigated away while request was in flight
					if (this.albumId !== requestedAlbumId) {
						return;
					}

					// Exit early if the albumId changed while we were loading
					// (e.g. user clicked on another album, or went back/forward in history)
					// In that case, we don't want to override the state with the old album.
					this.isPasswordProtected = false;
					// Race condition check #2: Another load() call started for a different album
					if (this._loadingAlbumId !== requestedAlbumId) {
						return;
					}
					this.config = data.data.config;
					layoutStore.layout = data.data.config.photo_layout;

					if (data.data.config.is_model_album) {
						this.modelAlbum = data.data.resource as App.Http.Resources.Models.HeadAlbumResource;
						return;
					}
					if (data.data.config.is_base_album) {
						const resource = data.data.resource as Record<string, unknown>;
						if ("is_person_album" in resource && resource.is_person_album) {
							this.personAlbum = data.data.resource as App.Http.Resources.Models.HeadPersonAlbumResource;
						} else {
							this.tagAlbum = data.data.resource as App.Http.Resources.Models.HeadTagAlbumResource;
						}
						return;
					}
					this.smartAlbum = data.data.resource as App.Http.Resources.Models.HeadSmartAlbumResource;
				})
				.catch((error) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					if (error.response && error.response.status === 401 && error.response.data.message === "Password required") {
						this.isPasswordProtected = true;
					} else if (error.response && error.response.status === 403 && error.response.data.message === "Password required") {
						this.isPasswordProtected = true;
					} else if (error.response && error.response.status === 401) {
						togglableState.is_login_open = true;
					} else {
						console.error(error);
					}
				})
				.finally(() => {
					if (this._loadingAlbumId === requestedAlbumId) {
						this._loadingAlbumId = undefined;
						this.isLoading = false;
					}
				});
		},

		/**
		 * Load paginated child albums for the current album.
		 *
		 * @param page - Page number to load (1-indexed)
		 * @param append - If true, merge with existing albums; if false, replace them
		 *
		 * The append parameter is critical for different UI modes:
		 * - append=false: Used when loading first page or navigating to specific page
		 * - append=true: Used by infinite scroll and "Load More" button
		 */
		loadAlbums(page: number = 1, append: boolean = false): Promise<void> {
			const albumsStore = useAlbumsStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			// Capture current album ID to detect navigation during loading
			const requestedAlbumId = this.albumId;
			this.albums_loading = true;

			return AlbumService.getAlbums(requestedAlbumId, page)
				.then((data) => {
					// Race condition guard: Don't update state if user navigated away
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					// Append mode: Merge new albums with existing (for infinite scroll/load more)
					// Replace mode: Show only the new page (for page navigation)
					if (append) {
						albumsStore.albums = [...albumsStore.albums, ...data.data.data];
					} else {
						albumsStore.albums = data.data.data;
					}
					if (useLycheeStateStore().is_debug_enabled) {
						console.debug(`albums: ${albumsStore.albums.length}/${data.data.total}`);
					}
					this.albums_current_page = data.data.current_page;
					this.albums_last_page = data.data.last_page;
					this.albums_per_page = data.data.per_page;
					this.albums_total = data.data.total;
				})
				.catch((error) => {
					console.error(error);
				})
				.finally(() => {
					this.albums_loading = false;
				});
		},

		/**
		 * Load paginated photos for the current album.
		 *
		 * @param page - Page number to load (1-indexed)
		 * @param append - If true, merge with existing photos; if false, replace them
		 * @param prepend - If true, insert photos at the beginning (for background loading of previous pages)
		 *
		 * Handles timeline mode: When append=true and timeline is enabled,
		 * PhotosState.appendPhotos() intelligently merges photos into existing
		 * timeline groups rather than creating duplicate date headers.
		 */
		loadPhotos(page: number = 1, append: boolean = false, prepend: boolean = false): Promise<void> {
			const photosState = usePhotosStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			// Capture current album ID to detect navigation during loading
			const requestedAlbumId = this.albumId;
			// Background prepend operations don't show a loading indicator to
			// avoid flickering and to not block the loadMorePhotos guard.
			if (!prepend) {
				this.photos_loading = true;
			}

			// Extract active filter params from state
			const tag_ids = this.active_tag_filter?.tag_ids ?? null;
			const tag_logic = this.active_tag_filter?.tag_logic ?? "OR";
			const person_id = this.active_person_filter ?? null;

			return AlbumService.getPhotos(requestedAlbumId, page, tag_ids, tag_logic, person_id)
				.then((data) => {
					// Race condition guard: Don't update state if user navigated away
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					// prependPhotos inserts before existing photos for prepend=true (background loading of previous pages)
					// appendPhotos handles timeline merging for append=true
					// setPhotos replaces all photos and rebuilds timeline for append=false
					if (prepend) {
						photosState.prependPhotos(data.data.photos, this.config?.is_photo_timeline_enabled ?? false, page);
						// Track the earliest page that has been prepended
						if (page < this.photos_min_page) {
							this.photos_min_page = page;
						}
					} else if (append) {
						photosState.appendPhotos(data.data.photos, this.config?.is_photo_timeline_enabled ?? false, page);
						this.photos_current_page = data.data.current_page;
						this.photos_last_page = data.data.last_page;
						this.photos_per_page = data.data.per_page;
						this.photos_total = data.data.total;
					} else {
						photosState.setPhotos(data.data.photos, this.config?.is_photo_timeline_enabled ?? false, page);
						this.photos_current_page = data.data.current_page;
						this.photos_last_page = data.data.last_page;
						this.photos_per_page = data.data.per_page;
						this.photos_total = data.data.total;
						this.photos_min_page = page;
					}
					if (useLycheeStateStore().is_debug_enabled) {
						console.debug(`photos: ${photosState.photos.length}/${data.data.total}`);
					}
				})
				.catch((error) => {
					console.error(error);
				})
				.finally(() => {
					if (!prepend) {
						this.photos_loading = false;
					}
				});
		},

		/**
		 * Flag-aware dispatcher for the direct-photos fetch (Feature 065,
		 * mirrors `loadAlbumsAuto()`): v3 tier 1+2 when `isPhotoSoaActive`,
		 * v2 `loadPhotos()` otherwise. The sole call site for a fresh
		 * navigation, and for every tag/person filter toggle.
		 */
		loadPhotosAuto(): Promise<void> {
			if (this.isPhotoSoaActive) {
				return this.loadPhotosV3();
			}
			return this.loadPhotos(1, false);
		},

		/**
		 * Fetches tier 1 (buckets) + tier 2 (ratios) together and adapts
		 * each row into a full, `PhotoResource`-shaped tile
		 * (`adaptPhotoTile()`), written into `photosState.photos` — the same
		 * field the v2 path already populates, no new tile-array field
		 * (mirrors `loadAlbumsV3()`'s own discipline). No windowed
		 * pagination: tier 2 is whole-album-at-once, so the existing
		 * `photos_*`-pagination fields are left at their reset defaults
		 * (`Pagination` is hidden for this path by `AlbumPanel.vue`'s own
		 * `isPhotoSoaActive` check, mirroring the sub-album pattern).
		 */
		loadPhotosV3(): Promise<void> {
			const photosState = usePhotosStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			const requestedAlbumId = this.albumId;
			this.photos_loading = true;

			const bucketsRequest = PhotoChildrenV3Service.getBuckets(requestedAlbumId);
			// Feature 124 (Q-124-08): the placeholder walk starts on the buckets
			// answer, without waiting on the ratios. Failures surface below.
			bucketsRequest.then((response) => this.startPlaceholderWalk(requestedAlbumId, bucketWindowsOf(response.data))).catch(() => undefined);

			return Promise.all([bucketsRequest, PhotoChildrenV3Service.getRatios(requestedAlbumId)])
				.then(([bucketsResponse, ratiosResponse]) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}

					const buckets = bucketsResponse.data;
					const ratios = ratiosResponse.data;
					if (!buckets.bucketable) {
						// No counts without buckets: sliced once the ratios give the photo count (FR-124-06).
						this.startPlaceholderWalk(requestedAlbumId, buildWholeAlbumWindows(ratios.ids.length));
					}

					this.photoBucketsV3 = buckets;
					this.photoBoundariesV3 = computeBucketBoundaries(buckets, ratios.ids.length);
					this.photoRatiosV3 = ratios.ratios;
					this.photoDetailsResolvedIds = {};

					const lycheeStore = useLycheeStateStore();
					const tiles = ratios.ids.map((_, i) => adaptPhotoTile(i, ratios, requestedAlbumId, lycheeStore));
					// next_photo_id/previous_photo_id are derived purely
					// client-side from array order (FR-065-15), never from a
					// backend field — neither tier ever carries one. Set on the
					// plain tiles before the store holds them (FR-103-03).
					linkNeighbours(tiles);
					photosState.setPhotos(tiles, false);

					this.photos_current_page = 1;
					this.photos_last_page = 1;
					this.photos_per_page = tiles.length;
					this.photos_total = tiles.length;
					this.photos_min_page = 1;
				})
				.catch((error) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					console.error(error);
				})
				.finally(() => {
					if (this.albumId === requestedAlbumId) {
						this.photos_loading = false;
					}
				});
		},

		/**
		 * Hands the placeholder windows of `albumId` to the placeholder store
		 * (Feature 124, FR-124-05), unless the user has left the album or the
		 * windows are not known yet (`null`).
		 */
		startPlaceholderWalk(albumId: string, windows: PlaceholderWindow[] | null): void {
			if (windows === null || this.albumId !== albumId) {
				return;
			}
			void useTilePlaceholdersStore().start(albumId, windows);
		},

		/**
		 * On-demand, bounded tier-3 (`details`) fetch (G5) — called only
		 * from the lightbox-open path (`PhotoState.ts.load()`) and the
		 * detail-dependent edit dialogs, themselves gated on
		 * `isPhotoSoaActive` (Q-065-05) before ever calling this. Already-
		 * resolved ids (`photoDetailsResolvedIds`) are skipped; results are
		 * merged directly into the matching `photosState.photos` element in
		 * place (`mergePhotoDetail()`), so every existing reactive consumer
		 * — `PhotoState.ts`'s lightbox getters included — picks up the
		 * richer data with zero getter-level changes. Never called with
		 * more than a handful of ids at a time in this feature (NFR-065-04);
		 * defensively chunks at Feature 064's own 300-id input cap regardless.
		 */
		async loadPhotoDetails(ids: string[]): Promise<boolean> {
			const photosState = usePhotosStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return true;
			}

			const requestedAlbumId = this.albumId;
			const indexById = tileIndexById(photosState.photos);

			// Ids already merged or in flight are not requested again; resolves
			// false when a request carrying one of `ids` failed (FR-103-07/08).
			return albumDetailRequests.load(
				ids.filter((id) => indexById.has(id)),
				(id) => this.photoDetailsResolvedIds[id] === true,
				async (idsToFetch) => {
					const CHUNK_SIZE = 300;
					const chunks: string[][] = [];
					for (let i = 0; i < idsToFetch.length; i += CHUNK_SIZE) {
						chunks.push(idsToFetch.slice(i, i + CHUNK_SIZE));
					}

					const responses = await Promise.all(
						chunks.map((chunk) => PhotoChildrenV3Service.getDetails(requestedAlbumId, { photoIds: chunk })),
					);

					if (this.albumId !== requestedAlbumId) {
						return;
					}

					const indexAfter = tileIndexById(photosState.photos);
					for (const response of responses) {
						const detail = response.data;
						for (let i = 0; i < detail.ids.length; i++) {
							const index = indexAfter.get(detail.ids[i]);
							if (index !== undefined) {
								mergePhotoDetail(photosState.photos[index], detail, i);
							}
						}
					}
					for (const id of idsToFetch) {
						this.photoDetailsResolvedIds[id] = true;
					}
				},
			);
		},

		/**
		 * Re-fetch the photos which are currently displayed, in place.
		 *
		 * Contrary to `refresh()`, the store is never `reset()`: the album head, the
		 * config, the active filters and the loaded page window
		 * (`photos_min_page` … `photos_current_page`) are all preserved, and the
		 * thumbnails are swapped in a single mutation once every page has been
		 * received.  The album panel therefore never unmounts, which keeps the
		 * scroll position — and the photo selection — intact.
		 *
		 * Meant for operations which edit photos in place (tags, license, …) and do
		 * not change which photos belong to the album.
		 */
		async reloadLoadedPhotos(): Promise<void> {
			const photosState = usePhotosStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return;
			}

			// On the SoA path (Feature 065), tier 1+2 is whole-album/unpaginated
			// — there's no page window to re-fetch, so re-run the same
			// dispatcher a fresh navigation uses instead (also correctly
			// reflects a bucket-placement change, e.g. a title edit under a
			// TITLE-sorted album, since the backend already recomputed
			// `bucket_id` server-side by the time this re-fetch runs — G8).
			if (this.isPhotoSoaActive) {
				await this.loadPhotosV3();
				return;
			}

			// Capture current album ID to detect navigation during loading
			const requestedAlbumId = this.albumId;
			const firstPage = this.photos_min_page;
			const lastPage = Math.max(firstPage, this.photos_current_page);

			// Extract active filter params from state
			const tag_ids = this.active_tag_filter?.tag_ids ?? null;
			const tag_logic = this.active_tag_filter?.tag_logic ?? "OR";
			const person_id = this.active_person_filter ?? null;

			const pages: number[] = [];
			for (let page = firstPage; page <= lastPage; page++) {
				pages.push(page);
			}

			this.photos_loading = true;
			try {
				const responses = await Promise.all(
					pages.map((page) => AlbumService.getPhotos(requestedAlbumId, page, tag_ids, tag_logic, person_id, true)),
				);

				// Race condition guard: Don't update state if user navigated away
				if (this.albumId !== requestedAlbumId) {
					return;
				}

				const isTimeline = this.config?.is_photo_timeline_enabled ?? false;
				responses.forEach((response, idx) => {
					// The first page replaces the collection, the following ones extend it,
					// so the page window stays exactly the same as before the reload.
					if (idx === 0) {
						photosState.setPhotos(response.data.photos, isTimeline, pages[idx]);
					} else {
						photosState.appendPhotos(response.data.photos, isTimeline, pages[idx]);
					}
				});

				const last = responses[responses.length - 1].data;
				this.photos_current_page = last.current_page;
				this.photos_last_page = last.last_page;
				this.photos_per_page = last.per_page;
				this.photos_total = last.total;
				this.photos_min_page = firstPage;
			} catch (error) {
				console.error(error);
			} finally {
				this.photos_loading = false;
			}
		},

		/**
		 * Convenience method to load the next page of photos.
		 * Used by infinite scroll and "Load More" button components.
		 *
		 * Guards prevent:
		 * - Loading while already loading (rapid scrolling/clicking)
		 * - Loading beyond last page (when all content is loaded)
		 */
		loadMorePhotos(): Promise<void> {
			// Guard against duplicate requests while loading
			if (this.photos_loading) {
				return Promise.resolve();
			}
			// Guard against loading beyond last page
			if (this.photos_current_page >= this.photos_last_page) {
				return Promise.resolve();
			}
			// Load next page with append=true to merge with existing photos
			return this.loadPhotos(this.photos_current_page + 1, true);
		},

		/**
		 * Convenience method to load the next page of albums.
		 * Used by infinite scroll and "Load More" button components.
		 *
		 * Guards prevent:
		 * - Loading while already loading (rapid scrolling/clicking)
		 * - Loading beyond last page (when all content is loaded)
		 */
		loadMoreAlbums(): Promise<void> {
			// Guard against duplicate requests while loading
			if (this.albums_loading) {
				return Promise.resolve();
			}
			// Guard against loading beyond last page
			if (this.albums_current_page >= this.albums_last_page) {
				return Promise.resolve();
			}
			// Load next page with append=true to merge with existing albums
			return this.loadAlbums(this.albums_current_page + 1, true);
		},

		/**
		 * Flag-aware dispatcher for the subalbum-children fetch: v3 tier 1+2
		 * (+ background tier 3) when the flag is on, v2
		 * `loadAlbums()` otherwise. The sole call site `load()` uses instead
		 * of calling `loadAlbums(1, false)` directly.
		 */
		loadAlbumsAuto(): Promise<void> {
			const lycheeStore = useLycheeStateStore();
			if (lycheeStore.is_struct_of_array_enabled) {
				return this.loadAlbumsV3().then(() => {
					void this.loadAlbumsV3Rights();
				});
			}
			return this.loadAlbums(1, false);
		},

		/**
		 * Fetches tier 1 (buckets) + tier 2 (children) together and adapts
		 * each child into an `AdaptedAlbumTile`, written into
		 * `albumsStore.albums` — the flag-on replacement for v2's
		 * `loadAlbums()`. No windowed pagination: tier 2
		 * is whole-album-at-once, so the existing
		 * `albums_*`-pagination fields are set to a single "page 1 of 1"
		 * shape rather than needing a dedicated v3 branch in `AlbumPanel.vue`.
		 */
		loadAlbumsV3(): Promise<void> {
			const albumsStore = useAlbumsStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			const requestedAlbumId = this.albumId;
			this.albums_loading = true;

			// GetAlbumBucketsRequest resolves plain Album ids only — a
			// TagAlbum/PersonAlbum id 404s there (mirrors
			// loadAlbumsV3Rights()'s isRegularAlbumParent guard), which would
			// otherwise fail the whole Promise.all and leave albumsStore.albums
			// stale. Skip the request for those and fall back to the same
			// non-bucketable shape bucketableV3 already renders flat.
			const isRegularAlbumParent = this.modelAlbum !== undefined;
			const bucketsPromise: Promise<App.Http.Resources.V3.AlbumBucketResource> = isRegularAlbumParent
				? AlbumChildrenV3Service.getBuckets(requestedAlbumId).then((response) => response.data)
				: Promise.resolve({ bucket_ids: [], counts: [], labels: [], bucketable: false });

			return Promise.all([bucketsPromise, AlbumChildrenV3Service.getChildren(requestedAlbumId)])
				.then(([buckets, childrenResponse]) => {
					// Race condition guard: don't apply a response for an album
					// the user has already navigated away from (mirrors
					// loadAlbums()/loadPhotos()'s existing requestedAlbumId
					// pattern, no separate mechanism needed).
					if (this.albumId !== requestedAlbumId) {
						return;
					}

					const children = childrenResponse.data;

					this.bucketsV3 = buckets;
					this.boundariesV3 = computeBucketBoundaries(buckets, children.ids.length);

					const lycheeStore = useLycheeStateStore();
					albumsStore.albums = children.ids.map((_, i) => adaptAlbumChildTile(i, children, DEFAULT_ALBUM_CHILD_RIGHTS, lycheeStore));

					this.albums_current_page = 1;
					this.albums_last_page = 1;
					this.albums_per_page = children.ids.length;
					this.albums_total = children.ids.length;
				})
				.catch((error) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					console.error(error);
				})
				.finally(() => {
					if (this.albumId === requestedAlbumId) {
						this.albums_loading = false;
					}
				});
		},

		/**
		 * Background-fetches tier 3 (rights) immediately after tier 1+2
		 * resolve and reactively merges the combined rights into
		 * each already-adapted child in place.
		 */
		loadAlbumsV3Rights(): Promise<void> {
			const albumsStore = useAlbumsStore();
			const userStore = useUserStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			const requestedAlbumId = this.albumId;
			// Captured now, before any `await` — reflects the branch load()
			// already resolved for this navigation (modelAlbum/tagAlbum/
			// personAlbum are set before loadAlbumsAuto() is ever called).
			const isRegularAlbumParent = this.modelAlbum !== undefined;

			return AlbumChildrenV3Service.getRights(requestedAlbumId)
				.then((response) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}

					const rightsV3 = response.data;
					const indexById = new Map(rightsV3.ids.map((id, i) => [id, i]));

					albumsStore.albums = albumsStore.albums.map((tile) => {
						const i = indexById.get(tile.id);
						if (i === undefined) {
							return tile;
						}
						return {
							...tile,
							rights: combineAlbumChildRights(
								i,
								rightsV3,
								isRegularAlbumParentOwner(rightsV3, isRegularAlbumParent, userStore.user?.id),
								albumsStore.rootRights?.can_upload,
							),
						};
					});
				})
				.catch((error) => {
					if (this.albumId !== requestedAlbumId) {
						return;
					}
					console.error(error);
				});
		},

		/**
		 * Set tag filter and reload photos.
		 * Resets to page 1 and replaces existing photos.
		 */
		setTagFilter(tag_ids: number[], tag_logic: string = "OR"): Promise<void> {
			this.active_tag_filter = { tag_ids, tag_logic };
			// A tag filter is active → isPhotoSoaActive is now false (NG4) —
			// loadPhotosAuto() dispatches to the v2 path, exactly as calling
			// loadPhotos(1, false) directly would have.
			return this.loadPhotosAuto();
		},

		/**
		 * Clear tag filter and reload all photos.
		 * Resets to page 1 and replaces existing photos.
		 */
		clearTagFilter(): Promise<void> {
			this.active_tag_filter = null;
			// isPhotoSoaActive may now be true again (flag on, regular Album,
			// no other filter) — loadPhotosAuto() re-dispatches accordingly.
			return this.loadPhotosAuto();
		},

		/**
		 * Load all people detected in the album (first page, up to pagination limit).
		 * Safe to call multiple times — skips if already loaded.
		 */
		loadAlbumPeople(): Promise<void> {
			if (this.album_people_loaded || !this.albumId || this.albumId === ALL) {
				return Promise.resolve();
			}
			return FaceDetectionService.getAlbumPeople(this.albumId)
				.then((response) => {
					this.album_people = response.data.data;
					this.album_people_total = response.data.total;
					this.album_people_loaded = true;
				})
				.catch((error) => {
					console.error(error);
				});
		},

		/** Filter photos to those containing the given person and reload. */
		setPersonFilter(person_id: string): Promise<void> {
			this.active_person_filter = person_id;
			// A person filter is active → isPhotoSoaActive is now false (NG4).
			return this.loadPhotosAuto();
		},

		/** Clear person filter and reload all photos. */
		clearPersonFilter(): Promise<void> {
			this.active_person_filter = null;
			return this.loadPhotosAuto();
		},

		/**
		 * Search for a photo across pages that have not yet been loaded.
		 *
		 * The search first goes backward (prepending pages from startPage-1 down to 1),
		 * then forward (appending pages from startPage+1 up to photos_last_page), stopping
		 * as soon as the photo is found.  Each iteration guards against concurrent
		 * navigation by comparing this.albumId with requestedAlbumId.
		 *
		 * @param photoId          - The photo ID to search for
		 * @param startPage        - The page that was already loaded (search starts around it)
		 * @param requestedAlbumId - The album ID captured at the start of load(); used to
		 *                           abort the search when the user navigates away
		 */
		async _searchPhotoInPages(photoId: string, startPage: number, requestedAlbumId: string): Promise<void> {
			const photosState = usePhotosStore();

			// Clamp to the actual last page so an out-of-range `?page=N` doesn't trigger
			// a long chain of requests for pages that do not exist.
			const effectiveStart = Math.min(startPage, this.photos_last_page);

			// Search backward: prepend pages from startPage-1 down to 1
			for (let p = effectiveStart - 1; p >= 1; p--) {
				if (this.albumId !== requestedAlbumId) {
					return;
				}
				await this.loadPhotos(p, false, true);
				if (photosState.photos.some((ph) => ph.id === photoId)) {
					return;
				}
			}

			// Search forward: append pages from startPage+1 up to photos_last_page
			for (let p = effectiveStart + 1; p <= this.photos_last_page; p++) {
				if (this.albumId !== requestedAlbumId) {
					return;
				}
				await this.loadPhotos(p, true, false);
				if (photosState.photos.some((ph) => ph.id === photoId)) {
					return;
				}
			}
		},

		/**
		 * Load the album metadata and first batch of photos.
		 *
		 * @param startPage - The page to load first. When provided (>1), that page is loaded
		 *                    immediately so a directly linked photo can be displayed, then
		 *                    pages 1…startPage-1 are loaded in the background (prepended).
		 * @param photoId   - Optional photo ID expected on this page. When given and not
		 *                    found in startPage, other pages are searched sequentially
		 *                    (backward then forward) before giving up and showing the album.
		 *                    The ?page=N query parameter is treated as a hint, not a guarantee.
		 */
		async load(startPage: number = 1, photoId?: string): Promise<void> {
			const togglableState = useTogglablesStateStore();
			const photosState = usePhotosStore();
			const albumsStore = useAlbumsStore();
			const layoutStore = useLayoutStore();

			if (this.albumId === ALL || this.albumId === undefined) {
				return Promise.resolve();
			}

			const requestedAlbumId = this.albumId;
			this._loadingAlbumId = requestedAlbumId;
			this.isLoading = true;

			return AlbumService.getHead(requestedAlbumId)
				.then(async (data) => {
					// Exit early if the albumId changed while we were loading
					// (e.g. user clicked on another album, or went back/forward in history)
					// In that case, we don't want to override the state with the old album,
					// so this check runs before any state is reset.
					if (this._loadingAlbumId !== requestedAlbumId) {
						return;
					}

					this.isPasswordProtected = false;
					this.config = undefined;
					this.modelAlbum = undefined;
					this.tagAlbum = undefined;
					this.personAlbum = undefined;
					this.smartAlbum = undefined;

					// Clear existing data to avoid showing stale content from previous album
					albumsStore.reset();
					photosState.reset();

					this.config = data.data.config;
					layoutStore.layout = data.data.config.photo_layout;

					// Clamp startPage to a valid range (guard against bad query params)
					const resolvedStart = startPage > 1 ? startPage : 1;

					// Parent type is resolved *before* the photo-loading dispatch below
					// (moved up from its previous position after that call) since
					// `isPhotoSoaActive` (Feature 065) needs `this.modelAlbum` to already
					// reflect this navigation's own parent, not the previous one's.
					const loader: Promise<void>[] = [];

					if (data.data.config.is_model_album) {
						this.modelAlbum = data.data.resource as App.Http.Resources.Models.HeadAlbumResource;
						loader.push(this.loadAlbumsAuto());
					} else if (data.data.config.is_base_album) {
						const resource = data.data.resource as Record<string, unknown>;
						if ("is_person_album" in resource && resource.is_person_album) {
							this.personAlbum = data.data.resource as App.Http.Resources.Models.HeadPersonAlbumResource;
						} else {
							this.tagAlbum = data.data.resource as App.Http.Resources.Models.HeadTagAlbumResource;
						}
						// TagAlbum/PersonAlbum also expose "matching albums" (real albums
						// carrying the tag as metadata / containing a matching face) via the
						// same paginated /Album::albums endpoint used for real Album children.
						loader.push(this.loadAlbumsAuto());
					} else {
						this.smartAlbum = data.data.resource as App.Http.Resources.Models.HeadSmartAlbumResource;
					}

					// Load the target page first so a directly linked photo can be displayed
					// immediately. Previous pages are prepended in background afterwards.
					// On the SoA path (Feature 065), the whole album is loaded at once —
					// no page concept, no deep-link page search, no background prepend.
					if (this.isPhotoSoaActive) {
						await this.loadPhotosV3();
					} else {
						await this.loadPhotos(resolvedStart, false);
					}

					// When a specific photo is expected but was not found in the initial page,
					// search other pages sequentially (backward then forward).  This is run
					// concurrently with album loading so the album header appears quickly.
					// Not applicable to the SoA path — the whole album is already loaded, so a
					// requested photoId is either already present or genuinely doesn't exist.
					const photoFoundInInitialPage = photoId !== undefined && photosState.photos.some((p) => p.id === photoId);
					if (!this.isPhotoSoaActive && photoId !== undefined && !photoFoundInInitialPage) {
						loader.push(this._searchPhotoInPages(photoId, resolvedStart, requestedAlbumId));
					}

					await Promise.all(loader);

					// Fire off background loading of immediately preceding pages (prepend).
					// Only done when we are NOT searching (the sequential search already covers
					// those pages, and running both would load them twice) and NOT on the SoA
					// path (nothing to prepend — the whole album is already loaded).
					// Capped at the 5 most-recent previous pages to avoid issuing too many
					// concurrent requests when jumping to a high page number (e.g. page 50).
					// These are intentionally NOT awaited so the photo panel can render
					// while earlier pages stream in, without blocking albumStore.load().
					if (!this.isPhotoSoaActive && (photoId === undefined || photoFoundInInitialPage)) {
						const backgroundPagesLimit = 5;
						const firstBackgroundPage = Math.max(1, resolvedStart - backgroundPagesLimit);
						for (let p = resolvedStart - 1; p >= firstBackgroundPage; p--) {
							void this.loadPhotos(p, false, true);
						}
					}
				})
				.catch((error) => {
					if (this._loadingAlbumId !== requestedAlbumId) {
						return;
					}
					if (error.response && error.response.status === 401 && error.response.data.message === "Password required") {
						this.isPasswordProtected = true;
					} else if (error.response && error.response.status === 403 && error.response.data.message === "Password required") {
						this.isPasswordProtected = true;
					} else if (error.response && error.response.status === 401) {
						togglableState.is_login_open = true;
					} else {
						console.error(error);
					}
				})
				.finally(() => {
					if (this._loadingAlbumId === requestedAlbumId) {
						this._loadingAlbumId = undefined;
						this.isLoading = false;
					}
				});
		},
	},
	getters: {
		album(
			state,
		):
			| App.Http.Resources.Models.HeadAlbumResource
			| App.Http.Resources.Models.HeadSmartAlbumResource
			| App.Http.Resources.Models.HeadTagAlbumResource
			| App.Http.Resources.Models.HeadPersonAlbumResource
			| undefined {
			return state.modelAlbum || state.tagAlbum || state.personAlbum || state.smartAlbum;
		},
		coverId(state): string | undefined {
			return (state.modelAlbum || state.tagAlbum)?.cover_id ?? undefined;
		},
		tagOrModelAlbum(
			state,
		):
			| App.Http.Resources.Models.HeadAlbumResource
			| App.Http.Resources.Models.HeadTagAlbumResource
			| App.Http.Resources.Models.HeadPersonAlbumResource
			| undefined {
			return state.modelAlbum || state.tagAlbum || state.personAlbum;
		},
		rights(state): App.Http.Resources.Rights.AlbumRightsResource | undefined {
			return (state.modelAlbum || state.tagAlbum || state.personAlbum || state.smartAlbum)?.rights ?? undefined;
		},
		/**
		 * The album settings drawer opens when at least one of its sections is
		 * available (Feature 118, FR-118-06): an owner who may share but not edit
		 * still reaches visibility, sharing and transfer.
		 */
		hasAlbumSettings(): boolean {
			const rights = this.rights;
			return (
				rights?.can_edit === true ||
				rights?.can_transfer === true ||
				rights?.can_share_with_users === true ||
				rights?.can_move === true ||
				rights?.can_delete === true ||
				rights?.can_make_purchasable === true
			);
		},
		/**
		 * Whether photos can be deleted from the album shown (Feature 119,
		 * FR-119-09): a regular album or Unsorted, with the delete right.
		 * Other smart albums, tag albums and person albums hold no linked
		 * photo, so the server refuses such a delete.
		 */
		canDeletePhotos(state): boolean {
			if (state.tagAlbum !== undefined || state.personAlbum !== undefined) {
				return false;
			}
			if (state.smartAlbum !== undefined) {
				return state.smartAlbum.id === "unsorted" && state.smartAlbum.rights.can_delete;
			}
			return state.modelAlbum?.rights.can_delete ?? false;
		},
		isLoaded(): boolean {
			return this.config !== undefined && this.album !== undefined;
		},
		hasPagination(): boolean {
			return this.smartAlbum !== undefined;
		},
		// New pagination getters for photos
		hasMorePhotos(state): boolean {
			return state.photos_current_page < state.photos_last_page;
		},
		photosRemainingCount(state): number {
			return Math.max(0, state.photos_total - state.photos_current_page * state.photos_per_page);
		},
		// New pagination getters for albums
		hasMoreAlbums(state): boolean {
			return state.albums_current_page < state.albums_last_page;
		},
		albumsRemainingCount(state): number {
			return Math.max(0, state.albums_total - state.albums_current_page * state.albums_per_page);
		},
		// Check if new paginated endpoints are available (photos have pagination info)
		hasPhotosPagination(state): boolean {
			return state.photos_last_page > 0;
		},
		hasAlbumsPagination(state): boolean {
			return state.albums_last_page > 0;
		},
		// Whether the flag-on grid/list should
		// render sticky bucket headers, or fall back to a single flat
		// unbucketed section (either tier 1 genuinely reports
		// `bucketable: false`, the defensive count-mismatch fallback
		// kicked in, or there's only one bucket — a lone label carries no
		// information worth a header row — all collapse to the same flat
		// rendering path).
		bucketableV3(state): boolean {
			return (state.bucketsV3?.bucketable ?? false) && state.boundariesV3 !== null && state.boundariesV3.length > 1;
		},
		/** Mirrors `bucketableV3` above, for the photo grid (Feature 065). */
		photoBucketableV3(state): boolean {
			return (state.photoBucketsV3?.bucketable ?? false) && state.photoBoundariesV3 !== null && state.photoBoundariesV3.length > 1;
		},
		/**
		 * Centralized "is the SoA photo path active for this view" flag
		 * (resolved via Q-065-05, Option A) — read by the fetch dispatcher
		 * (`loadPhotosAuto()`), the render dispatcher
		 * (`PhotoThumbPanelVirtual.vue`), the on-demand `details` fetch
		 * (`loadPhotoDetails()`, gated at its call sites in `PhotoState.ts`
		 * and the edit dialogs), and drag-select (`getPhotoBoxesV3()`)
		 * instead of each independently re-deriving the same condition.
		 * `true` for a regular `Album`, a `TagAlbum`, a `PersonAlbum`, or a
		 * `BaseSmartAlbum` parent alike — the v3 photo-listing tier now
		 * covers all four album types — with no active tag/person *filter*
		 * (NG4 — filtering a regular album's photos by tag/person is a
		 * separate, unrelated feature still served by v2 only).
		 */
		isPhotoSoaActive(state): boolean {
			const lycheeStore = useLycheeStateStore();
			return (
				lycheeStore.is_struct_of_array_enabled &&
				(state.modelAlbum !== undefined ||
					state.tagAlbum !== undefined ||
					state.personAlbum !== undefined ||
					state.smartAlbum !== undefined) &&
				state.active_tag_filter === null &&
				state.active_person_filter === null
			);
		},
	},
});
