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
import ModerationService from "@/services/moderation-service";
import SiteImageService from "@/v8/services/site-image-service";

vi.mock("@/services/settings-service", () => ({
	default: {
		getAll: vi.fn(() => Promise.resolve({ data: [] })),
		setConfigs: vi.fn(() => Promise.resolve({ data: [] })),
	},
}));
vi.mock("@/services/moderation-service", () => ({
	default: { getPhoto: vi.fn((id: string) => Promise.resolve({ data: { size_variants: { original: { url: `/uploads/${id}.png` } } } })) },
}));
vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const MARKER = "site:abcdefghijklmnopqrstuvwx.png";

/** `Settings::getAll` with the given watermark ids; a marker carries its `preview_url`. */
function settings(light: string, previewUrl: string | null = null) {
	return { data: [{ cat: "Mod Watermarker", configs: [{ key: "watermark_photo_id", value: light, preview_url: previewUrl }] }] } as never;
}

// Renders the trailing slot, where the upload button sits.
const inputStub = { name: "Input", props: ["modelValue"], emits: ["update:modelValue"], template: "<span><slot name='trailing' /></span>" };

let wrapper: VueWrapper | undefined;

async function mountPreview() {
	// The upload button is the real one, so a picked file goes through the mocked SiteImageService.
	wrapper = shallowMount(WatermarkPreview, {
		global: {
			mocks: { $t: (key: string) => key },
			renderStubDefaultSlot: true,
			stubs: { SiteImageUpload: false, UInput: inputStub, Input: inputStub },
		},
	});
	await flushPromises();
	return wrapper;
}

function lightInput() {
	return wrapper!.findAllComponents({ name: "Input" })[0];
}

function lightImage(): string | undefined {
	return wrapper!.find('img[alt="Watermark"]').attributes("src");
}

function save() {
	wrapper!
		.findAllComponents({ name: "Button" })
		.find((button) => button.props("label") === "watermark.preview.save")!
		.vm.$emit("click");
	return flushPromises();
}

function sentKeys(call: number): string[] {
	return vi.mocked(SettingsService.setConfigs).mock.calls[call][0].configs.map((config) => config.key);
}

function lightRefresh() {
	return wrapper!.findAllComponents({ name: "Button" }).filter((button) => button.props("icon") === "lucide:refresh-cw")[0];
}

describe("v8 WatermarkPreview site images (Feature 146, FR-146-09, S-146-16)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_se_enabled = true;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("puts an uploaded image into the input and the preview", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(""));
		vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
		await mountPreview();
		// The upload sits in the input, as in All settings.
		expect(lightInput().findComponent({ name: "FileUpload" }).exists()).toBe(true);

		wrapper!.findAllComponents({ name: "FileUpload" })[0].vm.$emit("update:modelValue", new File(["png"], "wm.png", { type: "image/png" }));
		await flushPromises();

		expect(lightInput().props("modelValue")).toBe(MARKER);
		expect(lightImage()).toBe("/uploads/site/new.png");
		expect(ModerationService.getPhoto).not.toHaveBeenCalled();
	});

	it("shows the preview_url of a saved marker without asking for a photo", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(MARKER, "/uploads/site/saved.png"));
		await mountPreview();

		expect(lightImage()).toBe("/uploads/site/saved.png");
		expect(ModerationService.getPhoto).not.toHaveBeenCalled();
	});

	it("shows the URL of a marker on Enter without asking for a photo", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(MARKER, "/uploads/site/saved.png"));
		await mountPreview();

		lightInput().vm.$emit("update:modelValue", "photo");
		await lightInput().trigger("keydown", { key: "Enter" });
		await flushPromises();
		expect(lightImage()).toBe("/uploads/photo.png");

		lightInput().vm.$emit("update:modelValue", MARKER);
		await lightInput().trigger("keydown", { key: "Enter" });
		await flushPromises();

		expect(lightImage()).toBe("/uploads/site/saved.png");
		expect(ModerationService.getPhoto).toHaveBeenCalledTimes(1);
	});

	it("takes a fresh preview_url when refreshing a saved marker", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(MARKER, "/uploads/site/saved.png?expires=1"));
		await mountPreview();
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(MARKER, "/uploads/site/saved.png?expires=2"));

		lightRefresh().vm.$emit("click");
		await flushPromises();

		expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
		expect(lightImage()).toBe("/uploads/site/saved.png?expires=2");
		expect(ModerationService.getPhoto).not.toHaveBeenCalled();
	});

	it("keeps the upload URL of an unsaved upload on refresh", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(""));
		vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
		await mountPreview();
		wrapper!.findAllComponents({ name: "FileUpload" })[0].vm.$emit("update:modelValue", new File(["png"], "wm.png", { type: "image/png" }));
		await flushPromises();

		lightRefresh().vm.$emit("click");
		await flushPromises();

		expect(lightImage()).toBe("/uploads/site/new.png");
		expect(ModerationService.getPhoto).not.toHaveBeenCalled();
	});

	it("sends the light id only once it changed", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(MARKER, "/uploads/site/saved.png"));
		await mountPreview();

		await save();
		lightInput().vm.$emit("update:modelValue", " photo ");
		await save();
		await save();

		expect(sentKeys(0)).not.toContain("watermark_photo_id");
		expect(vi.mocked(SettingsService.setConfigs).mock.calls[1][0].configs).toContainEqual({ key: "watermark_photo_id", value: "photo" });
		expect(sentKeys(2)).not.toContain("watermark_photo_id");
	});

	it("shows the load error for a marker it has no URL for", async () => {
		vi.mocked(SettingsService.getAll).mockResolvedValueOnce(settings(""));
		await mountPreview();

		lightInput().vm.$emit("update:modelValue", "site:zzzzzzzzzzzzzzzzzzzzzzzz.png");
		await lightInput().trigger("keydown", { key: "Enter" });
		await flushPromises();

		expect(wrapper!.find('img[alt="Watermark"]').exists()).toBe(false);
		expect(wrapper!.text()).toContain("watermark.preview.watermark_load_error");
		expect(ModerationService.getPhoto).not.toHaveBeenCalled();
	});
});
