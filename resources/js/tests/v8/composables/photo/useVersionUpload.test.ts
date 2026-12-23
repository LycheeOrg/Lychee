/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { usePhotoVersionsStore, type VersionUploadOutcome } from "@/stores/PhotoVersionsState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useVersionUpload } from "@/v8/composables/photo/useVersionUpload";
import UploadService from "@/services/upload-service";
import AlbumService from "@/services/album-service";

/**
 * Feature 134 (FR-134-21, S-134-47): an upload of a version started from the
 * drawer or the right-click menu: one file asked for, then its outcome told.
 */
const toast = vi.hoisted(() => ({ add: vi.fn() }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => toast }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/upload-service", () => ({ default: { getSetUp: vi.fn() } }));
vi.mock("@/services/album-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("@/services/photo-versions-service", () => ({ default: { list: vi.fn(), upload: vi.fn(), uploadStatus: vi.fn(), delete: vi.fn() } }));
import PhotoVersionsService from "@/services/photo-versions-service";

const FILE = new File(["bytes"], "edit-final.jpg", { type: "image/jpeg" });
const reload = vi.fn();

/** The browser's file picker: the next click on a file input chooses these files, or cancels. */
function picker(files: File[] | "cancel") {
	vi.spyOn(HTMLInputElement.prototype, "click").mockImplementationOnce(function (this: HTMLInputElement) {
		if (files === "cancel") {
			this.dispatchEvent(new Event("cancel"));
			return;
		}
		Object.defineProperty(this, "files", { value: files });
		this.dispatchEvent(new Event("change"));
	});
}

function outcomeWillBe(outcome: VersionUploadOutcome) {
	return vi.spyOn(usePhotoVersionsStore(), "uploadVersion").mockResolvedValue(outcome);
}

/** The upload settings are read from the server when `answer` is called. */
function deferredSetUp(): { answer: () => void } {
	useTogglablesStateStore().upload_config = undefined;
	let answer: () => void = () => {};
	vi.mocked(UploadService.getSetUp).mockReturnValue(
		new Promise((resolve) => (answer = () => resolve({ data: { upload_chunk_size: 4096 } } as never))),
	);
	return { answer: () => answer() };
}

beforeEach(() => {
	setActivePinia(createPinia());
	// Photo p1 is open, and the reader may upload a version of it.
	usePhotoVersionsStore().setVersions("p1", [], true);
	useTogglablesStateStore().upload_config = { upload_chunk_size: 2048 } as App.Http.Resources.GalleryConfigs.UploadConfig;
	Object.defineProperty(window, "location", { value: { reload }, configurable: true });
});

afterEach(() => {
	vi.restoreAllMocks();
	vi.clearAllMocks();
	document.body.innerHTML = "";
});

describe("useVersionUpload", () => {
	it("asks for one file and sends it as the photo's new version, in chunks of the upload size", async () => {
		picker([FILE]);
		const upload = outcomeWillBe({ kind: "stopped" });

		await useVersionUpload().pick("p1", "a1");

		expect(upload).toHaveBeenCalledWith("p1", FILE, 2048);
		expect(document.querySelector("input[type=file]")).toBeNull();
	});

	it("reads the upload size when it is not known yet", async () => {
		useTogglablesStateStore().upload_config = undefined;
		vi.mocked(UploadService.getSetUp).mockResolvedValue({ data: { upload_chunk_size: 4096 } } as never);
		picker([FILE]);
		const upload = outcomeWillBe({ kind: "stopped" });

		await useVersionUpload().pick("p1", "a1");

		expect(upload).toHaveBeenCalledWith("p1", FILE, 4096);
	});

	it("does nothing when no file is chosen, or while another upload is followed", async () => {
		picker("cancel");
		const upload = outcomeWillBe({ kind: "stopped" });
		await useVersionUpload().pick("p1", "a1");

		usePhotoVersionsStore().upload = { photo_id: "p1", file_name: "x.jpg", progress: 0, stage: "uploading" };
		await useVersionUpload().pick("p1", "a1");

		expect(upload).not.toHaveBeenCalled();
	});

	it("starts no upload when the photo was left while the upload settings were read (S-134-63)", async () => {
		const setUp = deferredSetUp();
		picker([FILE]);
		const upload = outcomeWillBe({ kind: "stopped" });

		const picking = useVersionUpload().pick("p1", "a1");
		await new Promise((resolve) => setTimeout(resolve, 0));
		usePhotoVersionsStore().setVersions("p2", [], true);
		setUp.answer();
		await picking;

		expect(upload).not.toHaveBeenCalled();
	});

	it("starts one upload of two asked while the upload settings were read (S-134-63)", async () => {
		const setUp = deferredSetUp();
		picker([FILE]);
		picker([FILE]);
		const store = usePhotoVersionsStore();
		// As the store does: the upload is followed from its first step on.
		const upload = vi.spyOn(store, "uploadVersion").mockImplementation((photoId, file) => {
			store.upload = { photo_id: photoId, file_name: file.name, progress: 0, stage: "uploading" };
			return new Promise(() => {});
		});

		// Neither settles: the upload started is never answered here.
		void useVersionUpload().pick("p1", "a1");
		void useVersionUpload().pick("p1", "a1");
		await new Promise((resolve) => setTimeout(resolve, 0));
		setUp.answer();
		await new Promise((resolve) => setTimeout(resolve, 0));

		expect(upload).toHaveBeenCalledTimes(1);
	});

	it("starts no upload while a version of the photo is deleted (S-134-63)", async () => {
		vi.mocked(PhotoVersionsService.delete).mockReturnValue(new Promise(() => {}));
		void usePhotoVersionsStore().deleteVersion("p1", 101);
		picker([FILE]);
		const upload = outcomeWillBe({ kind: "stopped" });

		await useVersionUpload().pick("p1", "a1");

		expect(upload).not.toHaveBeenCalled();
	});

	it("reads the album and the page again once the version is made, as after make current", async () => {
		picker([FILE]);
		outcomeWillBe({ kind: "versioned", photo_id: "p1" });

		await useVersionUpload().pick("p1", "a1");

		expect(AlbumService.clearCache).toHaveBeenCalledWith("a1");
		expect(reload).toHaveBeenCalled();
		expect(toast.add).not.toHaveBeenCalled();
	});

	it("warns of a duplicate, with the server's message when there is one", async () => {
		picker([FILE]);
		outcomeWillBe({ kind: "duplicate", message: null });
		await useVersionUpload().pick("p1", "a1");
		expect(toast.add).toHaveBeenLastCalledWith(expect.objectContaining({ severity: "warn", detail: "gallery.photo.versions.upload_duplicate" }));

		picker([FILE]);
		outcomeWillBe({ kind: "duplicate", message: "Skipped" });
		await useVersionUpload().pick("p1", "a1");
		expect(toast.add).toHaveBeenLastCalledWith(expect.objectContaining({ severity: "warn", detail: "Skipped" }));
		expect(reload).not.toHaveBeenCalled();
	});

	it("tells a failure, with the server's message when there is one, and nothing once the photo was left", async () => {
		picker([FILE]);
		outcomeWillBe({ kind: "failed", message: null });
		await useVersionUpload().pick("p1", "a1");
		expect(toast.add).toHaveBeenLastCalledWith(expect.objectContaining({ severity: "error", detail: "gallery.photo.versions.upload_failed" }));

		picker([FILE]);
		outcomeWillBe({ kind: "failed", message: "A new version must be of the same media kind as the photo." });
		await useVersionUpload().pick("p1", "a1");
		expect(toast.add).toHaveBeenLastCalledWith(
			expect.objectContaining({ severity: "error", detail: "A new version must be of the same media kind as the photo." }),
		);

		toast.add.mockClear();
		picker([FILE]);
		outcomeWillBe({ kind: "stopped" });
		await useVersionUpload().pick("p1", "a1");
		expect(toast.add).not.toHaveBeenCalled();
		expect(reload).not.toHaveBeenCalled();
	});
});
