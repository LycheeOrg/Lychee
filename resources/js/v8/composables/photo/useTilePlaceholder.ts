/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed, ref, watch } from "vue";
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";

/**
 * Blurred placeholder of a photo tile (Feature 124, FR-124-09): shown under
 * the tile's `Thumb` from the moment the placeholder store knows it until the
 * image has loaded or given up (`settle()`, bound to `Thumb`'s `loaded` and
 * `failed`).
 */
export function useTilePlaceholder(photoId: () => string) {
	const store = useTilePlaceholdersStore();
	const settled = ref(false);

	// A tile reused for another photo starts over.
	watch(photoId, () => {
		settled.value = false;
	});

	const placeholderSrc = computed(() => store.placeholderOf(photoId()));
	const hasPlaceholder = computed(() => placeholderSrc.value !== undefined);
	const isPlaceholderVisible = computed(() => hasPlaceholder.value && !settled.value);

	function settle(): void {
		settled.value = true;
	}

	return { placeholderSrc, hasPlaceholder, isPlaceholderVisible, settle };
}
