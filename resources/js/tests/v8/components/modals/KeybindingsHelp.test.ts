/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { mount } from "@vue/test-utils";
import { nextTick } from "vue";

vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/services/settings-service", () => ({ default: { setConfigs: vi.fn(() => Promise.resolve()) } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

import KeybindingsHelp from "@/v8/components/modals/KeybindingsHelp.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";

const modal = { props: ["open"], template: '<div v-if="open"><slot name="body" /></div>' };
const table = { props: ["data"], template: '<ul><li v-for="row in data" :key="row.action">{{ row.action }}</li></ul>' };
const empty = { template: "<span />" };

function mountHelp(only?: string) {
	return mount(KeybindingsHelp, {
		props: { open: true, only },
		global: {
			// Nuxt UI components resolve with and without their `U` prefix, so both names are stubbed.
			stubs: { Modal: modal, UModal: modal, Table: table, UTable: table, Checkbox: empty, UCheckbox: empty, Kbd: empty, UKbd: empty },
			mocks: { $t: (key: string) => key },
		},
	});
}

function actions(only?: string): string[] {
	return mountHelp(only)
		.findAll("li")
		.map((li) => li.text());
}

beforeEach(() => {
	setActivePinia(createPinia());
});

describe("KeybindingsHelp culling rows (Feature 129, FR-129-12, FR-129-21)", () => {
	it("lists the culling keys with Pro and culling on", () => {
		const store = useLycheeStateStore();
		store.is_pro_enabled = true;
		store.is_culling_enabled = true;

		expect(actions()).toContain("dialogs.keybindings.pick");
	});

	it("leaves them out while culling is off, Pro or not", () => {
		const store = useLycheeStateStore();
		store.is_pro_enabled = true;
		store.is_culling_enabled = false;

		expect(actions()).not.toContain("dialogs.keybindings.pick");
	});

	it("leaves them out without Pro", () => {
		const store = useLycheeStateStore();
		store.is_pro_enabled = false;
		store.is_culling_enabled = true;

		expect(actions()).not.toContain("dialogs.keybindings.pick");
	});

	it("lists the Caps Lock advance, which rating keys use too, Pro or not", () => {
		const store = useLycheeStateStore();
		store.is_pro_enabled = false;
		store.is_culling_enabled = false;

		expect(actions()).toContain("dialogs.keybindings.caps_lock_advance");
	});
});

describe("KeybindingsHelp Lightroom row (Feature 132, FR-132-13, FR-132-19)", () => {
	it("lists d on SE instances and in the SE preview, not otherwise", () => {
		const store = useLycheeStateStore();
		store.is_se_enabled = false;
		store.is_se_preview_enabled = false;
		expect(actions()).not.toContain("dialogs.keybindings.lightroom");

		store.is_se_preview_enabled = true;
		expect(actions()).toContain("dialogs.keybindings.lightroom");

		store.is_se_preview_enabled = false;
		store.is_se_enabled = true;
		expect(actions()).toContain("dialogs.keybindings.lightroom");
	});
});

describe("KeybindingsHelp comments row (Feature 133, D11)", () => {
	it("lists c in the album and photo lists where comments exist (Pro with comments on), not otherwise", () => {
		const store = useLycheeStateStore();
		store.is_comments_enabled = false;
		expect(actions()).not.toContain("dialogs.keybindings.toggle_comments");

		store.is_comments_enabled = true;
		expect(actions().filter((action) => action === "dialogs.keybindings.toggle_comments")).toHaveLength(2);
	});

	// The help can mount before the instance settings arrive.
	it("adds the rows once the settings turn comments on", async () => {
		const store = useLycheeStateStore();
		store.is_comments_enabled = false;
		const wrapper = mountHelp();

		store.is_comments_enabled = true;
		await nextTick();

		expect(wrapper.findAll("li").filter((li) => li.text() === "dialogs.keybindings.toggle_comments")).toHaveLength(2);
	});
});

describe("KeybindingsHelp section headings", () => {
	function headings(only?: string): string[] {
		const wrapper = mount(KeybindingsHelp, {
			props: { open: true, only },
			global: {
				stubs: { Modal: modal, UModal: modal, Table: table, UTable: table, Checkbox: empty, UCheckbox: empty, Kbd: empty, UKbd: empty },
				mocks: { $t: (key: string) => key },
			},
		});
		return wrapper.findAll("h3").map((h) => h.text());
	}

	it("titles each table of keys", () => {
		expect(headings()).toEqual([
			"dialogs.keybindings.side_wide",
			"dialogs.keybindings.albums",
			"dialogs.keybindings.album",
			"dialogs.keybindings.photo",
		]);
	});

	it("titles the single section it is limited to", () => {
		expect(headings("quick_naming")).toEqual(["dialogs.keybindings.quick_naming"]);
	});
});

describe("KeybindingsHelp Space rows", () => {
	it("lists Space as the slideshow in the photo list only: in the album grid it clears the selection", () => {
		expect(actions("album")).not.toContain("dialogs.keybindings.slideshow");
		expect(actions("photo")).toContain("dialogs.keybindings.slideshow");
	});
});
