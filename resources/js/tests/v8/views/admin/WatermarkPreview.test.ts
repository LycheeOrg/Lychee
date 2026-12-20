/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import WatermarkPreview from "@/v8/views/admin/WatermarkPreview.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";

vi.mock("@/services/settings-service", () => ({
	default: {
		getAll: vi.fn(() => Promise.resolve({ data: [{ cat: "Mod Watermarker", configs: [{ key: "watermark_photo_id", value: "watermark" }] }] })),
	},
}));
vi.mock("@/services/moderation-service", () => ({
	default: { getPhoto: vi.fn(() => Promise.resolve({ data: { size_variants: { original: { url: "/uploads/watermark.jxl" } } } })) },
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
