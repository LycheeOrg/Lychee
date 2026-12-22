/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import PhotoVersionsService from "@/services/photo-versions-service";

vi.mock("@/services/photo-versions-service", () => ({
	default: { list: vi.fn(), upload: vi.fn(), uploadStatus: vi.fn(), restore: vi.fn(), delete: vi.fn() },
}));

/**
 * Feature 134 (FR-134-19, Q-134-14 A, S-134-34): the versions of the open
 * photo and the two compared in the photo view.
 */
type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

function version(number: number, compare_variant: PhotoVersion["compare_variant"]): PhotoVersion {
	return {
		size_variant_id: 100 + number,
		version: number,
		is_current: number === 0,
		width: 800,
		height: 600,
		filesize: 1000,
		has_raw: false,
		thumb_url: null,
		compare_variant,
	};
}

/** Current with a medium, versions 1 and 2 with an original, version 3 with nothing to show. */
const VERSIONS = [version(0, "medium"), version(1, "original"), version(2, "original"), version(3, null)];

function numbers(list: PhotoVersion[]): number[] {
	return list.map((entry) => entry.version);
}

beforeEach(() => {
	setActivePinia(createPinia());
	vi.mocked(PhotoVersionsService.list).mockReset();
	vi.mocked(PhotoVersionsService.upload).mockReset();
	vi.mocked(PhotoVersionsService.uploadStatus).mockReset();
	vi.mocked(PhotoVersionsService.restore).mockReset();
	vi.mocked(PhotoVersionsService.delete).mockReset();
});

/** The list endpoint answers with these versions, now or when `answer` is called. */
function listAnswers(list: PhotoVersion[]) {
	vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: list } } as never);
}

function deferredList(): { answer: (list: PhotoVersion[]) => void } {
	let answer: (list: PhotoVersion[]) => void = () => {};
	vi.mocked(PhotoVersionsService.list).mockImplementationOnce(
		() => new Promise((resolve) => (answer = (list) => resolve({ data: { versions: list } } as never))),
	);
	return { answer: (list) => answer(list) };
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

describe("PhotoVersionsState", () => {
	it("compares the chosen version, on the left, with the current one, on the right", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		store.openCompare(2);

		expect(store.compared).toEqual({ left: 2, right: 0 });
		expect(store.isComparing("p1")).toBe(true);
		expect(store.isComparing("p2")).toBe(false);
	});

	it("offers to compare an older version that has a file to show, while the current one has one too", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		expect(VERSIONS.map((entry) => store.canCompare(entry))).toEqual([false, true, true, false]);

		store.setVersions("p1", [version(0, null), version(1, "original")]);
		expect(store.canCompare(version(1, "original"))).toBe(false);
	});

	it("lets each side switch to any version with a file but the one on the other side", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(1);

		expect(numbers(store.optionsFor("left"))).toEqual([1, 2]);
		expect(numbers(store.optionsFor("right"))).toEqual([0, 2]);

		store.setSide("right", 2);
		expect(store.compared).toEqual({ left: 1, right: 2 });
		expect(numbers(store.optionsFor("left"))).toEqual([0, 1]);

		store.setSide("left", 2);
		store.setSide("left", 3);
		expect(store.compared).toEqual({ left: 1, right: 2 });
	});

	it("ends the comparison on request, forgetting the version under the pointer", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(1);
		store.pointed = 1;

		store.closeCompare();

		expect(store.compared).toBeUndefined();
		expect(store.isComparing("p1")).toBe(false);
		expect(store.pointed).toBeUndefined();
	});

	it("ends the comparison when compare is pressed again on the version shown on the left, and switches to another one", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		store.toggleCompare(1);
		expect(store.compared).toEqual({ left: 1, right: 0 });

		store.toggleCompare(2);
		expect(store.compared).toEqual({ left: 2, right: 0 });

		store.toggleCompare(2);
		expect(store.compared).toBeUndefined();
	});

	it("puts the versions side by side, one above the other once toggled, and keeps it for the next comparison", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(1);
		expect(store.separator).toBe("vertical");

		store.toggleSeparator();
		store.closeCompare();
		store.setVersions("p2", VERSIONS);
		store.openCompare(2);
		expect(store.separator).toBe("horizontal");

		store.toggleSeparator();
		expect(store.separator).toBe("vertical");
	});

	it("ends the comparison when another photo's versions arrive", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(1);

		store.setVersions("p2", VERSIONS);

		expect(store.compared).toBeUndefined();
	});

	it("keeps the comparison when the same versions are read again, and ends it when one of the pair is gone", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(2);

		store.setVersions("p1", VERSIONS);
		expect(store.compared).toEqual({ left: 2, right: 0 });

		store.setVersions("p1", [version(0, "medium"), version(1, "original")]);
		expect(store.compared).toBeUndefined();
	});

	it("does not compare a version that has nothing to show", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		store.openCompare(3);

		expect(store.compared).toBeUndefined();
	});

	it("finds a version by its number", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		expect(store.versionOf(2)?.compare_variant).toBe("original");
		expect(store.versionOf(7)).toBeUndefined();
	});
});

