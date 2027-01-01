/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { useAdminTiles } from "@/v8/composables/useAdminTiles";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLycheeStateStore } from "@/stores/LycheeState";

describe("v8 useAdminTiles", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("links to the Site images page after the landing page, for those who may edit the settings (Feature 146, FR-146-14)", () => {
		const globalRightsStore = useGlobalRightsStore();
		const tiles = () => useAdminTiles(useLycheeStateStore(), globalRightsStore);
		const keys = tiles().map((tile) => tile.key);

		expect(keys.indexOf("site-images")).toBe(keys.indexOf("landing-config") + 1);
		expect(tiles().find((tile) => tile.key === "site-images")).toMatchObject({
			group: "extensions",
			label: "settings.site_image.title",
			icon: "lucide:images",
			to: "/admin/site-images",
			isExternal: false,
		});

		globalRightsStore.rights = { settings: { can_edit: false } } as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		expect(tiles().find((tile) => tile.key === "site-images")!.visible.value).toBe(false);

		globalRightsStore.rights = { settings: { can_edit: true } } as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		expect(tiles().find((tile) => tile.key === "site-images")!.visible.value).toBe(true);
	});
});
