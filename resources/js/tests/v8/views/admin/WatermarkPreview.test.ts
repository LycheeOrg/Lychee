/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import WatermarkPreview from "@/v8/views/admin/WatermarkPreview.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import SettingsService from "@/services/settings-service";

vi.mock("@/services/settings-service", () => ({
	default: {
		getAll: vi.fn(() => Promise.resolve({ data: [{ cat: "Mod Watermarker", configs: [{ key: "watermark_photo_id", value: "watermark" }] }] })),
		setConfigs: vi.fn(() => Promise.resolve({ data: [] })),
	},
}));
vi.mock("@/services/moderation-service", () => ({
	default: { getPhoto: vi.fn((id: string) => Promise.resolve({ data: { size_variants: { original: { url: `/uploads/${id}.jxl` } } } })) },
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

function mountPreview() {
	return shallowMount(WatermarkPreview, {
		global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true },
	});
}

describe("v8 WatermarkPreview", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_se_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("draws the original of the watermark photo", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/watermark.jxl");
		expect(wrapper.text()).not.toContain("watermark.preview.watermark_load_error");
	});

	it("reports the load error instead of a broken image when the browser cannot decode it", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		await wrapper.find('img[alt="Watermark"]').trigger("error");

		expect(wrapper.find('img[alt="Watermark"]').exists()).toBe(false);
		expect(wrapper.text()).toContain("watermark.preview.watermark_load_error");
	});
});

/** Loads the given Watermarker settings on mount. */
function withSettings(values: Record<string, string>) {
	const configs = Object.entries(values).map(([key, value]) => ({ key, value }));
	vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: [{ cat: "Mod Watermarker", configs }] } as never);
}

function buttonLabelled(wrapper: VueWrapper, label: string) {
	return wrapper.findAllComponents({ name: "Button" }).find((button) => button.props("label") === label || button.text() === label)!;
}

function sentConfigs(call: number) {
	return vi.mocked(SettingsService.setConfigs).mock.calls[call][0].configs;
}

const DARK_ON = { watermark_photo_id: "light", watermark_photo_id_dark: "dark", watermark_auto_color: "1", watermark_dark_threshold: "55" };

describe("v8 WatermarkPreview light/dark (Feature 140, FR-140-10, S-140-13)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_se_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("sends no dark id while it is unchanged", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();

		buttonLabelled(wrapper, "watermark.preview.save").vm.$emit("click");
		await flushPromises();

		expect(sentConfigs(0).map((config) => config.key)).not.toContain("watermark_photo_id_dark");
		expect(sentConfigs(0)).toContainEqual({ key: "watermark_photo_id", value: "light" });
	});

	it("sends the dark id once it changed, and only then", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();

		wrapper.findAllComponents({ name: "Input" })[1].vm.$emit("update:modelValue", " other ");
		buttonLabelled(wrapper, "watermark.preview.save").vm.$emit("click");
		await flushPromises();
		buttonLabelled(wrapper, "watermark.preview.save").vm.$emit("click");
		await flushPromises();

		expect(sentConfigs(0)).toContainEqual({ key: "watermark_photo_id_dark", value: "other" });
		expect(sentConfigs(1).map((config) => config.key)).not.toContain("watermark_photo_id_dark");
	});

	it("shows no switch while auto colour is off", async () => {
		withSettings({ ...DARK_ON, watermark_auto_color: "0" });
		const wrapper = mountPreview();
		await flushPromises();

		expect(wrapper.text()).not.toContain("watermark.preview.tone_options.dark");
		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/light.jxl");
	});

	it("shows the image Light and Dark select", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();

		expect(buttonLabelled(wrapper, "watermark.preview.tone_options.auto").attributes("aria-pressed")).toBe("true");
		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/light.jxl");

		await buttonLabelled(wrapper, "watermark.preview.tone_options.dark").vm.$emit("click");
		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/dark.jxl");

		await buttonLabelled(wrapper, "watermark.preview.tone_options.light").vm.$emit("click");
		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/light.jxl");
	});

	it("shows the light image and the message when the photo cannot be read", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();

		wrapper.findAllComponents({ name: "Input" })[2].vm.$emit("update:modelValue", "photo");
		wrapper
			.findAllComponents({ name: "Button" })
			.filter((button) => button.props("icon") === "lucide:refresh-cw")[2]
			.vm.$emit("click");
		await flushPromises();
		await wrapper.find('img[alt="Preview background"]').trigger("load");

		expect(wrapper.text()).toContain("watermark.preview.brightness_unavailable");
		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/light.jxl");
	});
});
