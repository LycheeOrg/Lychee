/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { smoothCurvePath } from "@/v8/utils/toneCurvePath";

/** Feature 131 (owner 2026-12-13): the tone curve is drawn smooth, not as straight segments. */

/** The numbers of a path, as [command, ...coordinates] groups. */
function parse(d: string): (string | number)[][] {
	return [...d.matchAll(/([MC])([^MC]*)/g)].map(([, cmd, args]) => [cmd, ...args.trim().split(/[ ,]+/).map(Number)]);
}

describe("smoothCurvePath", () => {
	it("moves to the first point and draws one cubic per segment, y flipped", () => {
		const d = smoothCurvePath([
			{ input: 0, output: 0 },
			{ input: 128, output: 150 },
			{ input: 255, output: 255 },
		]);
		const parts = parse(d);

		expect(parts[0]).toEqual(["M", 0, 255]);
		expect(parts.filter((p) => p[0] === "C")).toHaveLength(2);
		expect(parts.at(-1)?.slice(-2)).toEqual([255, 0]);
	});

	it("never overshoots: every control point stays within its segment's outputs", () => {
		const points = [
			{ input: 0, output: 27 },
			{ input: 64, output: 40 },
			{ input: 128, output: 140 },
			{ input: 192, output: 230 },
			{ input: 255, output: 253 },
		];
		const parts = parse(smoothCurvePath(points)).filter((p) => p[0] === "C");

		parts.forEach((p, i) => {
			const [low, high] = [255 - points[i + 1].output, 255 - points[i].output];
			for (const y of [p[2], p[4]] as number[]) {
				expect(y).toBeGreaterThanOrEqual(low - 1e-9);
				expect(y).toBeLessThanOrEqual(high + 1e-9);
			}
		});
	});

	it("flattens at a peak instead of shooting past it", () => {
		const parts = parse(
			smoothCurvePath([
				{ input: 0, output: 0 },
				{ input: 128, output: 255 },
				{ input: 255, output: 0 },
			]),
		).filter((p) => p[0] === "C");

		// Both handles at the peak are horizontal (y of the peak, flipped: 0).
		expect(parts[0][4]).toBe(0);
		expect(parts[1][2]).toBe(0);
	});

	it("sorts the points and ignores fewer than two", () => {
		expect(smoothCurvePath([{ input: 10, output: 10 }])).toBe("");
		const d = smoothCurvePath([
			{ input: 255, output: 255 },
			{ input: 0, output: 0 },
		]);
		expect(parse(d)[0]).toEqual(["M", 0, 255]);
	});
});
