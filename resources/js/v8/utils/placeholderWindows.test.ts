/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { buildWholeAlbumWindows, windowScope } from "@/v8/utils/placeholderWindows";

describe("buildWholeAlbumWindows (FR-124-06)", () => {
	it("slices an album into offset/limit windows of the window size", () => {
		const windows = buildWholeAlbumWindows(2300, 1000);
		expect(windows).toEqual([
			{ key: "@0", offset: 0, limit: 1000 },
			{ key: "@1000", offset: 1000, limit: 1000 },
			{ key: "@2000", offset: 2000, limit: 1000 },
		]);
	});

	it("has one window for an album smaller than the window size", () => {
		expect(buildWholeAlbumWindows(2, 1000)).toEqual([{ key: "@0", offset: 0, limit: 1000 }]);
	});

	it("has no window for an empty album", () => {
		expect(buildWholeAlbumWindows(0, 1000)).toEqual([]);
	});

	it("gives every window a distinct, stable key", () => {
		const first = buildWholeAlbumWindows(2300, 1000);
		const second = buildWholeAlbumWindows(2300, 1000);
		expect(new Set(first.map((w) => w.key)).size).toBe(first.length);
		expect(first.map((w) => w.key)).toEqual(second.map((w) => w.key));
	});
});

describe("windowScope", () => {
	it("maps a window to the request scope", () => {
		const [, slice] = buildWholeAlbumWindows(150, 100);
		expect(windowScope(slice)).toEqual({ offset: 100, limit: 100 });
	});
});
