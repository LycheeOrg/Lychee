import { defineStore } from "pinia";
import { toRaw } from "vue";
import { type SplitData, useSplitter } from "@/composables/album/splitter";
const { spliter, merge } = useSplitter();

export type PhotosStore = ReturnType<typeof usePhotosStore>;

export type PhotoRatingFilter = null | 1 | 2 | 3 | 4 | 5 | "highlighted";

/** A colour toggle of the filter bar; `none` matches unlabelled photos (Feature 129, FR-129-11). */
export type ColourFilter = App.Enum.ColourLabel | "none";

/** The cull choice of the filter bar (Feature 129, FR-129-11). */
export type CullFilter = "picked" | "rejected" | "unflagged";

type Photo = App.Http.Resources.Models.PhotoResource;

/** Colour group: any active colour matches (OR), none active matches all. */
function matchesColour(photo: Photo, colours: ColourFilter[]): boolean {
	return colours.length === 0 || colours.includes(photo.colour_label ?? "none");
}

/** Cull group: the chosen status, `unflagged` for none. */
function matchesCull(photo: Photo, cull: CullFilter | null): boolean {
	if (cull === null) {
		return true;
	}
	return (photo.cull_status ?? "unflagged") === cull;
}

/**
 * Feature 129, FR-129-18: in an album hiding rejects from everyone, a curator
 * sees them only with "Show rejected" on or the Rejected cull choice.
 */
function passesRejectRule(photo: Photo, hidesRejected: boolean, showRejected: boolean, cull: CullFilter | null): boolean {
	return !hidesRejected || showRejected || cull === "rejected" || photo.cull_status !== "rejected";
}