describe("PhotoVersionsState versions drawer (FR-134-18, Q-134-15 A, Q-134-16 A)", () => {
	it("asks the list of the photo once and tells whether it has versions", async () => {
		listAnswers(VERSIONS);
		const store = usePhotoVersionsStore();

		store.load("p1");
		await flush();

		expect(PhotoVersionsService.list).toHaveBeenCalledTimes(1);
		expect(PhotoVersionsService.list).toHaveBeenCalledWith("p1");
		expect(numbers(store.versions)).toEqual([0, 1, 2, 3]);
		expect(store.hasVersions("p1")).toBe(true);
		expect(store.hasVersions("p2")).toBe(false);
	});

	it("has no versions with a single one, or when the server refuses the list", async () => {
		const store = usePhotoVersionsStore();
		listAnswers([version(0, "medium")]);
		store.load("p1");
		await flush();
		expect(store.hasVersions("p1")).toBe(false);

		vi.mocked(PhotoVersionsService.list).mockRejectedValue(new Error("403"));
		store.load("p2");
		await flush();
		expect(store.hasVersions("p2")).toBe(false);
		expect(store.versions).toEqual([]);
	});

	it("ignores the answer for a photo that is no longer open", async () => {
		const store = usePhotoVersionsStore();
		const first = deferredList();
		store.load("p1");
		listAnswers([version(0, "medium"), version(1, "original")]);
		store.load("p2");
		await flush();

		first.answer(VERSIONS);
		await flush();

		expect(store.photo_id).toBe("p2");
		expect(numbers(store.versions)).toEqual([0, 1]);
	});

	it("opens the drawer and compares the newest older version that has a file with the current one", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0, "medium"), version(1, null), version(2, "original"), version(3, "original")]);

		store.openVersions();

		expect(store.is_open).toBe(true);
		expect(store.compared).toEqual({ left: 2, right: 0 });
	});

	it("opens the drawer alone when no version can be compared, as for a video", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0, null), version(1, null)]);

		store.openVersions();

		expect(store.is_open).toBe(true);
		expect(store.compared).toBeUndefined();
	});

	it("does not open without versions", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0, "medium")]);

		store.openVersions();

		expect(store.is_open).toBe(false);
	});

	it("closes the drawer and ends the comparison together, from the button pressed again too", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);

		store.toggleVersions();
		expect(store.is_open).toBe(true);
		expect(store.compared).toEqual({ left: 1, right: 0 });

		store.toggleVersions();
		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();

		store.openVersions();
		store.closeVersions();
		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();
	});

	it("keeps the drawer open when the list of the same photo is read again, and closes it once a single version is left", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openVersions();

		listAnswers([version(0, "medium"), version(1, "original")]);
		store.load("p1");
		expect(store.is_open).toBe(true);
		await flush();
		expect(store.is_open).toBe(true);

		listAnswers([version(0, "medium")]);
		store.load("p1");
		await flush();
		expect(store.is_open).toBe(false);
	});

	it("closes the drawer when another photo opens", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openVersions();
		listAnswers(VERSIONS);

		store.load("p2");

		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();
		expect(store.hasVersions("p1")).toBe(false);
	});

	it("forgets everything on reset, an answer still on its way included", async () => {
		const store = usePhotoVersionsStore();
		const pending = deferredList();
		store.load("p1");

		store.reset();
		pending.answer(VERSIONS);
		await flush();

		expect(store.photo_id).toBeUndefined();
		expect(store.versions).toEqual([]);
		expect(store.is_open).toBe(false);
	});
});

