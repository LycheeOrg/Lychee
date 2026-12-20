/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed, ref, watch, type Ref } from "vue";

/**
 * The album the Apply Renamer dialog works in (its photos, or its sub-albums).
 *
 * From a sub-album's context menu it is that sub-album, otherwise the album shown
 * (hero button, Spotlight, photo selection). Closing the dialog goes back to the album shown.
 */
export function useRenamerAlbum(shownAlbumId: () => string | undefined, isOpen: Ref<boolean>) {
	const contextAlbumId = ref<string | undefined>(undefined);

	watch(isOpen, (open) => {
		if (!open) {
			contextAlbumId.value = undefined;
		}
	});

	const renamerAlbumId = computed(() => contextAlbumId.value ?? shownAlbumId());

	function openForAlbum(album_id: string | undefined, open: () => void): void {
		contextAlbumId.value = album_id;
		open();
	}

	return { renamerAlbumId, openForAlbum };
}
