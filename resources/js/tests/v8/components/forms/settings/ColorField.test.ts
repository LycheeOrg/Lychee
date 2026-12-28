/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { nextTick } from "vue";
import ColorField from "@/v8/components/forms/settings/ColorField.vue";
import { useColorSchemeStore } from "@/stores/ColorSchemeState";
import { config, stubs } from "../../settings/settingsStubs";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
// The colour picker's Vue package imports its stylesheet, which Node cannot load.
vi.mock("@dayflow/blossom-color-picker-vue", () => ({ BlossomColorPicker: { template: "<span />" } }));

function mountField(value: string) {
	return mount(ColorField, {
		props: { config: config("neutral_color", "color", value) },
		global: { stubs, mocks: { $t: (key: string) => key } },
	});
}

describe("ColorField", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		document.body.dataset.colorScheme = "light";
		localStorage.clear();
	});

	it("follows the colour scheme while an empty neutral colour is untouched", async () => {
		const wrapper = mountField("");
		expect(wrapper.find("input").element.value).toBe("#62748E");

		useColorSchemeStore().browser_scheme = "dark";
		await nextTick();

		expect(wrapper.find("input").element.value).toBe("#71717B");
		expect(wrapper.find("[data-icon='lucide:circle-alert']").exists()).toBe(false);
	});

	it("keeps a saved neutral colour when the colour scheme changes", async () => {
		const wrapper = mountField("#123456");

		useColorSchemeStore().browser_scheme = "dark";
		await nextTick();

		expect(wrapper.find("input").element.value).toBe("#123456");
		expect(wrapper.find("[data-icon='lucide:circle-alert']").exists()).toBe(false);
	});
});
