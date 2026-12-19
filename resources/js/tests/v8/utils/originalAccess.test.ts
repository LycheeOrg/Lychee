/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { canAccessOriginalOf } from "@/v8/utils/originalAccess";

type Original = { url: string | null } | null;

function photoWith(original: Original): App.Http.Resources.Models.PhotoResource {
	return { size_variants: { original } } as unknown as App.Http.Resources.Models.PhotoResource;
}

const loaded = () => Promise.resolve(true);

describe("canAccessOriginalOf", () => {
	it("is true when a photo gives its original", async () => {
		expect(await canAccessOriginalOf([photoWith({ url: null }), photoWith({ url: "original.jpg" })], loaded)).toBe(true);
	});

	it("is false when every photo is downgraded", async () => {
		expect(await canAccessOriginalOf([photoWith({ url: null }), photoWith({ url: null })], loaded)).toBe(false);
	});

	it("loads the details of the photos before reading their original", async () => {
		// A SoA tile carries no size variants until its details are loaded.
		const tile = photoWith(null);
		const loadDetails = () => {
			tile.size_variants.original = { url: null } as App.Http.Resources.Models.SizeVariantResource;
			return Promise.resolve(true);
		};

		expect(await canAccessOriginalOf([tile], loadDetails)).toBe(false);
	});

	it("keeps the original when the details fail to load", async () => {
		expect(await canAccessOriginalOf([photoWith(null)], () => Promise.resolve(false))).toBe(true);
	});
});
