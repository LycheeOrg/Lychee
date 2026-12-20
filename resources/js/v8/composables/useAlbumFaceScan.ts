/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { trans } from "laravel-vue-i18n";
import FaceDetectionService from "@/services/face-detection-service";
import { useAppToast } from "@/v8/composables/useAppToast";

/**
 * Starts the face scan of an album and reports the outcome in a toast.
 * Shared by the album hero, the album context menus (root and album views) and the Spotlight.
 */
export function useAlbumFaceScan() {
	const toast = useAppToast();

	function scanAlbumFaces(album_id: string): Promise<void> {
		return FaceDetectionService.scanAlbum(album_id)
			.then(() => {
				toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("people.scan_success"), life: 3000 });
			})
			.catch((e: { response?: { data?: { message?: string } } }) => {
				toast.add({
					severity: "error",
					summary: trans("toasts.error"),
					detail: e.response?.data?.message || trans("toasts.error"),
					life: 3000,
				});
			});
	}

	return { scanAlbumFaces };
}
