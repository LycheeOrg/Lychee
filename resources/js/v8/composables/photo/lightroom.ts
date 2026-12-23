/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed } from "vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { useUserStore } from "@/stores/UserState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { lightroomControls } from "@/v8/utils/lightroomEdit";

/**
 * Feature 132, FR-132-13 (Q-132-09): whether the open photo's Lightroom
 * drawer may be toggled (`d`) and whether the dock shows its button.
 */
export function useLightroomControls() {
	const albumStore = useAlbumStore();
	const photoStore = usePhotoStore();
	const userStore = useUserStore();
	const togglableStore = useTogglablesStateStore();
	const lycheeStore = useLycheeStateStore();

	function controlsOf(photo: App.Http.Resources.Models.PhotoResource | undefined) {
		return lightroomControls({
			canSeeLightroom: albumStore.rights?.can_see_lightroom ?? false,
			isSePreview: lycheeStore.is_se_preview_enabled,
			isSmartAlbum: albumStore.smartAlbum !== undefined,
			visibility: lycheeStore.lightroom_visibility,
			isAdmin: userStore.isAdmin,
			photoOwnerId: photo?.owner_id,
			albumOwnerId: albumStore.modelAlbum?.owner_id,
			userId: userStore.user?.id,
			hasEdit: photo?.has_lightroom_edit ?? false,
		});
	}

	const controls = computed(() => controlsOf(photoStore.photo));

	/**
	 * Whether another photo of the album open has an edit the user may see: the dock would show
	 * its button. The open drawer loads those edits ahead (FR-132-13).
	 */
	function hasVisibleEdit(photo: App.Http.Resources.Models.PhotoResource): boolean {
		return controlsOf(photo).showButton;
	}

	function toggle() {
		if (!controls.value.canToggle) {
			return;
		}
		togglableStore.is_lightroom_open = !togglableStore.is_lightroom_open;
	}

	return { controls, toggle, hasVisibleEdit };
}
