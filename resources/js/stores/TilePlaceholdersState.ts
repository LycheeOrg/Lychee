/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { defineStore } from "pinia";
import PhotoChildrenV3Service from "@/services/photo-children-v3-service";
import { useLycheeStateStore } from "@/stores/LycheeState";

export type TilePlaceholdersStore = ReturnType<typeof useTilePlaceholdersStore>;

/** Photos covered by one `Photos/placeholders` request at most (FR-124-06, NFR-124-03). */
const PLACEHOLDER_SLICE_SIZE = 1000;

/**
 * Tile placeholders (Feature 124, ADR-124-01), keyed by photo id.
 *
 * A placeholder is the same for a photo in every album, on the timeline and
 * for every viewer, so entries live for the page's lifetime and are never
 * cleared (Q-124-09). The store walks one source (an album id or `timeline`)
 * at a time through `offset`/`limit` slices of its photos, top-to-bottom,
 * one request in flight, and remembers the slices each source has completed
 * (by offset) so coming back costs nothing.
 *
 * A page claims the walk for its source as it starts loading (`claim()`), and
 * starts it once its photo count is known (`start()`). Claiming another
 * source stops the old walk (its answer in flight is still stored); leaving
 * the page (`stop()`) withdraws the claim. A `start()` whose source no longer
 * holds the claim is dropped, so a load that answers after its page has gone
 * never takes over the walk (S-124-23).
 */
export const useTilePlaceholdersStore = defineStore("tile-placeholders-store", {
	state: () => ({
		/** Raw base64 by photo id; the `data:` prefix is added by `placeholderOf()` (NFR-124-04). */
		placeholders: new Map<string, string>(),
		/** Source holding the walk (claimed by its page), `undefined` when none. */
		source: undefined as string | undefined,
		/** Offsets of the slices of `source` still to ask, in walk order. */
		queue: [] as number[],
		/** Offsets of the slices each source has completed for the current viewer. */
		completed: new Map<string, Set<number>>(),
		/** `source|offset` of the request in flight, `undefined` when idle. */
		inFlight: undefined as string | undefined,
		/** Id of the logged-in user, `null` for a guest. */
		viewer: null as number | null,
		/** Bumped by every viewer change: answers asked by a previous viewer do not complete slices. */
		viewerEpoch: 0,
	}),
	getters: {
		/** `data:` URL of the photo's placeholder, `undefined` while unknown. */
		placeholderOf(state): (photoId: string) => string | undefined {
			return (photoId) => {
				const base64 = state.placeholders.get(photoId);
				return base64 === undefined ? undefined : `data:image/webp;base64,${base64}`;
			};
		},
	},
	actions: {
		/**
		 * Hands the walk to `source` as its page starts loading, before its
		 * photo count is known; the walk of another source stops. Claiming
		 * the source that already holds the walk (a reload) keeps its walk.
		 */
		claim(source: string): void {
			if (source === this.source) {
				return;
			}
			this.source = source;
			this.queue = [];
		},

		/**
		 * Walks the `total` photos of `source` in slices, top-to-bottom
		 * (FR-124-05 … 07). Completed slices and the slice in flight are
		 * skipped. Nothing happens when the setting is off (FR-124-08), or
		 * when `source` no longer holds the walk: its page has left or
		 * another page has claimed it since (S-124-23).
		 */
		async start(source: string, total: number): Promise<void> {
			const lycheeStore = useLycheeStateStore();
			await lycheeStore.load();
			if (source !== this.source || !lycheeStore.is_low_quality_image_placeholder_enabled) {
				return;
			}

			const done = this.completed.get(source);
			const offsets: number[] = [];
			for (let offset = 0; offset < total; offset += PLACEHOLDER_SLICE_SIZE) {
				if (done?.has(offset) !== true && this.inFlight !== `${source}|${offset}`) {
					offsets.push(offset);
				}
			}
			this.queue = offsets;
			void this.pump();
		},

		/** Ends the walk of `source` and withdraws its claim, e.g. when its page is left. */
		stop(source: string): void {
			if (source !== this.source) {
				return;
			}
			this.source = undefined;
			this.queue = [];
		},

		/** Forgets the completed slices of `source`, so its next walk asks them again (after an upload, move or delete). */
		forget(source: string): void {
			this.completed.delete(source);
		},

		/** A new viewer may see other photos: completed slices are forgotten, placeholders kept. */
		setViewer(viewer: number | null): void {
			if (viewer === this.viewer) {
				return;
			}
			this.viewer = viewer;
			this.viewerEpoch++;
			this.completed.clear();
		},

		async pump(): Promise<void> {
			const source = this.source;
			const offset = this.queue[0];
			if (this.inFlight !== undefined || source === undefined || offset === undefined) {
				return;
			}
			this.queue = this.queue.slice(1);
			this.inFlight = `${source}|${offset}`;
			const epoch = this.viewerEpoch;

			try {
				const response = await PhotoChildrenV3Service.getPlaceholders(source, { offset, limit: PLACEHOLDER_SLICE_SIZE });
				this.settle(source, offset, response.data, epoch);
			} catch (error) {
				console.error(error);
			} finally {
				this.inFlight = undefined;
			}
			void this.pump();
		},

		settle(source: string, offset: number, data: App.Http.Resources.V3.PhotoPlaceholderResource, epoch: number): void {
			data.ids.forEach((id, i) => this.placeholders.set(id, data.placeholders[i]));
			if (epoch !== this.viewerEpoch) {
				return;
			}
			const done = this.completed.get(source) ?? new Set<number>();
			done.add(offset);
			this.completed.set(source, done);
		},
	},
});
