/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { SCALES, curveTint, gauge, hueTrack, luminanceTrack, saturationTrack, wheelDot } from "@/v8/utils/lightroomScales";

/** Feature 132, UI-132-01 (owner 2026-12-13): the gauges, tracks and wheels of the Lightroom drawer. */

describe("gauge", () => {
	it("places the tick on the slider's range, its origin at the default", () => {
		expect(gauge(0.2, SCALES.ev)).toEqual({ position: 0.52, origin: 0.5, track: null });
		expect(gauge(-7, SCALES.bipolar)).toEqual({ position: 0.465, origin: 0.5, track: null });
		expect(gauge(40, SCALES.sharpening)).toEqual({ position: 0.2667, origin: 0, track: null });
		expect(gauge(110, SCALES.scale)).toEqual({ position: 0.6, origin: 0.5, track: null });
	});

	it("keeps the tick on the line for values out of range", () => {
		expect(gauge(150, SCALES.bipolar).position).toBe(1);
		expect(gauge(-300, SCALES.bipolar).position).toBe(0);
	});

	it("spreads Kelvin on a log scale", () => {
		expect(gauge(2000, SCALES.kelvin).position).toBe(0);
		expect(gauge(10000, SCALES.kelvin).position).toBe(0.5);
		expect(gauge(50000, SCALES.kelvin).position).toBe(1);
	});

	it("carries the coloured track it is given", () => {
		expect(gauge(13, SCALES.tint, "green-magenta").track).toBe("green-magenta");
	});
});

describe("tracks", () => {
	it("sweeps the hue across a colour's neighbours", () => {
		expect(hueTrack(0)).toMatch(/hsl\(330 .*hsl\(0 .*hsl\(30 /);
		expect(hueTrack(240)).toMatch(/hsl\(210 .*hsl\(240 .*hsl\(270 /);
	});

	it("runs saturation from grey to the colour and luminance from dark to light", () => {
		expect(saturationTrack(120)).toMatch(/hsl\(120 0% .*hsl\(120 [1-9]\d*% /);
		expect(luminanceTrack(60)).toMatch(/hsl\(60 \d+% 1\d%.*hsl\(60 \d+% 50%.*hsl\(60 \d+% 8\d%/);
	});
	it("keeps the HSL tracks muted, no colour above 60% saturation (owner 2026-12-13)", () => {
		const saturations = [hueTrack(0), saturationTrack(120), luminanceTrack(240)].flatMap((track) =>
			[...track.matchAll(/hsl\(\d+ (\d+)% /g)].map((m) => Number(m[1])),
		);

		expect(saturations.length).toBeGreaterThan(0);
		expect(Math.max(...saturations)).toBeLessThanOrEqual(60);
	});
});

describe("wheelDot", () => {
	it("puts red at 3 o'clock, hues counter-clockwise, saturation as the radius", () => {
		expect(wheelDot(0, 100)).toEqual({ x: 100, y: 50 });
		expect(wheelDot(90, 100)).toEqual({ x: 50, y: 0 });
		expect(wheelDot(180, 50)).toEqual({ x: 25, y: 50 });
		expect(wheelDot(270, 100)).toEqual({ x: 50, y: 100 });
		expect(wheelDot(283, 0)).toEqual({ x: 50, y: 50 });
	});
});

describe("curveTint", () => {
	it("tints a colour channel's graph, the colour top left and its complement bottom right", () => {
		expect(curveTint("red")).toMatch(/^linear-gradient\(to bottom right, hsl\(0 .*hsl\(180 /);
		expect(curveTint("green")).toMatch(/hsl\(120 .*hsl\(300 /);
		expect(curveTint("blue")).toMatch(/hsl\(240 .*hsl\(60 /);
	});

	it("leaves All neutral", () => {
		expect(curveTint("all")).toBeNull();
	});
});
