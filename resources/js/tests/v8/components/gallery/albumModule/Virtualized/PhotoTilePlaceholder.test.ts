/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import grid from "@/v8/components/gallery/albumModule/Virtualized/PhotoThumbVirtual.vue?raw";
import list from "@/v8/components/gallery/albumModule/Virtualized/PhotoListItemVirtual.vue?raw";

/**
 * Feature 124 (FR-124-09): both photo tiles draw the blurred placeholder
 * under their `Thumb`, as the v7 tile did, and drop it once the image loads
 * or gives up.
 */
describe.each([
	["grid tile", grid],
	["list item", list],
])("%s placeholder layer", (_name, source) => {
	const placeholder = source.match(/<img\b[^>]*placeholderSrc[^>]*>/)?.[0] ?? "";
	const thumb = source.match(/<Thumb\b[^>]*>/)?.[0] ?? "";

	it("renders the placeholder blurred, covering the tile", () => {
		expect(placeholder).toContain('v-if="hasPlaceholder"');
		expect(placeholder).toContain("blur-md");
		expect(placeholder).toContain("object-cover");
	});

	it("fades it out once the image has settled", () => {
		expect(placeholder).toMatch(/isPlaceholderVisible \? 'opacity-100' : 'opacity-0'/);
	});

	it("puts the placeholder under the image", () => {
		expect(source.indexOf(placeholder)).toBeLessThan(source.indexOf(thumb));
	});

	it("lets Thumb hide its icon and report when the image settles", () => {
		expect(thumb).toContain(':blank-while-loading="hasPlaceholder"');
		expect(thumb).toContain('@loaded="settle"');
		expect(thumb).toContain('@failed="settle"');
	});
});
