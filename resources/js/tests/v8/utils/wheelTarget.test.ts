/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it } from "vite-plus/test";
import { isInScrollingDrawer, SCROLLING_DRAWER_CLASS } from "@/v8/utils/wheelTarget";

/** Feature 132 (owner 2026-12-13): scrolling the Lightroom drawer never changes photo. */
describe("isInScrollingDrawer", () => {
	afterEach(() => {
		document.body.innerHTML = "";
	});

	it("is true inside the Lightroom drawer, deep or not", () => {
		document.body.innerHTML = '<div id="lychee_lightroom_container"><section><dl><dt id="deep">Exposure</dt></dl></section></div>';

		expect(isInScrollingDrawer(document.getElementById("lychee_lightroom_container"))).toBe(true);
		expect(isInScrollingDrawer(document.getElementById("deep"))).toBe(true);
	});

	// Feature 133: the photo's comments, on wide screens.
	it("is true inside the comments drawer", () => {
		document.body.innerHTML = '<div id="lychee_comments_container"><ul><li id="deep">Lovely light</li></ul></div>';

		expect(isInScrollingDrawer(document.getElementById("deep"))).toBe(true);
	});

	it("is true inside the drawer's mobile overlay, which carries the class but not the id", () => {
		document.body.innerHTML = `<div role="dialog" class="${SCROLLING_DRAWER_CLASS}"><dl><dt id="deep">Exposure</dt></dl></div>`;

		expect(isInScrollingDrawer(document.getElementById("deep"))).toBe(true);
	});

	it("is false on the photo and without a target", () => {
		document.body.innerHTML = '<div id="photo"></div><div id="lychee_lightroom_container"></div>';

		expect(isInScrollingDrawer(document.getElementById("photo"))).toBe(false);
		expect(isInScrollingDrawer(null)).toBe(false);
		expect(isInScrollingDrawer(window)).toBe(false);
	});
});