describe("PhotoVersionsState uploads on purpose (FR-134-18, FR-134-21, Q-134-19 A, S-134-46)", () => {
	it("keeps whether the reader may upload a version, and offers the drawer for a single version then", async () => {
		const store = usePhotoVersionsStore();
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0, "medium")], can_upload: true } } as never);

		store.load("p1");
		await flush();

		expect(store.can_upload).toBe(true);
		expect(store.hasVersions("p1")).toBe(false);
		expect(store.hasVersionsEntry("p1")).toBe(true);
		expect(store.hasVersionsEntry("p2")).toBe(false);
	});

	it("offers no drawer for a single version when the reader may not upload, or the list is refused", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0, "medium")], false);
		expect(store.hasVersionsEntry("p1")).toBe(false);

		store.setVersions("p1", VERSIONS, true);
		vi.mocked(PhotoVersionsService.list).mockRejectedValue(new Error("403"));
		store.load("p1");
		await flush();
		expect(store.can_upload).toBe(false);
		expect(store.hasVersionsEntry("p1")).toBe(false);
	});

	it("opens the drawer alone for a single version when the reader may upload", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0, "medium")], true);

		store.openVersions();

		expect(store.is_open).toBe(true);
		expect(store.compared).toBeUndefined();
	});

	it("opens the drawer without comparing, for the right-click entry", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);

		store.openDrawer();

		expect(store.is_open).toBe(true);
		expect(store.compared).toBeUndefined();
	});

	it("keeps the drawer open once a single version is left, while the reader may upload", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		store.openVersions();

		store.setVersions("p1", [version(0, "medium")], true);

		expect(store.is_open).toBe(true);
	});
});

