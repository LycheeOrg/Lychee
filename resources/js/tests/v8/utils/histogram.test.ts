/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { HISTOGRAM_REGIONS, areaPath, combined, countChannels, histogramScale, regionAt, smoothBins } from "@/v8/utils/histogram";

/** Feature 131, UI-131-01 (Q-131-12 A, Q-131-14 A): the drawer's histogram, computed in the browser. */

/** RGBA pixels from [r, g, b] triples. */
function pixels(...rgb: [number, number, number][]): Uint8ClampedArray {
	return new Uint8ClampedArray(rgb.flatMap(([r, g, b]) => [r, g, b, 255]));
}

describe("countChannels", () => {
	it("counts every pixel once per channel, at its level", () => {
		const h = countChannels(pixels([0, 128, 255], [0, 10, 255], [7, 128, 3]));

		expect([h.red.length, h.green.length, h.blue.length]).toEqual([256, 256, 256]);
		expect([h.red[0], h.red[7]]).toEqual([2, 1]);
		expect([h.green[128], h.green[10]]).toEqual([2, 1]);
		expect([h.blue[255], h.blue[3]]).toEqual([2, 1]);
		expect(h.red.reduce((a, b) => a + b, 0)).toBe(3);
	});
});

describe("smoothBins", () => {
	it("spreads a spike over its neighbours and keeps the total away from the edges", () => {
		const bins = new Uint32Array(256);
		bins[100] = 9;
		const smooth = smoothBins(bins);

		expect(smooth.slice(98, 103)).toEqual([1, 2, 3, 2, 1]);
		expect(smooth.reduce((a, b) => a + b, 0)).toBe(9);
	});
});

describe("histogramScale", () => {
	it("scales on the levels 1–254 of every channel, ignoring a spike at pure black or white", () => {
		const a = Array.from({ length: 256 }, () => 1);
		const b = Array.from({ length: 256 }, () => 1);
		a[0] = 1000;
		b[255] = 500;
		b[42] = 8;

		expect(histogramScale(a, b)).toBe(8);
	});

	it("never scales on zero", () => {
		expect(histogramScale(Array.from({ length: 256 }, () => 0))).toBe(1);
	});
});

describe("areaPath", () => {
	it("closes an area from the baseline, each level at its x, cut at the top", () => {
		const bins = Array.from({ length: 256 }, () => 0);
		bins[1] = 5;
		bins[2] = 10;
		bins[3] = 20;
		const d = areaPath(bins, 10, 100);

		expect(d.startsWith("M0 100 L0 100 L1 50 L2 0 L3 0 L4 100")).toBe(true);
		expect(d.endsWith("L255 100 Z")).toBe(true);
	});
});

describe("combined", () => {
	it("adds the three channels level by level", () => {
		const h = countChannels(pixels([1, 1, 2]));

		expect(combined(h).slice(0, 3)).toEqual([0, 2, 1]);
	});
});

describe("histogram regions", () => {
	it("splits the 256 levels into Blacks, Shadows, Exposure, Highlights and Whites, back to back", () => {
		expect(HISTOGRAM_REGIONS.map((r) => r.key)).toEqual(["blacks", "shadows", "exposure", "highlights", "whites"]);
		expect(HISTOGRAM_REGIONS[0].from).toBe(0);
		expect(HISTOGRAM_REGIONS.at(-1)?.to).toBe(255);
		HISTOGRAM_REGIONS.slice(1).forEach((region, i) => expect(region.from).toBe(HISTOGRAM_REGIONS[i].to + 1));
	});

	it("finds the region of a level, clamping out-of-range levels", () => {
		expect([0, 25, 26, 128, 200, 255].map(regionAt)).toEqual(["blacks", "blacks", "shadows", "exposure", "highlights", "whites"]);
		expect([-5, 300].map(regionAt)).toEqual(["blacks", "whites"]);
	});
});
