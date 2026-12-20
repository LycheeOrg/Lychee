/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import type { RouteLocationNormalizedLoadedGeneric } from "vue-router";
import { useAdminTiles } from "@/v8/composables/useAdminTiles";
import { useLeftMenu } from "@/v8/composables/contextMenus/leftMenu";
import { useFavouriteStore } from "@/stores/FavouriteState";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLeftMenuStateStore } from "@/stores/LeftMenuState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

/** "Show Logs" links to the log viewer, which LOG_VIEWER_ENABLED turns on (off by default). */
describe("v8 log viewer links", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useGlobalRightsStore().rights = {
			settings: { can_edit: true, can_see_diagnostics: true, can_see_logs: true, can_acess_user_groups: true },
			user_management: { can_edit: true },
			root_album: { can_upload: true },
			modules: {},
		} as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		useUserStore().user = { id: 1, username: "admin" } as unknown as App.Http.Resources.Models.UserResource;
	});

	it("shows the admin tile (and its Spotlight entry) only when the log viewer is enabled", () => {
		const lycheeStore = useLycheeStateStore();
		const logs = () => useAdminTiles(lycheeStore, useGlobalRightsStore()).find((tile) => tile.key === "logs")!;

		lycheeStore.is_log_viewer_enabled = false;
		expect(logs().visible.value).toBe(false);

		lycheeStore.is_log_viewer_enabled = true;
		expect(logs().visible.value).toBe(true);
	});

	it("lists Show Logs in the left menu only when the log viewer is enabled", () => {
		const lycheeStore = useLycheeStateStore();
		const logs = () => {
			const { adminItems } = useLeftMenu(lycheeStore, useLeftMenuStateStore(), useGlobalRightsStore(), useUserStore(), useFavouriteStore(), {
				name: "gallery",
			} as unknown as RouteLocationNormalizedLoadedGeneric);
			return adminItems.value.filter((item) => item.label === "left-menu.logs");
		};

		lycheeStore.is_log_viewer_enabled = false;
		expect(logs()).toHaveLength(0);

		lycheeStore.is_log_viewer_enabled = true;
		expect(logs()).toHaveLength(1);
	});
});
