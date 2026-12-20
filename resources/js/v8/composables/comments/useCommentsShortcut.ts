/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import type { ShortcutsConfig } from "@nuxt/ui/composables/defineShortcuts";
import { useAlbumStore } from "@/stores/AlbumState";
import { useTogglablesStateStore } from "@/stores/ModalsState";

/**
 * Feature 133 (D11): `c` opens and closes the comments in the album view and
 * the photo view, which share one open state (D7), wherever the reader may
 * read them. The view adds it to its own panel keys: a second
 * `definePanelShortcuts` would register the photo keys twice. Like the other
 * panel keys, it waits while a box is typed in or a modal is open.
 */
export function useCommentsShortcut(): ShortcutsConfig {
	const albumStore = useAlbumStore();
	const togglableStore = useTogglablesStateStore();

	return {
		c: () => albumStore.rights?.can_read_comments === true && togglableStore.toggleComments(),
	};
}
