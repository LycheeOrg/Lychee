/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import PhotoVersionsService from "@/services/photo-versions-service";

vi.mock("@/services/photo-versions-service", () => ({ default: { list: vi.fn() } }));

/**
 * Feature 134 (FR-134-19, Q-134-14 A, S-134-34): the versions of the open
 * photo and the two compared in the photo view.
 */
type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

function version(number: number, compare_variant: PhotoVersion["compare_variant"]): PhotoVersion {
	return {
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
