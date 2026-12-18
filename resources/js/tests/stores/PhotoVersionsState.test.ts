/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";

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
});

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

	it("ends the comparison on request", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", VERSIONS);
		store.openCompare(1);

		store.closeCompare();

		expect(store.compared).toBeUndefined();
		expect(store.isComparing("p1")).toBe(false);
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
