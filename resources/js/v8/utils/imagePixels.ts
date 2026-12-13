/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 132, UI-132-01 (Q-132-12 A): the RGBA pixels of an image, scaled
 * down to at most `maxSize` on its longest side, or `null` when the browser
 * cannot read it (load error, a remote disk without CORS headers).
 */
export async function readPixels(url: string, maxSize: number): Promise<Uint8ClampedArray | null> {
	try {
		const image = new Image();
		image.crossOrigin = "anonymous";
		image.src = url;
		await image.decode();

		const ratio = Math.min(1, maxSize / Math.max(image.naturalWidth, image.naturalHeight));
		const width = Math.max(1, Math.round(image.naturalWidth * ratio));
		const height = Math.max(1, Math.round(image.naturalHeight * ratio));
		const canvas = document.createElement("canvas");
		canvas.width = width;
		canvas.height = height;
		const context = canvas.getContext("2d", { willReadFrequently: true });
		if (context === null) {
			return null;
		}
		context.drawImage(image, 0, 0, width, height);
		return context.getImageData(0, 0, width, height).data;
	} catch {
		return null;
	}
}
