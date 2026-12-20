/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import type { RouteLocationNormalizedLoadedGeneric } from "vue-router";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

import { useLeftMenu } from "@/v8/composables/contextMenus/leftMenu";
import { useFavouriteStore } from "@/stores/FavouriteState";
import { useGlobalRightsStore } from "@/stores/GlobalRightsState";
import { useLeftMenuStateStore } from "@/stores/LeftMenuState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

/** Labels of the main section (guests and users) and of the profile section (users only). */
function labels(user_id: number | null, is_insights_public_enabled: boolean): { main: string[]; profile: string[] } {
	const lycheeStore = useLycheeStateStore();
	lycheeStore.is_se_enabled = true;
	lycheeStore.is_insights_public_enabled = is_insights_public_enabled;
	const globalRightsStore = useGlobalRightsStore();
	globalRightsStore.rights = {
		settings: {},
		user_management: {},
		user: {},
		root_album: {},
		modules: {},
	} as unknown as App.Http.Resources.Rights.GlobalRightsResource;
	const userStore = useUserStore();
	userStore.user = { id: user_id } as unknown as App.Http.Resources.Models.UserResource;

	const { items, profileItems } = useLeftMenu(lycheeStore, useLeftMenuStateStore(), globalRightsStore, userStore, useFavouriteStore(), {
		name: "gallery",
	} as unknown as RouteLocationNormalizedLoadedGeneric);

	return { main: items.value.map((item) => String(item.label)), profile: profileItems.value.map((item) => String(item.label)) };
}

describe("v8 left menu: public insights (Feature 135, S-135-12)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("offers guests the public insights in the main section only while the page is enabled", () => {
		expect(labels(null, true).main).toContain("insights.public.title");
		expect(labels(null, false).main).not.toContain("insights.public.title");
	});

	it("offers logged-in users both pages", () => {
		const { main, profile } = labels(1, true);
		expect(main).toContain("insights.public.title");
		expect(profile).toContain("insights.title");
	});
});
