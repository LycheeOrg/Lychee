/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { trans } from "laravel-vue-i18n";
import { usePhotoVersionsStore, type VersionUploadOutcome } from "@/stores/PhotoVersionsState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useAppToast } from "@/v8/composables/useAppToast";
import UploadService from "@/services/upload-service";
import AlbumService from "@/services/album-service";

/** Asks the browser for one file; `undefined` when the picker is cancelled. */
function chooseFile(): Promise<File | undefined> {
	return new Promise((resolve) => {
		const input = document.createElement("input");
		input.type = "file";
		input.hidden = true;
		const done = (file: File | undefined) => {
			input.remove();
			resolve(file);
		};
		input.addEventListener("change", () => done(input.files?.[0]), { once: true });
		input.addEventListener("cancel", () => done(undefined), { once: true });
		document.body.appendChild(input);
		input.click();
	});
}

/**
 * Feature 134 (FR-134-21, Q-134-19 A, Q-134-22 A): a file uploaded on purpose
 * as the new version of the open photo, from the versions drawer or the
 * right-click menu. The store sends it and follows its status; this tells the
 * outcome: the page reloads on the new image (as after make current), or a
 * toast says why no version was made.
 */
export function useVersionUpload() {
	const versionsStore = usePhotoVersionsStore();
	const togglableStore = useTogglablesStateStore();
	const toast = useAppToast();

	/** The chunk size of uploads, read once from the server when not known yet. */
	async function chunkSize(): Promise<number> {
		if (togglableStore.upload_config === undefined) {
			togglableStore.upload_config = (await UploadService.getSetUp()).data;
		}
		return togglableStore.upload_config.upload_chunk_size;
	}

	function tell(outcome: VersionUploadOutcome, albumId: string | null) {
		switch (outcome.kind) {
			case "versioned":
				AlbumService.clearCache(albumId);
				window.location.reload();
				return;
			case "duplicate":
				toast.add({
					severity: "warn",
					summary: trans("gallery.photo.versions.title"),
					detail: outcome.message ?? trans("gallery.photo.versions.upload_duplicate"),
					life: 5000,
				});
				return;
			case "failed":
				toast.add({
					severity: "error",
					summary: trans("toasts.error"),
					detail: outcome.message ?? trans("gallery.photo.versions.upload_failed"),
					life: 5000,
				});
				return;
			default:
				// Stopped: the photo was left, nothing to tell.
				return;
		}
	}

	/**
	 * Asks for a file and uploads it as the photo's new version; one upload at a time (S-134-63). Checked again
	 * after each wait: the photo may have been left, or another upload or a change of its versions started meanwhile.
	 * The last check and the start of the upload run without a wait in between, so of two calls one starts.
	 */
	async function pick(photoId: string | undefined, albumId: string | null) {
		if (photoId === undefined || !versionsStore.canStartUpload(photoId)) {
			return;
		}
		const file = await chooseFile();
		if (file === undefined || !versionsStore.canStartUpload(photoId)) {
			return;
		}
		let size: number;
		try {
			size = await chunkSize();
		} catch {
			tell({ kind: "failed", message: null }, albumId);
			return;
		}
		if (!versionsStore.canStartUpload(photoId)) {
			return;
		}
		tell(await versionsStore.uploadVersion(photoId, file, size), albumId);
	}

	return { pick };
}
