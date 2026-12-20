/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { mount } from "@vue/test-utils";

vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("@/services/settings-service", () => ({ default: { setConfigs: vi.fn(() => Promise.resolve()) } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

import KeybindingsHelp from "@/v7/components/modals/KeybindingsHelp.vue";

const dialog = { template: '<div><slot name="container" :close-callback="() => {}" /></div>' };
const dataTable = {
	props: ["value"],
	template: '<section><h3><slot name="header" /></h3><ul><li v-for="row in value" :key="row.action">{{ row.action }}</li></ul></section>',
};
const empty = { template: "<span />" };

/** The actions listed under the heading `header`. */
function actions(header: string): string[] {
	const wrapper = mount(KeybindingsHelp, {
		props: { visible: true },
		global: {
			stubs: { Dialog: dialog, DataTable: dataTable, Column: empty, Checkbox: empty, Button: empty },
			mocks: { $t: (key: string) => key },
		},
	});
	const section = wrapper.findAll("section").find((s) => s.find("h3").text() === header);
	return section?.findAll("li").map((li) => li.text()) ?? [];
}

beforeEach(() => {
	setActivePinia(createPinia());
});

describe("KeybindingsHelp (v7) Space rows", () => {
	it("lists Space as the slideshow in the photo list only: in the album grid it clears the selection", () => {
		expect(actions("dialogs.keybindings.album")).not.toContain("dialogs.keybindings.slideshow");
		expect(actions("dialogs.keybindings.photo")).toContain("dialogs.keybindings.slideshow");
	});
});