describe("PhotoVersionsState make current and delete (FR-134-18, FR-134-21, S-134-61, S-134-62)", () => {
	/** A request answered when `answer` or `refuse` is called. */
	function deferred(): { promise: Promise<never>; answer: () => void; refuse: () => void } {
		let answer: () => void = () => {};
		let refuse: () => void = () => {};
		const promise = new Promise<never>((resolve, reject) => {
			answer = () => resolve({} as never);
			refuse = () => reject(new Error("422"));
		});
		return { promise, answer, refuse };
	}

	it("returns the list request, settled once the list is kept", async () => {
		const store = usePhotoVersionsStore();
		const list = deferredList();

		const loaded = store.load("p1");
		let settled = false;
		void loaded.then(() => (settled = true));
		await flush();
		expect(settled).toBe(false);

		list.answer(VERSIONS);
		await loaded;
		expect(numbers(store.versions)).toEqual([0, 1, 2, 3]);
	});

	it("locks the actions of a photo while an upload of it is followed, and no second upload starts", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		expect(store.areActionsLocked("p1")).toBe(false);
		expect(store.canStartUpload("p1")).toBe(true);

		store.upload = { photo_id: "p1", file_name: "edit.jpg", progress: 0, stage: "processing" };

		expect(store.areActionsLocked("p1")).toBe(true);
		expect(store.canStartUpload("p1")).toBe(false);
		expect(store.areActionsLocked("p2")).toBe(false);
	});

	it("starts no upload of a photo that is not the open one, or that the reader may not add to", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, false);
		expect(store.canStartUpload("p1")).toBe(false);

		store.setVersions("p1", VERSIONS, true);
		expect(store.canStartUpload("p2")).toBe(false);
		expect(store.canStartUpload(undefined)).toBe(false);
	});

	it("keeps the actions locked during a delete, until the list read again has arrived", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const request = deferred();
		vi.mocked(PhotoVersionsService.delete).mockReturnValueOnce(request.promise);
		const list = deferredList();

		const deleted = store.deleteVersion("p1", 101);
		expect(PhotoVersionsService.delete).toHaveBeenCalledWith("p1", 101);
		expect(store.areActionsLocked("p1")).toBe(true);
		expect(store.canStartUpload("p1")).toBe(false);

		request.answer();
		await flush();
		expect(PhotoVersionsService.list).toHaveBeenCalledWith("p1");
		expect(store.areActionsLocked("p1")).toBe(true);

		list.answer([version(0, "medium"), version(1, "original")]);
		await deleted;
		expect(numbers(store.versions)).toEqual([0, 1]);
		expect(store.areActionsLocked("p1")).toBe(false);
	});

	it("reads no list when a delete is answered after another photo was opened", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const request = deferred();
		vi.mocked(PhotoVersionsService.delete).mockReturnValueOnce(request.promise);

		const deleted = store.deleteVersion("p1", 101);
		store.setVersions("p2", [version(0, "medium"), version(1, "original")], true);
		expect(store.areActionsLocked("p2")).toBe(false);
		request.answer();
		await deleted;

		expect(PhotoVersionsService.list).not.toHaveBeenCalled();
		expect(store.photo_id).toBe("p2");
		expect(numbers(store.versions)).toEqual([0, 1]);
	});

	it("unlocks the actions after a refused delete, which rejects", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const request = deferred();
		vi.mocked(PhotoVersionsService.delete).mockReturnValueOnce(request.promise);

		const deleted = store.deleteVersion("p1", 101);
		request.refuse();

		await expect(deleted).rejects.toThrow("422");
		expect(store.areActionsLocked("p1")).toBe(false);
		expect(PhotoVersionsService.list).not.toHaveBeenCalled();
	});

	it("tells after a make current whether the photo is still open, keeping its actions locked until the page is read again", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		vi.mocked(PhotoVersionsService.restore).mockResolvedValueOnce({} as never);

		const restored = store.restoreVersion("p1", 102, "a1");
		expect(PhotoVersionsService.restore).toHaveBeenCalledWith("p1", 102, "a1");
		expect(store.areActionsLocked("p1")).toBe(true);

		expect(await restored).toBe(true);
		expect(store.areActionsLocked("p1")).toBe(true);
	});

	it("tells after a make current that the photo was left, and unlocks it; a refusal unlocks and rejects", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const request = deferred();
		vi.mocked(PhotoVersionsService.restore).mockReturnValueOnce(request.promise);

		const restored = store.restoreVersion("p1", 102, "a1");
		store.reset();
		request.answer();
		expect(await restored).toBe(false);
		expect(store.areActionsLocked("p1")).toBe(false);

		store.setVersions("p1", VERSIONS, true);
		const refused = deferred();
		vi.mocked(PhotoVersionsService.restore).mockReturnValueOnce(refused.promise);
		const failing = store.restoreVersion("p1", 102, "a1");
		refused.refuse();
		await expect(failing).rejects.toThrow("422");
		expect(store.areActionsLocked("p1")).toBe(false);
	});

	it("leaves a newer change's lock when an older delete, refused after the photo was opened again, ends (S-134-67)", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const older = deferred();
		vi.mocked(PhotoVersionsService.delete).mockReturnValueOnce(older.promise);
		const deleting = store.deleteVersion("p1", 101);

		store.reset();
		store.setVersions("p1", VERSIONS, true);
		const newer = deferred();
		vi.mocked(PhotoVersionsService.restore).mockReturnValueOnce(newer.promise);
		const restoring = store.restoreVersion("p1", 102, "a1");

		older.refuse();
		await expect(deleting).rejects.toThrow("422");
		expect(store.areActionsLocked("p1")).toBe(true);

		newer.refuse();
		await expect(restoring).rejects.toThrow("422");
		expect(store.areActionsLocked("p1")).toBe(false);
	});

	it("leaves a newer change's lock when an older make current, refused after the photo was opened again, ends (S-134-67)", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const older = deferred();
		vi.mocked(PhotoVersionsService.restore).mockReturnValueOnce(older.promise);
		const restoring = store.restoreVersion("p1", 102, "a1");

		store.reset();
		store.setVersions("p1", VERSIONS, true);
		const newer = deferred();
		vi.mocked(PhotoVersionsService.delete).mockReturnValueOnce(newer.promise);
		const list = deferredList();
		const deleting = store.deleteVersion("p1", 101);

		older.refuse();
		await expect(restoring).rejects.toThrow("422");
		expect(store.areActionsLocked("p1")).toBe(true);

		newer.answer();
		await flush();
		list.answer([version(0, "medium"), version(1, "original")]);
		await deleting;
		expect(store.areActionsLocked("p1")).toBe(false);
	});
});

