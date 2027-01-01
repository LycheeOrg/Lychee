/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import LandingConfig from "@/v8/views/admin/LandingConfig.vue";
import LandingBackgroundField from "@/v8/components/landing/LandingBackgroundField.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import SettingsService from "@/services/settings-service";

const BACKGROUNDS = [
	{ key: "landing_background_landscape_mode", value: "static" },
	{ key: "landing_background_landscape", value: "https://example.com/bg.jpg" },
	{ key: "landing_background_portrait_mode", value: "random" },
	{ key: "landing_background_portrait", value: "" },
];

vi.mock("@/services/settings-service", () => ({
	default: {
		getAll: vi.fn(() => Promise.resolve({ data: [{ cat: "Mod Welcome", configs: BACKGROUNDS }] })),
		setConfigs: vi.fn(() => Promise.resolve({ data: [] })),
	},
}));
vi.mock("@/services/init-service", () => ({ default: { fetchLandingData: vi.fn(() => Promise.resolve({ data: {} })) } }));
vi.mock("@/services/landing-link-service", () => ({ default: { list: vi.fn(() => Promise.resolve({ data: { landing_links: [] } })) } }));
vi.mock("@/services/landing-featured-item-service", () => ({
	default: { list: vi.fn(() => Promise.resolve({ data: { landing_featured_items: [] } })) },
}));
vi.mock("@/services/search-service", () => ({ default: { search: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/v8/composables/useConfirmDialog", () => ({ useConfirmDialog: () => ({ confirm: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@dayflow/blossom-color-picker-vue", () => ({ BlossomColorPicker: { template: "<div />" } }));

// Renders the settings tab, where the backgrounds and Save sit.
const tabsStub = { template: "<div><slot name='settings' /></div>" };

let wrapper: VueWrapper | undefined;

async function mountConfig() {
	wrapper = shallowMount(LandingConfig, {
		global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true, stubs: { UTabs: tabsStub, Tabs: tabsStub } },
	});
	await flushPromises();
	return wrapper;
}

function background(index: number) {
	return wrapper!.findAllComponents(LandingBackgroundField)[index];
}

async function save() {
	wrapper!
		.findAllComponents({ name: "Button" })
		.find((button) => button.props("label") === "landing_config.save")!
		.vm.$emit("click");
	await flushPromises();
}

function sentKeys(call: number): string[] {
	return vi.mocked(SettingsService.setConfigs).mock.calls[call][0].configs.map((config) => config.key);
}

describe("v8 LandingConfig backgrounds on Save (Feature 146, FR-146-08)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_init = true;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("sends no background and no mode while both are unchanged", async () => {
		await mountConfig();
		await save();

		expect(sentKeys(0)).toContain("landing_layout");
		expect(sentKeys(0).filter((key) => key.startsWith("landing_background_"))).toEqual([]);
	});

	it("sends a changed background together with its mode, and only that one", async () => {
		await mountConfig();
		background(0).vm.$emit("update:value", "site:abcdefghijklmnopqrstuvwx.jpg");
		await save();

		expect(vi.mocked(SettingsService.setConfigs).mock.calls[0][0].configs).toEqual(
			expect.arrayContaining([
				{ key: "landing_background_landscape_mode", value: "static" },
				{ key: "landing_background_landscape", value: "site:abcdefghijklmnopqrstuvwx.jpg" },
			]),
		);
		expect(sentKeys(0)).not.toContain("landing_background_portrait_mode");
		expect(sentKeys(0)).not.toContain("landing_background_portrait");
	});

	it("sends a changed mode together with its background", async () => {
		await mountConfig();
		background(1).vm.$emit("update:mode", "latest_album_cover");
		await save();

		expect(vi.mocked(SettingsService.setConfigs).mock.calls[0][0].configs).toEqual(
			expect.arrayContaining([
				{ key: "landing_background_portrait_mode", value: "latest_album_cover" },
				{ key: "landing_background_portrait", value: "" },
			]),
		);
		expect(sentKeys(0)).not.toContain("landing_background_landscape");
	});

	it("takes a saved background as loaded", async () => {
		await mountConfig();
		background(0).vm.$emit("update:value", "https://example.com/other.jpg");
		await save();
		await save();

		expect(sentKeys(0)).toContain("landing_background_landscape");
		expect(sentKeys(1).filter((key) => key.startsWith("landing_background_"))).toEqual([]);
	});
});
