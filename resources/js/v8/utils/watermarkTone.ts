/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/** Mean Rec. 709 luma of the pixels, 0 (black) … 100 (white); alpha is ignored, as on the server (FR-140-03). */
export function meanLuma(data: ImageData): number {
	const px = data.data;
	let sum = 0;
	for (let i = 0; i < px.length; i += 4) {
		sum += 0.2126 * px[i] + 0.7152 * px[i + 1] + 0.0722 * px[i + 2];
	}
	return (sum / (px.length / 4) / 255) * 100;
}

/** Dark only when the luma is strictly above the threshold; no value gives light (FR-140-04). */
export function chooseTone(luma: number | null, threshold: number): "light" | "dark" {
	return luma !== null && luma > threshold ? "dark" : "light";
}
