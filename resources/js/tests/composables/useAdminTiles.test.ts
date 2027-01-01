/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { useAdminTiles } from "@/composables/useAdminTiles";
import Constants from "@/services/constants";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/** The v7 admin dashboard has no AI Vision tile: People and the NSFW classifier pages are v8 only. */
describe("useAdminTiles (v7)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("has no face maintenance tile, even for an admin with face recognition enabled", () => {
		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_face_recognition_enabled = true;
		const globalRightsStore = useGlobalRightsStore();
		globalRightsStore.rights = { settings: { can_edit: true } } as unknown as App.Http.Resources.Rights.GlobalRightsResource;

		const tiles = useAdminTiles(lycheeStore, globalRightsStore);

		expect(tiles.map((tile) => tile.key)).not.toContain("faces");
		expect(tiles.map((tile) => tile.to)).not.toContain("/admin/maintenance/faces");
	});

	it("has no NSFW classifier tile, even for an admin with the classifier enabled", () => {
		const globalRightsStore = useGlobalRightsStore();
		globalRightsStore.rights = {
			settings: { can_edit: true },
			modules: { is_nsfw_classifier_enabled: true },
		} as unknown as App.Http.Resources.Rights.GlobalRightsResource;

		const tiles = useAdminTiles(useLycheeStateStore(), globalRightsStore);

		expect(tiles.map((tile) => tile.key)).not.toContain("nsfw-config");
		expect(tiles.map((tile) => tile.to)).not.toContain("/admin/nsfw-config");
	});

	it.each([
		["", "/Logs"],
		["https://example.com", "https://example.com/Logs"],
		["https://example.com/Lychee", "https://example.com/Lychee/Logs"],
	])("opens the log viewer at %s/Logs", (baseUrl, expected) => {
		const originalBaseUrl = Constants.BASE_URL;
		try {
			Constants.BASE_URL = baseUrl;
			const tiles = useAdminTiles(useLycheeStateStore(), useGlobalRightsStore());
			expect(tiles.find((tile) => tile.key === "logs")).toMatchObject({ to: expected, isExternal: true });
		} finally {
			Constants.BASE_URL = originalBaseUrl;
		}
	});

	it("links to the log viewer only when it is enabled", () => {
		const lycheeStore = useLycheeStateStore();
		const globalRightsStore = useGlobalRightsStore();
		globalRightsStore.rights = { settings: { can_see_logs: true } } as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		const logs = () => useAdminTiles(lycheeStore, globalRightsStore).find((tile) => tile.key === "logs")!;

		lycheeStore.is_log_viewer_enabled = false;
		expect(logs().visible.value).toBe(false);

		lycheeStore.is_log_viewer_enabled = true;
		expect(logs().visible.value).toBe(true);
	});
});
