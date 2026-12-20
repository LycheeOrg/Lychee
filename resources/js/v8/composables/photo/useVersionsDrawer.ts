/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed, onUnmounted, toValue, watch, type MaybeRefOrGetter } from "vue";
import { storeToRefs } from "pinia";
import { breakpointsTailwind, useBreakpoints, useMediaQuery } from "@vueuse/core";
import { usePhotoVersionsStore, type VersionsDrawerPlacement } from "@/stores/PhotoVersionsState";
import { useTogglablesStateStore } from "@/stores/ModalsState";

/**
 * Feature 134 (FR-134-18): the versions of the photo open in the photo view.
 * Asks the list of each photo opened by a user who may read it (Q-134-15 A:
 * the server decides, a refusal is no versions), keeps one drawer at a time on
 * the end side (details, Lightroom, versions), and places the versions drawer
 * below the photo on a screen taller than wide and narrower than `lg`, beside
 * it otherwise (Q-134-17 A). Everything is forgotten when the view closes.
 */
export function useVersionsDrawer(photoId: MaybeRefOrGetter<string | undefined>, canList: MaybeRefOrGetter<boolean>) {
	const versionsStore = usePhotoVersionsStore();
	const { is_open } = storeToRefs(versionsStore);
	const { are_details_open, is_lightroom_open } = storeToRefs(useTogglablesStateStore());

	function syncList(id: string | undefined, can: boolean) {
		if (id === undefined || !can) {
			versionsStore.reset();
			return;
		}
		versionsStore.load(id);
	}

	watch([() => toValue(photoId), () => toValue(canList)], ([id, can]) => syncList(id, can), { immediate: true });

	watch(is_open, (open) => {
		if (open) {
			are_details_open.value = false;
			is_lightroom_open.value = false;
		}
	});
	watch([are_details_open, is_lightroom_open], ([details, lightroom]) => {
		if (details || lightroom) {
			versionsStore.closeVersions();
		}
	});

	const isNarrow = useBreakpoints(breakpointsTailwind).smaller("lg");
	const isPortrait = useMediaQuery("(orientation: portrait)");
	const placement = computed<VersionsDrawerPlacement>(() => (isNarrow.value && isPortrait.value ? "bottom" : "side"));
	const isShown = computed(() => is_open.value && versionsStore.hasVersionsEntry(toValue(photoId)));

	onUnmounted(() => versionsStore.reset());

	return { placement, isShown };
}
