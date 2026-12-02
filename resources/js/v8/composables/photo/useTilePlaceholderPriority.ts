/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { watch } from "vue";
import { useRoute } from "vue-router";
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";
import { useUserStore } from "@/stores/UserState";
import { tileUrlSource } from "@/v8/composables/photo/tileUrlLoader";

/**
 * Tells the placeholder store which display range a virtual grid renders
 * (visible plus overscan, Feature 124, FR-124-06), so the windows the user is
 * looking at are asked first, and keeps the store's viewer in step with the
 * logged-in user. The route names the source, as for the tile URLs; a route
 * without one (search) reports nothing.
 */
export function useTilePlaceholderPriority(renderedRange: () => [number, number] | null): void {
	const store = useTilePlaceholdersStore();
	const userStore = useUserStore();
	const route = useRoute();

	watch(
		() => userStore.user?.id ?? null,
		(viewer) => store.setViewer(viewer),
		{ immediate: true },
	);
	watch(
		[() => tileUrlSource(route), () => renderedRange()?.join(",") ?? ""],
		([source]) => {
			const range = renderedRange();
			if (source !== undefined && range !== null) {
				store.prioritize(source, range[0], range[1]);
			}
		},
		{ immediate: true },
	);
}
