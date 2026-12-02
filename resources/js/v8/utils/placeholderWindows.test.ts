/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import {
	bucketWindowsOf,
	buildBucketWindows,
	buildWholeAlbumWindows,
	orderWindows,
	windowScope,
	type PlaceholderWindow,
} from "@/v8/utils/placeholderWindows";

const keys = (windows: PlaceholderWindow[]) => windows.map((w) => w.key);

describe("buildBucketWindows (FR-124-06)", () => {
	it("groups consecutive buckets up to the window size", () => {
		const windows = buildBucketWindows(["a", "b", "c", "d"], [400, 500, 200, 100], 1000);
		expect(windows.map((w) => w.bucketIds)).toEqual([
			["a", "b"],
			["c", "d"],
		]);
		expect(windows.map((w) => [w.start, w.size])).toEqual([
			[0, 900],
			[900, 300],
		]);
		expect(windows.every((w) => w.offset === 0 && w.limit === null)).toBe(true);
	});

	it("never puts more than the maximum number of bucket ids in one window", () => {
		const ids = Array.from({ length: 7 }, (_, i) => `b${i}`);
		const windows = buildBucketWindows(
			ids,
			ids.map(() => 1),
			1000,
			3,
		);
		expect(windows.map((w) => w.bucketIds?.length)).toEqual([3, 3, 1]);
	});

	it("cuts a bucket larger than the window size into slices (S-124-20)", () => {
		const windows = buildBucketWindows(["small", "big", "after"], [10, 2500, 20], 1000);
		expect(windows.map((w) => ({ buckets: w.bucketIds, offset: w.offset, limit: w.limit, start: w.start, size: w.size }))).toEqual([
			{ buckets: ["small"], offset: 0, limit: null, start: 0, size: 10 },
			{ buckets: ["big"], offset: 0, limit: 1000, start: 10, size: 1000 },
			{ buckets: ["big"], offset: 1000, limit: 1000, start: 1010, size: 1000 },
			{ buckets: ["big"], offset: 2000, limit: 1000, start: 2010, size: 500 },
			{ buckets: ["after"], offset: 0, limit: null, start: 2510, size: 20 },
		]);
	});

	it("gives every window a distinct, stable key", () => {
		const first = buildBucketWindows(["a", "big"], [5, 2000], 1000);
		const second = buildBucketWindows(["a", "big"], [5, 2000], 1000);
		expect(new Set(keys(first)).size).toBe(first.length);
		expect(keys(first)).toEqual(keys(second));
	});

	it("skips empty buckets", () => {
		expect(buildBucketWindows(["a", "empty", "b"], [1, 0, 1], 1000).map((w) => w.bucketIds)).toEqual([["a", "b"]]);
	});
});

describe("bucketWindowsOf (FR-124-06)", () => {
	it("builds bucket windows of a bucketable answer", () => {
		expect(bucketWindowsOf({ bucket_ids: ["a", "b"], counts: [1, 2], labels: ["A", "B"], bucketable: true })?.map((w) => w.bucketIds)).toEqual([
			["a", "b"],
		]);
	});

	it("has none for a source without buckets, which waits on the ratios", () => {
		expect(bucketWindowsOf({ bucket_ids: [], counts: [], labels: [], bucketable: false })).toBeNull();
	});
});

describe("buildWholeAlbumWindows (FR-124-06, S-124-16)", () => {
	it("slices an unbucketable album by offset and limit", () => {
		const windows = buildWholeAlbumWindows(2300, 1000);
		expect(windows.map((w) => ({ buckets: w.bucketIds, offset: w.offset, limit: w.limit, start: w.start, size: w.size }))).toEqual([
			{ buckets: null, offset: 0, limit: 1000, start: 0, size: 1000 },
			{ buckets: null, offset: 1000, limit: 1000, start: 1000, size: 1000 },
			{ buckets: null, offset: 2000, limit: 1000, start: 2000, size: 300 },
		]);
	});

	it("has no window for an empty album", () => {
		expect(buildWholeAlbumWindows(0, 1000)).toEqual([]);
	});
});

describe("orderWindows (FR-124-06, S-124-14)", () => {
	// Ten windows of 100 photos: w0 = [0, 99], w1 = [100, 199], …
	const windows = buildWholeAlbumWindows(1000, 100);

	it("starts from the top when the viewport is the first photo", () => {
		expect(keys(orderWindows(windows, 0, 0))).toEqual(keys(windows));
	});

	it("puts the visible windows first, then alternates below and above, below first (Q-124-10)", () => {
		const ordered = orderWindows(windows, 450, 620);
		expect(ordered.map((w) => w.start / 100)).toEqual([4, 5, 6, 7, 3, 8, 2, 9, 1, 0]);
	});

	it("keeps going below once nothing is left above", () => {
		expect(orderWindows(windows, 150, 150).map((w) => w.start / 100)).toEqual([1, 2, 0, 3, 4, 5, 6, 7, 8, 9]);
	});

	it("does not change the windows it is given", () => {
		const copy = [...windows];
		orderWindows(windows, 500, 500);
		expect(windows).toEqual(copy);
	});
});

describe("windowScope", () => {
	it("maps a window to the request scope", () => {
		const [grouped] = buildBucketWindows(["a", "b"], [1, 1], 1000);
		expect(windowScope(grouped)).toEqual({ bucketIds: ["a", "b"] });

		const [, slice] = buildWholeAlbumWindows(150, 100);
		expect(windowScope(slice)).toEqual({ offset: 100, limit: 100 });
	});
});
