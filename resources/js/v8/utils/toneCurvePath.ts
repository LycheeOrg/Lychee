/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

export type ToneCurvePoint = { input: number; output: number };

/** Rounded to two decimals: enough for a 255-unit chart, short paths. */
function round(value: number): number {
	return Math.round(value * 100) / 100;
}

/**
 * Tangents of a monotone cubic Hermite spline (Fritsch–Carlson): the curve
 * passes through every point and never overshoots between two of them, so a
 * tone curve stays within the chart and flat at its peaks.
 */
function tangents(x: number[], y: number[]): number[] {
	const n = x.length;
	const slopes = Array.from({ length: n - 1 }, (_, k) => (y[k + 1] - y[k]) / (x[k + 1] - x[k]));
	const m = Array.from({ length: n }, (_, k) => {
		if (k === 0) {
			return slopes[0];
		}
		if (k === n - 1) {
			return slopes[n - 2];
		}
		return slopes[k - 1] * slopes[k] <= 0 ? 0 : (slopes[k - 1] + slopes[k]) / 2;
	});

	slopes.forEach((slope, k) => {
		if (slope === 0) {
			m[k] = 0;
			m[k + 1] = 0;
			return;
		}
		const a = m[k] / slope;
		const b = m[k + 1] / slope;
		const length = a * a + b * b;
		if (length > 9) {
			const t = 3 / Math.sqrt(length);
			m[k] = t * a * slope;
			m[k + 1] = t * b * slope;
		}
	});

	return m;
}

/**
 * An SVG path through the points of a tone curve (0–`size` on both axes,
 * output upwards), each segment a cubic Bézier of a monotone spline
 * (Feature 131: smooth, as Lightroom draws it). Empty with fewer than two
 * distinct inputs.
 */
export function smoothCurvePath(points: ToneCurvePoint[], size = 255): string {
	const sorted = [...points].sort((p, q) => p.input - q.input).filter((p, i, all) => i === 0 || p.input !== all[i - 1].input);
	if (sorted.length < 2) {
		return "";
	}

	const x = sorted.map((p) => p.input);
	const y = sorted.map((p) => p.output);
	const m = tangents(x, y);
	const flip = (value: number) => round(size - value);

	const segments = x.slice(0, -1).map((x0, k) => {
		const h = x[k + 1] - x0;
		const c1 = `${round(x0 + h / 3)} ${flip(y[k] + (m[k] * h) / 3)}`;
		const c2 = `${round(x[k + 1] - h / 3)} ${flip(y[k + 1] - (m[k + 1] * h) / 3)}`;
		return `C${c1}, ${c2}, ${round(x[k + 1])} ${flip(y[k + 1])}`;
	});

	return `M${round(x[0])} ${flip(y[0])} ${segments.join(" ")}`;
}
