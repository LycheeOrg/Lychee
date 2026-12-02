/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { defineStore } from "pinia";
import PhotoChildrenV3Service from "@/services/photo-children-v3-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { orderWindows, windowScope, type PlaceholderWindow } from "@/v8/utils/placeholderWindows";

export type TilePlaceholdersStore = ReturnType<typeof useTilePlaceholdersStore>;

/**
 * Tile placeholders (Feature 124, ADR-124-01), keyed by photo id.
 *
 * A placeholder is the same for a photo in every album, on the timeline and
 * for every viewer, so entries live for the page's lifetime and are never
 * cleared (Q-124-09). The store walks one source (an album id or `timeline`)
 * at a time through its windows ({@see PlaceholderWindow}), one request in
 * flight, and remembers the windows each source has completed so coming back
 * costs nothing. Starting another source replaces the queue: the old walk
 * stops, its answer in flight is still stored.
 */
export const useTilePlaceholdersStore = defineStore("tile-placeholders-store", {
	state: () => ({
		/** Raw base64 by photo id; the `data:` prefix is added by `placeholderOf()` (NFR-124-04). */
		placeholders: new Map<string, string>(),
		/** Source being walked, `undefined` when none. */
		source: undefined as string | undefined,
		/** Windows of `source` still to ask, in walk order. */
		queue: [] as PlaceholderWindow[],
		/** Keys of the windows each source has completed for the current viewer. */
		completed: new Map<string, Set<string>>(),
		/** `source|key` of the request in flight, `undefined` when idle. */
		inFlight: undefined as string | undefined,
		/** Last display range a grid reported, so a walk starting after the first render still begins at the viewport. */
		focus: undefined as { source: string; first: number; last: number } | undefined,
		/** Id of the logged-in user, `null` for a guest. */
		viewer: null as number | null,
		/** Bumped by every viewer change: answers asked by a previous viewer do not complete windows. */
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
		 * Walks `windows` of `source`, the ones overlapping the display range
		 * the grid last reported for `source` first, or `[first, last]` when
		 * it reported none yet (FR-124-05 … 07). Completed windows and the
		 * window in flight are skipped. Nothing happens when the setting is
		 * off (FR-124-08).
		 */
		async start(source: string, windows: PlaceholderWindow[], first: number = 0, last: number = 0): Promise<void> {
			const lycheeStore = useLycheeStateStore();
			await lycheeStore.load();
			if (!lycheeStore.is_low_quality_image_placeholder_enabled) {
				return;
			}

			const done = this.completed.get(source);
			const todo = windows.filter((w) => done?.has(w.key) !== true && this.inFlight !== `${source}|${w.key}`);
			const focus = this.focus?.source === source ? this.focus : { first, last };
			this.source = source;
			this.queue = orderWindows(todo, focus.first, focus.last);
			void this.pump();
		},

		/** Reorders the queue of `source` around the display range `[first, last]`; the request in flight goes on. */
		prioritize(source: string, first: number, last: number): void {
			this.focus = { source, first, last };
			if (source !== this.source) {
				return;
			}
			this.queue = orderWindows(this.queue, first, last);
		},

		/** Ends the walk of `source`, e.g. when its page is left. */
		stop(source: string): void {
			if (source !== this.source) {
				return;
			}
			this.source = undefined;
			this.queue = [];
		},

		/** Forgets the completed windows of `source`, so its next walk asks them again (after an upload, move or delete). */
		forget(source: string): void {
			this.completed.delete(source);
		},

		/** A new viewer may see other photos: completed windows are forgotten, placeholders kept. */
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
			const window = this.queue[0];
			if (this.inFlight !== undefined || source === undefined || window === undefined) {
				return;
			}
			this.queue = this.queue.slice(1);
			this.inFlight = `${source}|${window.key}`;
			const epoch = this.viewerEpoch;

			try {
				const response = await PhotoChildrenV3Service.getPlaceholders(source, windowScope(window));
				this.settle(source, window, response.data, epoch);
			} catch (error) {
				console.error(error);
			} finally {
				this.inFlight = undefined;
			}
			void this.pump();
		},

		settle(source: string, window: PlaceholderWindow, data: App.Http.Resources.V3.PhotoPlaceholderResource, epoch: number): void {
			data.ids.forEach((id, i) => this.placeholders.set(id, data.placeholders[i]));
			if (epoch !== this.viewerEpoch) {
				return;
			}
			const done = this.completed.get(source) ?? new Set<string>();
			done.add(window.key);
			this.completed.set(source, done);
		},
	},
});
