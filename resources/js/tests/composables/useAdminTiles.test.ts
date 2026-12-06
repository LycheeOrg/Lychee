/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { useAdminTiles } from "@/composables/useAdminTiles";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/** The v7 admin dashboard has no face maintenance tile: the People pages are v8 only. */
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
});
