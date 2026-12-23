/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { defineStore } from "pinia";
import { shallowReactive } from "vue";
import LightroomService from "@/services/lightroom-service";
import { useUserStore } from "@/stores/UserState";

type LightroomEditResponse = App.Http.Resources.Lightroom.LightroomEditResponse;

/** What is known of one photo's Lightroom edit. */
export type LightroomEditEntry = { status: "loading" } | { status: "failed" } | { status: "loaded"; response: LightroomEditResponse };

/** How many edits are kept: past it, the oldest is forgotten. */
export const LIGHTROOM_EDITS_KEPT = 300;

/**
 * Feature 132, FR-132-13: the Lightroom edits the drawer asked for, kept per user, album and photo
 * for the page's lifetime, so coming back to a photo, or reaching one loaded ahead, shows its edit
 * at once. The user is part of the key: `can_export_preset` depends on them, and a login does not
 * reload the page.
 */
export const useLightroomEditsStore = defineStore("lightroom-edits-store", () => {
	const userStore = useUserStore();
	// Oldest first: a Map keeps insertion order, and `remember()` moves the entry it writes to the end.
	// Shallow: an entry is replaced, never changed.
	const entries = shallowReactive(new Map<string, LightroomEditEntry>());

	function keyOf(albumId: string, photoId: string): string {
		return `${userStore.user?.id ?? "guest"}/${albumId}/${photoId}`;
	}

	function remember(key: string, entry: LightroomEditEntry): void {
		entries.delete(key);
		entries.set(key, entry);
		while (entries.size > LIGHTROOM_EDITS_KEPT) {
			entries.delete(entries.keys().next().value as string);
		}
	}

	// A reply is kept under the key it was asked for, even when the user has moved on meanwhile.
	// `silent` for an edit loaded ahead: the user did not ask to see its failure.
	function request(key: string, albumId: string, photoId: string, silent: boolean): void {
		remember(key, { status: "loading" });
		LightroomService.get(albumId, photoId, silent)
			.then((response) => remember(key, { status: "loaded", response: response.data }))
			.catch(() => remember(key, { status: "failed" }));
	}

	function get(albumId: string, photoId: string): LightroomEditEntry | undefined {
		return entries.get(keyOf(albumId, photoId));
	}

	/** Asks the server for the edit of the photo shown, unless it is loading or loaded: a failed one is asked again. */
	function load(albumId: string, photoId: string): void {
		const status = get(albumId, photoId)?.status;
		if (status !== "loading" && status !== "loaded") {
			request(keyOf(albumId, photoId), albumId, photoId, false);
		}
	}

	/** Loads ahead the edits of `photoIds` never asked for: a failed one waits until its photo is shown. */
	function prefetch(albumId: string, photoIds: string[]): void {
		for (const photoId of photoIds) {
			if (get(albumId, photoId) === undefined) {
				request(keyOf(albumId, photoId), albumId, photoId, true);
			}
		}
	}

	return { entries, get, load, prefetch };
});