describe("PhotoVersionsState upload flow (FR-134-21, Q-134-22 A, S-134-47)", () => {
	const FILE = new File(["bytes"], "edit-final.jpg", { type: "image/jpeg" });

	/** Lets the promises of the flow run, timers being fake. */
	async function settle() {
		for (let i = 0; i < 10; i++) {
			await Promise.resolve();
		}
	}

	type Status = App.Http.Resources.Models.UploadStatusResource;

	function status(value: Status["status"], photo_id: string | null = null, message: string | null = null): Status {
		return { expected_id: "e1", status: value, photo_id, message };
	}

	function statusAnswers(...answers: Status[]) {
		for (const answer of answers) {
			vi.mocked(PhotoVersionsService.uploadStatus).mockResolvedValueOnce({ data: [answer] } as never);
		}
	}

	/** The chunks are sent and the last one answered at once. */
	function uploadAnswers() {
		vi.mocked(PhotoVersionsService.upload).mockResolvedValueOnce({ expected_id: "e1" } as never);
	}

	/** The chunks are sent; `progress` reports a share, `done` answers the last chunk. */
	function deferredUpload(): { progress: (percent: number) => void; done: () => void; refuse: (code: number, message: string) => void } {
		let onProgress: (percent: number) => void = () => {};
		let resolve: (meta: App.Http.Resources.Editable.UploadMetaResource) => void = () => {};
		let reject: (error: unknown) => void = () => {};
		vi.mocked(PhotoVersionsService.upload).mockImplementationOnce((_photoId, _file, _chunkSize, progress) => {
			onProgress = progress;
			return new Promise((res, rej) => {
				resolve = res;
				reject = rej;
			});
		});
		return {
			progress: (percent) => onProgress(percent),
			done: () => resolve({ expected_id: "e1" } as App.Http.Resources.Editable.UploadMetaResource),
			refuse: (code, message) => reject({ response: { status: code, data: { message } } }),
		};
	}

	beforeEach(() => {
		vi.useFakeTimers();
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it("shows the file being sent, then processing, and asks the status at once, then every 2 s, until the version is made", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		const chunks = deferredUpload();
		statusAnswers(status("processing"), status("versioned", "p1"));

		const outcome = store.uploadVersion("p1", FILE, 1024);

		expect(PhotoVersionsService.upload).toHaveBeenCalledWith("p1", FILE, 1024, expect.any(Function));
		expect(store.upload).toEqual({ photo_id: "p1", file_name: "edit-final.jpg", progress: 0, stage: "uploading" });
		chunks.progress(40);
		expect(store.upload?.progress).toBe(40);

		chunks.done();
		await settle();
		expect(store.upload?.stage).toBe("processing");
		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledTimes(1);
		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledWith("e1");

		await vi.advanceTimersByTimeAsync(1999);
		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledTimes(1);
		await vi.advanceTimersByTimeAsync(1);
		await settle();

		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledTimes(2);
		await expect(outcome).resolves.toEqual({ kind: "versioned", photo_id: "p1" });
		expect(store.upload).toBeUndefined();
	});

	it("reports a duplicate, with the server's message when it was skipped", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);

		uploadAnswers();
		statusAnswers(status("duplicate", "p9"));
		await expect(store.uploadVersion("p1", FILE, 1024)).resolves.toEqual({ kind: "duplicate", message: null });

		uploadAnswers();
		statusAnswers(status("skipped", "p9", "Skipped"));
		await expect(store.uploadVersion("p1", FILE, 1024)).resolves.toEqual({ kind: "duplicate", message: "Skipped" });
		expect(store.upload).toBeUndefined();
	});

	it("reports a failure from the status, an unknown upload, or a refused chunk; a conflict as a duplicate", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);

		uploadAnswers();
		statusAnswers(status("failed", null, "A new version must be of the same media kind as the photo."));
		await expect(store.uploadVersion("p1", FILE, 1024)).resolves.toEqual({
			kind: "failed",
			message: "A new version must be of the same media kind as the photo.",
		});

		uploadAnswers();
		statusAnswers(status("unknown"));
		await expect(store.uploadVersion("p1", FILE, 1024)).resolves.toEqual({ kind: "failed", message: null });

		let chunks = deferredUpload();
		let outcome = store.uploadVersion("p1", FILE, 1024);
		chunks.refuse(422, "Wrong file");
		await expect(outcome).resolves.toEqual({ kind: "failed", message: "Wrong file" });

		chunks = deferredUpload();
		outcome = store.uploadVersion("p1", FILE, 1024);
		chunks.refuse(409, "Duplicate");
		await expect(outcome).resolves.toEqual({ kind: "duplicate", message: "Duplicate" });
		expect(store.upload).toBeUndefined();
	});

	it("stops following when another photo opens, or on reset, the chunks going on", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS, true);
		let chunks = deferredUpload();
		statusAnswers(status("processing"));

		let outcome = store.uploadVersion("p1", FILE, 1024);
		chunks.done();
		await settle();
		store.setVersions("p2", VERSIONS, true);
		await vi.advanceTimersByTimeAsync(5000);

		await expect(outcome).resolves.toEqual({ kind: "stopped" });
		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledTimes(1);
		expect(store.upload).toBeUndefined();

		chunks = deferredUpload();
		outcome = store.uploadVersion("p2", FILE, 1024);
		store.reset();
		chunks.progress(50);
		chunks.done();
		await settle();

		await expect(outcome).resolves.toEqual({ kind: "stopped" });
		expect(store.upload).toBeUndefined();
		expect(PhotoVersionsService.uploadStatus).toHaveBeenCalledTimes(1);
	});
});
