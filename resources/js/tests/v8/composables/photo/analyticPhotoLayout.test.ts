/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { effect, reactive } from "vue";

// `list` mode needs no WASM layout primitive; `justified` stands in for one: 10 px per tile.
const justified = vi.hoisted(() =>
	vi.fn((ratios: Float64Array) => ({
		containerHeight: ratios.length * 10,
		boxes: Array.from(ratios, (_, i) => ({ top: i * 10, left: 0, width: 10, height: 10 })),
	})),
);
vi.mock("@/v8/layouts/wasmLayouts", () => ({ justified, square: vi.fn(), masonry: vi.fn(), grid: vi.fn() }));

import {
	buildPhotoChunks,
	buildTimelineChunks,
	computeTimelinePhotoLayout,
	computeVisiblePhotoLayout,
	overhangRange,
	type PhotoBox,
	type PhotoChunk,
	type TimelineLayoutCacheEntry,
} from "@/v8/composables/photo/analyticPhotoLayout";

type Photo = App.Http.Resources.Models.PhotoResource;

function photos(n: number): Photo[] {
	return Array.from({ length: n }, (_, i) => ({ id: `p${i}`, title: `P${i}` }) as unknown as Photo);
}

const BOUNDARIES = [
	{ bucketId: "b1", label: "B1", startIndex: 0, count: 3 },
	{ bucketId: "b2", label: "B2", startIndex: 3, count: 2 },
];

function layout(list: Photo[], filtered: Set<string> | null = null) {
	return computeVisiblePhotoLayout("list", list, [1, 1, 1, 1, 1], BOUNDARIES, true, filtered !== null, filtered, 800, 0, 0);
}

describe("computeVisiblePhotoLayout (FR-103-05, S-103-14)", () => {
	it("positions every tile by its index in the photo array", () => {
		const { positioned, headerTops } = layout(photos(5));
		expect(positioned.map((p) => p.index)).toEqual([0, 1, 2, 3, 4]);
		expect(headerTops.map((h) => h.bucketId)).toEqual(["b1", "b2"]);
		expect(positioned[3].box.top).toBeGreaterThan(positioned[2].box.top);
	});

	it("keeps the photo array index of each tile under a rating filter", () => {
		const { positioned, boundaries } = layout(photos(5), new Set(["p1", "p3"]));
		expect(positioned.map((p) => p.index)).toEqual([1, 3]);
		expect(boundaries.map((b) => b.count)).toEqual([1, 1]);
	});

	it("does not depend on the photos themselves, only on the array", () => {
		const store = reactive({ photos: photos(5) });
		let runs = 0;
		effect(() => {
			runs++;
			layout(store.photos);
		});
		store.photos[2] = { id: "other" } as unknown as Photo;
		expect(runs).toBe(1);
		store.photos = photos(5);
		expect(runs).toBe(2);
	});
});

describe("computeTimelinePhotoLayout placeholders (FR-103-10, S-103-22)", () => {
	it("lays out one placeholder per distinct bucket size", () => {
		justified.mockClear();
		const counts = [3, 3, 5, 3, 5, 1];
		let start = 0;
		const boundaries = counts.map((count, i) => {
			const b = { bucketId: `d${i}`, label: `D${i}`, startIndex: start, count };
			start += count;
			return b;
		});

		const result = computeTimelinePhotoLayout(
			"justified",
			boundaries,
			Array.from({ length: start }, () => undefined),
			new Set(),
			new Map<string, TimelineLayoutCacheEntry>(),
			false,
			800,
			200,
			0,
		);

		expect(justified).toHaveBeenCalledTimes(3);
		expect(result.buckets.map((b) => b.height)).toEqual(counts.map((c) => c * 10));
	});
});

// Masonry, two 100 px columns, no gap, ratios [1, 0.25, 1, 1, 1, 1]: the tall
// tile 1 fills column 1 down to 400 while tiles 2–5 stack in column 0, so every
// chunk after the first is a 100 px column step under a tile that hangs past it.
const MASONRY: PhotoBox[] = [
	{ top: 0, left: 0, width: 100, height: 100 },
	{ top: 0, left: 100, width: 100, height: 400 },
	{ top: 100, left: 0, width: 100, height: 100 },
	{ top: 200, left: 0, width: 100, height: 100 },
	{ top: 300, left: 0, width: 100, height: 100 },
	{ top: 400, left: 0, width: 100, height: 100 },
];

// Justified, three 100 px rows of two tiles, 10 px gap.
const ROWS: PhotoBox[] = [0, 0, 110, 110, 220, 220].map((top, i) => ({ top, left: (i % 2) * 110, width: 100, height: 100 }));

/** Where the virtualizer puts each chunk: the sum of the sizes before it. */
function starts(chunks: PhotoChunk[]): number[] {
	let start = 0;
	return chunks.map((c) => {
		const s = start;
		start += c.size;
		return s;
	});
}

function chunksOf(boxes: PhotoBox[]): PhotoChunk[] {
	return buildPhotoChunks(boxes, [{ bucketId: "all", label: "", startIndex: 0, count: boxes.length }], false, []);
}

describe("buildPhotoChunks virtualizer sizes", () => {
	it("places every masonry chunk at its own top", () => {
		const chunks = chunksOf(MASONRY);
		expect(chunks.map((c) => c.tileCount)).toEqual([2, 1, 1, 1, 1]);
		expect(starts(chunks)).toEqual(chunks.map((c) => c.top));
		// The last chunk ends at the bottom of the layout, not further down.
		expect(chunks.reduce((sum, c) => sum + c.size, 0)).toBe(500);
	});

	it("records how far down masonry tiles reach", () => {
		expect(chunksOf(MASONRY).map((c) => c.reach)).toEqual([400, 400, 400, 400, 500]);
	});

	it("keeps row layouts at one row plus gap per chunk", () => {
		const chunks = chunksOf(ROWS);
		expect(chunks.map((c) => c.size)).toEqual([110, 110, 100]);
		expect(starts(chunks)).toEqual([0, 110, 220]);
	});

	it("places every masonry chunk of a loaded timeline bucket at its own top", () => {
		const chunks = buildTimelineChunks(
			MASONRY,
			[{ bucketId: "d", label: "D", startIndex: 0, count: MASONRY.length, loaded: true, top: 0, height: 500 }],
			false,
		);
		expect(starts(chunks)).toEqual(chunks.map((c) => c.top));
	});
});

describe("overhangRange", () => {
	it("keeps a tall masonry tile mounted while it reaches the viewport", () => {
		// Viewport starts in chunk 3 (top 300), tile 1 of chunk 0 still shows until 400.
		expect(overhangRange([3, 4], 3, chunksOf(MASONRY))).toEqual([0, 1, 2, 3, 4]);
	});

	it("drops it once the viewport is past it", () => {
		expect(overhangRange([4], 4, chunksOf(MASONRY))).toEqual([4]);
	});

	it("leaves row layouts alone", () => {
		expect(overhangRange([2], 2, chunksOf(ROWS))).toEqual([2]);
	});

	it("passes an empty range through", () => {
		expect(overhangRange([], 0, [])).toEqual([]);
	});
});
