/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import ConfirmSave from "@/v8/components/settings/ConfirmSave.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { stubs } from "./settingsStubs";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/services/settings-service", () => ({ default: { init: vi.fn(() => new Promise(() => {})) } }));

function saveButton(isSaving?: boolean) {
	const wrapper = mount(ConfirmSave, {
		props: {
			isSaveVisible: true,
			hasExperts: false,
			isCollapsed: false,
			areAllSettingsEnabled: false,
			...(isSaving === undefined ? {} : { isSaving }),
		},
		global: { mocks: { $t: (key: string) => key }, stubs: { ...stubs, RouterLink: true } },
	});
	return wrapper.findAll("button").find((b) => b.text() === "settings.all.save")!;
}

describe("ConfirmSave", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows Save loading and disabled while the page writes (FR-139-18, S-139-30)", () => {
		const button = saveButton(true);

		expect(button.attributes("data-loading")).toBe("true");
		expect(button.attributes("disabled")).toBeDefined();
	});

	it("drops the spacers that align the toolbar with the sidebar while searching (FR-139-09)", () => {
		const spacers = (isSearching?: boolean) =>
			mount(ConfirmSave, {
				props: {
					isSaveVisible: false,
					hasExperts: true,
					isCollapsed: false,
					areAllSettingsEnabled: false,
					...(isSearching === undefined ? {} : { isSearching }),
				},
				global: { mocks: { $t: (key: string) => key }, stubs: { ...stubs, RouterLink: true } },
			}).findAll("div.shrink-0");

		expect(spacers(true)).toHaveLength(0);
		expect(spacers(false)).toHaveLength(2);
		expect(spacers()).toHaveLength(2);
	});

	it("toggles Old settings style with a named button that tells its state", async () => {
		const wrapper = mount(ConfirmSave, {
			props: { isSaveVisible: false, hasExperts: true, isCollapsed: false, areAllSettingsEnabled: false },
			global: { mocks: { $t: (key: string) => key }, stubs: { ...stubs, RouterLink: true } },
		});
		const toggle = wrapper.find("button[aria-pressed]");

		expect(toggle.exists()).toBe(true);
		expect(toggle.attributes("type")).toBe("button");
		expect(toggle.attributes("aria-label")).toBe("settings.all.old_setting_style");
		expect(toggle.attributes("aria-pressed")).toBe("false");

		await toggle.trigger("click");

		expect(useLycheeStateStore().is_old_style).toBe(true);
		expect(toggle.attributes("aria-pressed")).toBe("true");
	});

	it("keeps Save enabled otherwise", () => {
		for (const button of [saveButton(false), saveButton()]) {
			expect(button.attributes("data-loading")).toBeUndefined();
			expect(button.attributes("disabled")).toBeUndefined();
		}
	});
});
