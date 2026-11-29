/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { resolveRenderedColors } from "@/v8/utils/renderedColors";

// jsdom has no canvas: this stand-in records the colours painted and reports, as
// the pixel's red channel, how many have been painted so far.
function stubCanvas(): string[] {
	const painted: string[] = [];
	let fillStyle = "";
	const context = {
		get fillStyle() {
			return fillStyle;
		},
		set fillStyle(value: string) {
			fillStyle = value;
		},
		fillRect: () => {
			if (fillStyle !== "transparent" && fillStyle !== "") {
				painted.push(fillStyle);
			}
		},
		getImageData: () => ({ data: [painted.length, 0, 0, 255] }),
	};
	vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue(context as unknown as CanvasRenderingContext2D);
	return painted;
}

function nestedPanel(): HTMLElement {
	const panel = document.createElement("div");
	panel.style.backgroundColor = "rgb(1, 2, 3)";
	const field = document.createElement("div");
	field.style.backgroundColor = "rgba(4, 5, 6, 0.5)";
	field.style.color = "rgb(7, 8, 9)";
	panel.appendChild(field);
	document.body.appendChild(panel);
	return field;
}

describe("resolveRenderedColors", () => {
	afterEach(() => {
		vi.restoreAllMocks();
		document.body.innerHTML = "";
	});

	it("paints the backgrounds outermost first, then the text colour", () => {
		const painted = stubCanvas();

		const colors = resolveRenderedColors(nestedPanel());

		// White base, <html>, <body> (both transparent), panel, field, then the text.
		expect(painted).toEqual(["#ffffff", "rgba(0, 0, 0, 0)", "rgba(0, 0, 0, 0)", "rgb(1, 2, 3)", "rgba(4, 5, 6, 0.5)", "rgb(7, 8, 9)"]);
		expect(colors).toEqual({ backgroundColor: "rgb(5, 0, 0)", color: "rgb(6, 0, 0)" });
	});

	it("falls back to the element's computed colours without a canvas", () => {
		vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue(null);

		expect(resolveRenderedColors(nestedPanel())).toEqual({ backgroundColor: "rgba(4, 5, 6, 0.5)", color: "rgb(7, 8, 9)" });
	});
});