export const usePhotosStore = defineStore("photos-store", {
	state: () => ({
		photos: [] as App.Http.Resources.Models.PhotoResource[],
		photosTimeline: undefined as SplitData<App.Http.Resources.Models.PhotoResource>[] | undefined,
		/**
		 * Which v3 store last wrote `photos` (Feature 069).
		 *
		 * Album and Timeline tiles are recognisable from their own contents
		 * (`album_id`), but a search tile carries a *real* album id (FR-069-04)
		 * and is indistinguishable from an album-browsing tile. Leaving the
		 * search store to recognise its own tiles by id is not enough either:
		 * `SearchState` is only cleared on an explicit clear, so after
		 * navigating from a search into an album the search tiles are still
		 * there, and a photo present in both would route its tier-3 details
		 * fetch to the search loader — which merges into the search tiles and
		 * leaves the album tile unresolved. Ownership of the array is the only
		 * unambiguous signal, so it is recorded rather than inferred.
		 */
		sourceV3: undefined as "search" | undefined,
		photoRatingFilter: null as PhotoRatingFilter,
		/** Feature 129, FR-129-11: active colour toggles, OR'ed. */
		colourFilter: [] as ColourFilter[],
		/** Feature 129, FR-129-11: the cull choice, or none. */
		cullFilter: null as CullFilter | null,
		/**
		 * Feature 129, FR-129-18: the album shown hides rejects from everyone.
		 * Set only by the album loader (`setPhotos`), so search, tags and the
		 * timeline never hide anything.
		 */
		hidesRejected: false,
		/** Feature 129, FR-129-18: the "Show rejected" toggle, off on every album load. */
		showRejected: false,
		/**
		 * Maps each loaded photo ID to the page number it was loaded from.
		 * Used by photoRoute() to include ?page=N in photo URLs so direct links
		 * open the correct page of a paginated album.
		 */
		photoPageMap: {} as Record<string, number>,
	}),
	actions: {
		reset() {
			this.photos = [];
			this.photosTimeline = undefined;
			this.photoRatingFilter = null;
			this.colourFilter = [];
			this.cullFilter = null;
			this.hidesRejected = false;
			this.showRejected = false;
			this.photoPageMap = {};
			this.sourceV3 = undefined;
		},
		setPhotoRatingFilter(rating: PhotoRatingFilter) {
			this.photoRatingFilter = rating;
			this.relinkNeighbours();
		},
		toggleColourFilter(colour: ColourFilter) {
			this.colourFilter = this.colourFilter.includes(colour) ? this.colourFilter.filter((c) => c !== colour) : [...this.colourFilter, colour];
			this.relinkNeighbours();
		},
		setCullFilter(cull: CullFilter | null) {
			this.cullFilter = cull;
			this.relinkNeighbours();
		},
		/** The album's effective setting changed in the edit drawer (FR-129-18). */
		setHidesRejected(hides: boolean) {
			this.hidesRejected = hides;
			this.relinkNeighbours();
		},
		setShowRejected(show: boolean) {
			this.showRejected = show;
			this.relinkNeighbours();
		},
		/**
		 * Feature 129, FR-129-18: links every photo to the nearest photo the
		 * grid shows on each side, so the photo view skips what the grid hides
		 * and a hidden photo opened anyway leads back into the shown ones.
		 * Without a filter it links over the whole array, as
		 * `rebuildNavigationLinks()` does. Call it after a culling value or a
		 * rating changes in place.
		 */
		relinkNeighbours() {
			if (!this.isFilterActive) {
				this.rebuildNavigationLinks();
				return;
			}
			const shown = new Set(this.filteredPhotos.map((p) => p.id));
			let previous: string | null = null;
			for (const photo of this.photos) {
				photo.previous_photo_id = previous;
				previous = shown.has(photo.id) ? photo.id : previous;
			}
			let next: string | null = null;
			for (let i = this.photos.length - 1; i >= 0; i--) {
				this.photos[i].next_photo_id = next;
				next = shown.has(this.photos[i].id) ? this.photos[i].id : next;
			}
		},
		/**
		 * Recompute the `iter` offset on every SplitData chunk so that
		 * `chunk.iter + localIndex` always equals the item's index in the
		 * merged flat `photos` array.  Must be called after any mutation of
		 * `photosTimeline` (append, prepend, or per-group data change).
		 */
		rebuildIterOffsets() {
			if (!this.photosTimeline) return;
			let offset = 0;
			for (const group of this.photosTimeline) {
				group.iter = offset;
				offset += group.data.length;
			}
		},
		/**
		 * Rebuild navigation links for all photos based on their current order.
		 * This ensures next_photo_id and previous_photo_id are always correct,
		 * especially after timeline merge operations that reorder photos.
		 */
		rebuildNavigationLinks() {
			for (let i = 0; i < this.photos.length; i++) {
				const currentPhoto = this.photos[i];
				const previousPhoto = i > 0 ? this.photos[i - 1] : null;
				const nextPhoto = i < this.photos.length - 1 ? this.photos[i + 1] : null;

				currentPhoto.previous_photo_id = previousPhoto?.id ?? null;
				currentPhoto.next_photo_id = nextPhoto?.id ?? null;
			}
		},
		/**
		 * Record the page number for a batch of photos in photoPageMap, as one
		 * new map rather than one reactive write per photo (FR-103-03).
		 */
		recordPhotoPages(photos: App.Http.Resources.Models.PhotoResource[], page: number) {
			const pages: Record<string, number> = { ...toRaw(this.photoPageMap) };
			photos.forEach((p) => {
				pages[p.id] = page;
			});
			this.photoPageMap = pages;
		},
		/**
		 * `hidesRejected`: the album's effective setting is
		 * `hidden_from_everyone` (Feature 129, FR-129-18); only the album
		 * loader passes it.
		 */
		setPhotos(photos: App.Http.Resources.Models.PhotoResource[], isTimeline: boolean, page: number = 1, hidesRejected: boolean = false) {
			// Every non-search writer of `photos` goes through here, so this is
			// where search's ownership of the array ends.
			this.sourceV3 = undefined;
			this.hidesRejected = hidesRejected;
			if (isTimeline) {
				this.photosTimeline = spliter(
					photos,
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.time_date ?? "",
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.format ?? "Others",
				);
				this.photos = merge(this.photosTimeline);
				// Rebuild navigation links after timeline merge since photos were reordered
				this.rebuildNavigationLinks();
			} else {
				// We are not using the timeline, so we can just use the photos as is.
				this.photos = photos;
				this.photosTimeline = undefined;
			}
			this.recordPhotoPages(photos, page);
			if (this.isFilterActive) {
				this.relinkNeighbours();
			}
		},
		/**
		 * Append new photos to the existing collection.
		 * Handles both timeline and non-timeline modes.
		 *
		 * Critical: Fixes navigation links (next_photo_id/previous_photo_id) between
		 * the last photo of the existing collection and the first photo of the new batch.
		 * Without this fix, navigating between photos would break at page boundaries.
		 */
		appendPhotos(photos: App.Http.Resources.Models.PhotoResource[], isTimeline: boolean, page: number = 1) {
			if (isTimeline) {
				// Append new photos to timeline and re-merge
				const newTimelinePhotos = spliter(
					photos,
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.time_date ?? "",
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.format ?? "Others",
				);
				// Merge existing timeline with new timeline data
				if (this.photosTimeline) {
					// Append new timeline groups or merge into existing ones
					for (const newGroup of newTimelinePhotos) {
						const existingGroup = this.photosTimeline.find((g) => g.header === newGroup.header);
						if (existingGroup) {
							existingGroup.data = [...existingGroup.data, ...newGroup.data];
						} else {
							this.photosTimeline.push(newGroup);
						}
					}
				} else {
					this.photosTimeline = newTimelinePhotos;
				}
				this.photos = merge(this.photosTimeline);
				// Rebuild iter offsets after merging so verifyOrder() stays consistent
				this.rebuildIterOffsets();
				// Rebuild all navigation links after timeline merge since photos were reordered
				this.rebuildNavigationLinks();
			} else {
				// Remember where the old photos end so we can fix the boundary link
				const oldPhotoCount = this.photos.length;
				// Simply append photos to the existing array
				this.photos = [...this.photos, ...photos];

				// Fix navigation links at the boundary between old and new photos
				if (oldPhotoCount > 0 && oldPhotoCount < this.photos.length) {
					const lastOldPhoto = this.photos[oldPhotoCount - 1];
					const firstNewPhoto = this.photos[oldPhotoCount];

					// Connect the last old photo to the first new photo
					lastOldPhoto.next_photo_id = firstNewPhoto.id;
					// Connect the first new photo back to the last old photo
					firstNewPhoto.previous_photo_id = lastOldPhoto.id;
				}
			}
			this.recordPhotoPages(photos, page);
			if (this.isFilterActive) {
				this.relinkNeighbours();
			}
		},
		/**
		 * Prepend new photos to the beginning of the existing collection.
		 * Used when loading previous pages in background after jumping directly to a later page.
		 * Handles both timeline and non-timeline modes.
		 *
		 * Critical: Fixes navigation links (next_photo_id/previous_photo_id) between
		 * the last prepended photo and the first existing photo.
		 */
		prependPhotos(photos: App.Http.Resources.Models.PhotoResource[], isTimeline: boolean, page: number) {
			if (isTimeline) {
				const newTimelinePhotos = spliter(
					photos,
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.time_date ?? "",
					(p: App.Http.Resources.Models.PhotoResource) => p.timeline?.format ?? "Others",
				);
				// Prepend new timeline groups or merge into existing ones
				if (this.photosTimeline) {
					// Collect non-matching groups so they can be spliced in one operation.
					// Individual unshift() calls would reverse their relative order, so we
					// accumulate them first and prepend as a single batch.
					const prependGroups: SplitData<App.Http.Resources.Models.PhotoResource>[] = [];
					for (const newGroup of newTimelinePhotos) {
						const existingGroup = this.photosTimeline.find((g) => g.header === newGroup.header);
						if (existingGroup) {
							existingGroup.data = [...newGroup.data, ...existingGroup.data];
						} else {
							prependGroups.push(newGroup);
						}
					}
					if (prependGroups.length > 0) {
						this.photosTimeline.splice(0, 0, ...prependGroups);
					}
				} else {
					this.photosTimeline = newTimelinePhotos;
				}
				this.photos = merge(this.photosTimeline);
				// Rebuild iter offsets after merging so verifyOrder() stays consistent
				this.rebuildIterOffsets();
				// Rebuild all navigation links after timeline merge since photos were reordered
				this.rebuildNavigationLinks();
			} else {
				const oldPhotoCount = this.photos.length;
				// Prepend photos to the beginning of the array
				this.photos = [...photos, ...this.photos];

				// Fix navigation links within the prepended batch
				for (let i = 0; i < photos.length - 1; i++) {
					this.photos[i].next_photo_id = this.photos[i + 1].id;
					this.photos[i + 1].previous_photo_id = this.photos[i].id;
				}
				// Fix navigation links at the boundary between prepended and existing photos.
				// (Timeline mode uses rebuildNavigationLinks() for a full rebuild instead.)
				if (photos.length > 0 && oldPhotoCount > 0) {
					const lastPrependedPhoto = this.photos[photos.length - 1];
					const firstExistingPhoto = this.photos[photos.length];

					// Connect the last prepended photo to the first existing photo
					lastPrependedPhoto.next_photo_id = firstExistingPhoto.id;
					// Connect the first existing photo back to the last prepended photo
					firstExistingPhoto.previous_photo_id = lastPrependedPhoto.id;
				}
				if (photos.length > 0) {
					this.photos[0].previous_photo_id = null;
				}
			}
			this.recordPhotoPages(photos, page);
			if (this.isFilterActive) {
				this.relinkNeighbours();
			}
		},
	},
	getters: {
		/**
		 * Feature 129: the photo passes the colour, cull and show-rejected
		 * rules, the groups the ⚑ count and the rating filter sit on.
		 */
		passesCulling(): (photo: Photo) => boolean {
			const colours = this.colourFilter;
			const cull = this.cullFilter;
			const hidesRejected = this.hidesRejected;
			const showRejected = this.showRejected;
			return (photo) => matchesColour(photo, colours) && matchesCull(photo, cull) && passesRejectRule(photo, hidesRejected, showRejected, cull);
		},
		/** The rating or highlighted filter, unchanged from before Feature 129. */
		passesRating(): (photo: Photo) => boolean {
			const filter = this.photoRatingFilter;
			if (filter === null) {
				return () => true;
			}
			if (filter === "highlighted") {
				return (photo) => photo.is_highlighted;
			}
			// No rated and no highlighted photo: the stale star filter is ignored.
			if (!this.hasRatedPhotos && !this.photos.some((p) => p.is_highlighted)) {
				return () => true;
			}
			return (photo) => photo.rating !== null && photo.rating.rating_user >= filter;
		},
		/** Feature 129, FR-129-18: the ⚑ count follows what the grid shows. */
		highlightedPhotosCount(): number {
			const passes = this.passesCulling;
			return this.photos.filter((p) => p.is_highlighted && passes(p)).length;
		},
		/**
		 * Check if any photo in the collection has a user rating.
		 * Used to determine whether to show the rating filter UI.
		 */
		hasRatedPhotos(): boolean {
			return this.photos.some((p) => p.rating !== null && p.rating.rating_user > 0);
		},
		/**
		 * Feature 129, FR-129-11: a photo carries a colour label or a cull
		 * status (only curators receive them), or a culling filter is set, so
		 * the filter bar offers the colour and cull groups.
		 */
		hasCullingValues(): boolean {
			return (
				this.colourFilter.length > 0 ||
				this.cullFilter !== null ||
				this.photos.some((p) => (p.colour_label ?? null) !== null || (p.cull_status ?? null) !== null)
			);
		},
		/** Feature 129, FR-129-18: the "Show rejected" toggle has something to show. */
		hasRejectedPhotos(): boolean {
			return this.photos.some((p) => p.cull_status === "rejected");
		},
		/**
		 * Some photos of the array may be left out of the grid: a rating,
		 * colour or cull filter is set, or rejects are hidden (Feature 129).
		 * The grid then recomputes bucket counts over `filteredPhotos`.
		 */
		isFilterActive(): boolean {
			return (
				this.photoRatingFilter !== null ||
				this.colourFilter.length > 0 ||
				this.cullFilter !== null ||
				(this.hidesRejected && !this.showRejected && this.hasRejectedPhotos)
			);
		},
		/**
		 * The photos the grid shows: colour group AND cull group AND the
		 * rating/highlighted filter, without the rejects an album hides from
		 * everyone (Feature 129, FR-129-11, FR-129-18). Empty when nothing
		 * matches.
		 */
		filteredPhotos(): Photo[] {
			if (!this.isFilterActive) {
				return this.photos;
			}
			const culling = this.passesCulling;
			const rating = this.passesRating;
			return this.photos.filter((p) => culling(p) && rating(p));
		},
		/**
		 * Get filtered timeline data with the same rules as `filteredPhotos`;
		 * emptied groups are dropped. Returns undefined if no timeline data exists.
		 */
		filteredPhotosTimeline(): SplitData<Photo>[] | undefined {
			if (this.photosTimeline === undefined) {
				return undefined;
			}
			if (!this.isFilterActive) {
				return this.photosTimeline;
			}
			const culling = this.passesCulling;
			const rating = this.passesRating;
			return this.photosTimeline
				.map((group) => ({
					...group,
					data: group.data.filter((p) => culling(p) && rating(p)),
				}))
				.filter((group) => group.data.length > 0);
		},
	},
});
