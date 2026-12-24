/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed, ref, watch, type Ref } from "vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { useUserStore } from "@/stores/UserState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import C2paService from "@/services/c2pa-service";
import { c2paIsShown, type C2paVerdict } from "@/v8/utils/c2pa";

/**
 * Feature 138, FR-138-13, FR-138-14: the Content Credentials of the open
 * photo, for the header badge and the details drawer.
 *
 * `isShown` tells whether the viewer may see them and the photo carries
 * any; the verdict is fetched only then, and only while `isActive` (the
 * drawer loads when it opens). The service caches per album and photo, so
 * the badge and the drawer share one request.
 */
export function useC2pa(isActive: Ref<boolean> = ref(true)) {
	const albumStore = useAlbumStore();
	const photoStore = usePhotoStore();
	const userStore = useUserStore();
	const lycheeStore = useLycheeStateStore();

	const isShown = computed(() =>
		c2paIsShown({
			// Without an album (timeline, search) there are no album rights: admins need none (FR-138-09).
			canSeeC2pa: albumStore.rights?.can_see_c2pa ?? userStore.isAdmin,
			isOwnerlessAlbum: albumStore.smartAlbum !== undefined,
			visibility: lycheeStore.c2pa_visibility,
			isAdmin: userStore.isAdmin,
			photoOwnerId: photoStore.photo?.owner_id,
			albumOwnerId: albumStore.modelAlbum?.owner_id,
			userId: userStore.user?.id,
			hasC2pa: photoStore.photo?.has_c2pa ?? false,
		}),
	);

	/**
	 * The album the credentials are read through: the one the photo was
	 * listed in. That is the open album, except in a search, which gives
	 * each photo an album that holds it and that the viewer may open. For
	 * admins the server ignores it.
	 */
	const requestAlbumId = computed(() => photoStore.photo?.album_id ?? albumStore.albumId ?? "unsorted");

	const verdict = ref<C2paVerdict | null>(null);
	const isLoading = ref(false);
	const hasFailed = ref(false);

	// Each load is numbered: a reply to an older one (the user moved to
	// another photo or album) changes nothing, error and loading state included.
	let latestLoad = 0;

	function load() {
		const thisLoad = ++latestLoad;
		const isLatest = () => thisLoad === latestLoad;
		verdict.value = null;
		isLoading.value = false;
		hasFailed.value = false;

		const albumId = requestAlbumId.value;
		const photoId = photoStore.photo?.id;
		if (!isShown.value || !isActive.value || albumId === undefined || photoId === undefined) {
			return;
		}

		isLoading.value = true;
		C2paService.get(albumId, photoId)
			.then((response) => isLatest() && (verdict.value = response.data.verdict))
			.catch(() => isLatest() && (hasFailed.value = true))
			.finally(() => isLatest() && (isLoading.value = false));
	}

	watch([isShown, isActive, () => photoStore.photo?.id, requestAlbumId], load, { immediate: true });

	return { isShown, verdict, isLoading, hasFailed };
}
