/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { chooseTone, meanLuma } from "@/v8/utils/watermarkTone";

/** RGBA pixels as a canvas returns them. */
function pixels(...rgba: [number, number, number, number][]): ImageData {
	return { data: new Uint8ClampedArray(rgba.flat()), width: rgba.length, height: 1 } as unknown as ImageData;
}

describe("meanLuma (Feature 140, DO-140-07)", () => {
	it("reads white as 100 and black as 0", () => {
		expect(meanLuma(pixels([255, 255, 255, 255], [255, 255, 255, 255]))).toBeCloseTo(100);
		expect(meanLuma(pixels([0, 0, 0, 255], [0, 0, 0, 255]))).toBeCloseTo(0);
	});

	it("averages the Rec. 709 luma of every pixel", () => {
		expect(meanLuma(pixels([255, 255, 255, 255], [0, 0, 0, 255]))).toBeCloseTo(50);
		expect(meanLuma(pixels([255, 0, 0, 255]))).toBeCloseTo(21.26);
		expect(meanLuma(pixels([0, 255, 0, 255]))).toBeCloseTo(71.52);
		expect(meanLuma(pixels([0, 0, 255, 255]))).toBeCloseTo(7.22);
	});

	it("ignores alpha", () => {
		expect(meanLuma(pixels([255, 255, 255, 0]))).toBeCloseTo(100);
	});
});

describe("chooseTone (Feature 140, FR-140-10, S-140-05)", () => {
	it("picks dark only above the threshold", () => {
		expect(chooseTone(55.1, 55)).toBe("dark");
		expect(chooseTone(55, 55)).toBe("light");
		expect(chooseTone(54.9, 55)).toBe("light");
	});

	it("keeps the edges of the server rule", () => {
		expect(chooseTone(100, 100)).toBe("light");
		expect(chooseTone(0, 0)).toBe("light");
		expect(chooseTone(0.1, 0)).toBe("dark");
	});

	it("picks light without a value", () => {
		expect(chooseTone(null, 0)).toBe("light");
	});
});
