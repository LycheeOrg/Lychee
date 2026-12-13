/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 131, UI-131-01 (Q-131-12 A, Q-131-14 A): the histogram of a photo,
 * computed in the browser from the pixels of the image shown: 256 levels per
 * channel, drawn as Lightroom draws it.
 */

export type Histogram = { red: Uint32Array; green: Uint32Array; blue: Uint32Array };

const LEVELS = 256;
/** Lightroom-like smoothing of a raw 256-level count. */
const KERNEL = [1, 2, 3, 2, 1];
const KERNEL_SUM = 9;

/** Counts the RGBA pixels per level of each channel (alpha ignored). */
export function countChannels(pixels: ArrayLike<number>): Histogram {
	const red = new Uint32Array(LEVELS);
	const green = new Uint32Array(LEVELS);
	const blue = new Uint32Array(LEVELS);
	for (let i = 0; i < pixels.length; i += 4) {
		red[pixels[i]]++;
		green[pixels[i + 1]]++;
		blue[pixels[i + 2]]++;
	}
	return { red, green, blue };
}

/** Each level averaged with its two neighbours on each side (1 2 3 2 1). */
export function smoothBins(bins: ArrayLike<number>): number[] {
	return Array.from(
		{ length: bins.length },
		(_, i) =>
			KERNEL.reduce((sum, weight, k) => {
				const at = i + k - 2;
				return at < 0 || at >= bins.length ? sum : sum + bins[at] * weight;
			}, 0) / KERNEL_SUM,
	);
}

/**
 * The count drawn full height: the highest of the levels 1–254 over the
 * channels, so a spike at pure black or white does not flatten the rest
 * (it is cut at the top). Never 0.
 */
export function histogramScale(...channels: ArrayLike<number>[]): number {
	let max = 0;
	for (const bins of channels) {
		for (let i = 1; i < LEVELS - 1; i++) {
			max = Math.max(max, bins[i]);
		}
	}
	return Math.max(1, max);
}

function round(value: number): number {
	return Math.round(value * 100) / 100;
}

/** An SVG area: from the baseline, one point per level at x = level, cut at the top, back to the baseline. */
export function areaPath(bins: ArrayLike<number>, scale: number, height: number): string {
	const points = Array.from({ length: LEVELS }, (_, i) => `L${i} ${round(height - Math.min(1, bins[i] / scale) * height)}`);
	return `M0 ${height} ${points.join(" ")} L255 ${height} Z`;
}

/** The three channels added level by level (the grey histogram behind the "All" tone curve). */
export function combined(histogram: Histogram): number[] {
	return Array.from({ length: LEVELS }, (_, i) => histogram.red[i] + histogram.green[i] + histogram.blue[i]);
}

export type HistogramRegion = "blacks" | "shadows" | "exposure" | "highlights" | "whites";

/**
 * The regions of the histogram, as Lightroom names them, by level (owner
 * 2026-12-13); an approximation of Lightroom's split, back to back over 0–255.
 */
export const HISTOGRAM_REGIONS: { key: HistogramRegion; from: number; to: number }[] = [
	{ key: "blacks", from: 0, to: 25 },
	{ key: "shadows", from: 26, to: 84 },
	{ key: "exposure", from: 85, to: 170 },
	{ key: "highlights", from: 171, to: 229 },
	{ key: "whites", from: 230, to: 255 },
];

/** The region of a level, out-of-range levels clamped. */
export function regionAt(level: number): HistogramRegion {
	const clamped = Math.min(LEVELS - 1, Math.max(0, level));
	return (HISTOGRAM_REGIONS.find((region) => clamped <= region.to) ?? HISTOGRAM_REGIONS[HISTOGRAM_REGIONS.length - 1]).key;
}
