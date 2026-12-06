/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it, vi } from "vite-plus/test";

vi.mock("@/v7/views/gallery-panels/Album.vue", () => ({ default: { name: "Album" } }));
vi.mock("@/v7/views/gallery-panels/Albums.vue", () => ({ default: { name: "Albums" } }));

import { routes } from "@/v7/router/routes";
import Placeholder from "@/v7/views/Placeholder.vue";

type LazyComponent = () => Promise<{ default: unknown }>;

/** v7 has no People or AI Vision pages: their routes show the "not available in this version" placeholder. */
describe("v7 routes", () => {
	it.each(["people", "person", "face-clusters", "face-quick-naming", "face-maintenance", "nsfw-config", "nsfw-findings"])(
		"renders %s with the placeholder",
		async (name) => {
			const route = routes.find((r) => r.name === name);

			expect(route).toBeDefined();
			const loaded = await (route!.component as LazyComponent)();
			expect(loaded.default).toBe(Placeholder);
		},
	);
});
