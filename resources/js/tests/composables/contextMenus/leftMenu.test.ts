/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import type { RouteLocationNormalizedLoadedGeneric } from "vue-router";
import { useLeftMenu, type MenyType } from "@/composables/contextMenus/leftMenu";
import { useFavouriteStore } from "@/stores/FavouriteState";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLeftMenuStateStore } from "@/stores/LeftMenuState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

/** The v7 left menu links to no People page: People and face maintenance are v8 only. */
function flatten(items: MenyType[]): MenyType[] {
	return items.flatMap((item) => ("items" in item ? [item, ...flatten(item.items)] : [item]));
}

describe("useLeftMenu (v7)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("links to neither People nor face maintenance, even for an admin with face recognition enabled", () => {
		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_face_recognition_enabled = true;
		const globalRightsStore = useGlobalRightsStore();
		globalRightsStore.rights = {
			settings: { can_edit: true, can_see_diagnostics: true, can_see_logs: true, can_acess_user_groups: true },
			user_management: { can_edit: true },
			root_album: { can_upload: true },
			modules: {},
		} as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		const userStore = useUserStore();
		userStore.user = { id: 1, username: "admin" } as unknown as App.Http.Resources.Models.UserResource;

		const { items } = useLeftMenu(lycheeStore, useLeftMenuStateStore(), globalRightsStore, userStore, useFavouriteStore(), {
			name: "gallery",
		} as unknown as RouteLocationNormalizedLoadedGeneric);

		const entries = flatten(items.value);
		expect(entries.length).toBeGreaterThan(0);
		expect(entries.map((item) => item.label)).not.toContain("people.title");
		expect(entries.map((item) => item.label)).not.toContain("maintenance.face_quality.title");
	});

	it("lists Show Logs only when the log viewer is enabled", () => {
		const lycheeStore = useLycheeStateStore();
		// Without the admin dashboard the menu lists the admin pages itself.
		lycheeStore.use_admin_dashboard = false;
		const globalRightsStore = useGlobalRightsStore();
		globalRightsStore.rights = {
			settings: { can_edit: true, can_see_diagnostics: true, can_see_logs: true, can_acess_user_groups: true },
			user_management: { can_edit: true },
			root_album: { can_upload: true },
			modules: {},
		} as unknown as App.Http.Resources.Rights.GlobalRightsResource;
		const userStore = useUserStore();
		userStore.user = { id: 1, username: "admin" } as unknown as App.Http.Resources.Models.UserResource;
		const logs = () => {
			const { items } = useLeftMenu(lycheeStore, useLeftMenuStateStore(), globalRightsStore, userStore, useFavouriteStore(), {
				name: "gallery",
			} as unknown as RouteLocationNormalizedLoadedGeneric);
			return flatten(items.value).filter((item) => item.label === "left-menu.logs");
		};

		lycheeStore.is_log_viewer_enabled = false;
		expect(logs()).toHaveLength(0);

		lycheeStore.is_log_viewer_enabled = true;
		expect(logs()).toHaveLength(1);
	});
});
