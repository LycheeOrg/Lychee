/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

export type RenderedColors = {
	backgroundColor: string;
	color: string;
};

/**
 * Resolves the colours an element is actually rendered with, as plain `rgb()`
 * strings, for consumers that cannot read this app's CSS (e.g. the Mollie card
 * fields, which live in Mollie's own cross-origin iframe).
 *
 * Neither the raw Nuxt UI custom properties (oklch, often `var()` chains) nor
 * the element's own computed `background-color` (usually transparent, sitting
 * on a translucent panel such as `bg-elevated/50`) describe what is on screen.
 * Painting every ancestor's background, outermost first, and then the text
 * colour onto a 1×1 canvas lets the browser do the compositing and the
 * colour-space conversion; the pixel read back is the visible colour.
 */
export function resolveRenderedColors(element: HTMLElement): RenderedColors {
	const style = getComputedStyle(element);
	const context = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
	if (context === null) {
		return { backgroundColor: style.backgroundColor, color: style.color };
	}

	// A page without any background is painted white by the browser.
	paint(context, "#ffffff");
	backgroundLayers(element).forEach((layer) => paint(context, layer));
	const backgroundColor = readPixel(context);
	paint(context, style.color);

	return { backgroundColor, color: readPixel(context) };
}

/** Computed background colours, from the root element down to `element`. */
function backgroundLayers(element: HTMLElement): string[] {
	const layers: string[] = [];
	for (let node: HTMLElement | null = element; node !== null; node = node.parentElement) {
		layers.unshift(getComputedStyle(node).backgroundColor);
	}
	return layers;
}

function paint(context: CanvasRenderingContext2D, color: string): void {
	// Canvas silently keeps the previous fillStyle for a value it cannot parse;
	// resetting first turns such a layer into a no-op instead of a repaint.
	context.fillStyle = "transparent";
	context.fillStyle = color;
	context.fillRect(0, 0, 1, 1);
}

function readPixel(context: CanvasRenderingContext2D): string {
	const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;
	return `rgb(${red}, ${green}, ${blue})`;
}
