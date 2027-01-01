/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import WatermarkPreview from "@/v8/views/admin/WatermarkPreview.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import SettingsService from "@/services/settings-service";
import ModerationService from "@/services/moderation-service";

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

		expect(SettingsService.getAll).toHaveBeenCalledTimes(1);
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

	it("names the three load buttons", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		const names = [0, 1, 2].map((index) => refreshButton(wrapper, index).attributes("aria-label"));
		expect(names).toEqual(["watermark.preview.load", "watermark.preview.load", "watermark.preview.load"]);
	});

	it("keeps the watermark off the placeholder text until a background photo is shown", async () => {
		const wrapper = mountPreview();
		await flushPromises();
		expect(wrapper.find('img[alt="Watermark"]').classes()).toContain("invisible");

		await showPhoto(wrapper, 1000);
		expect(wrapper.find('img[alt="Watermark"]').classes()).not.toContain("invisible");
	});
});

describe("v8 WatermarkPreview labels", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_se_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("labels the four sliders", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		const sliders = wrapper.findAll('input[type="range"]');
		expect(sliders).toHaveLength(4);
		for (const slider of sliders) {
			expect(slider.attributes("id")).toBeTruthy();
			expect(wrapper.find(`label[for="${slider.attributes("id")}"]`).exists()).toBe(true);
		}
	});

	it("keeps the shift names while the label shows its reset hint", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		for (const axis of ["X", "Y"]) {
			const hint = wrapper
				.findAll(`label[for="watermarkShift${axis}"] span`)
				.find((span) => span.text() === "watermark.preview.reset_to_zero")!;
			expect(hint.attributes("aria-hidden")).toBe("true");
		}
	});

	it("labels the shift amounts in the classic mode", async () => {
		const wrapper = mountPreview();
		await flushPromises();

		await buttonLabelled(wrapper, "watermark.preview.shift_mode_use_classic").vm.$emit("click");

		const amounts = wrapper.findAllComponents({ name: "InputNumber" });
		expect(amounts).toHaveLength(2);
		for (const amount of amounts) {
			expect(amount.props("id")).toBeTruthy();
			expect(wrapper.find(`label[for="${amount.props("id")}"]`).exists()).toBe(true);
		}
	});

	it("names the option groups and marks the chosen option", async () => {
		const wrapper = mountPreview();
		await flushPromises();
		await buttonLabelled(wrapper, "watermark.preview.shift_mode_use_classic").vm.$emit("click");

		const groups = wrapper.findAll('[role="group"]');
		expect(groups).toHaveLength(4);
		for (const group of groups) {
			expect(wrapper.find(`#${group.attributes("aria-labelledby")}`).text()).toBeTruthy();
		}

		expect(buttonLabelled(wrapper, "watermark.preview.position_options.center").attributes("aria-pressed")).toBe("true");
		expect(buttonLabelled(wrapper, "watermark.preview.position_options.top").attributes("aria-pressed")).toBe("false");
		await buttonLabelled(wrapper, "watermark.preview.position_options.top").vm.$emit("click");
		expect(buttonLabelled(wrapper, "watermark.preview.position_options.top").attributes("aria-pressed")).toBe("true");
		expect(buttonLabelled(wrapper, "watermark.preview.position_options.center").attributes("aria-pressed")).toBe("false");

		expect(buttonLabelled(wrapper, "watermark.preview.shift_type_options.relative").attributes("aria-pressed")).toBe("true");
		expect(buttonLabelled(wrapper, "watermark.preview.shift_x_direction_options.right").attributes("aria-pressed")).toBe("true");
		expect(buttonLabelled(wrapper, "watermark.preview.shift_y_direction_options.up").attributes("aria-pressed")).toBe("true");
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

describe("v8 WatermarkPreview opened directly", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("loads the settings when SE becomes available after mount", async () => {
		const wrapper = mountPreview();
		await flushPromises();
		expect(SettingsService.getAll).not.toHaveBeenCalled();

		useLycheeStateStore().is_se_enabled = true;
		await flushPromises();

		expect(SettingsService.getAll).toHaveBeenCalledTimes(1);
		expect(wrapper.findAllComponents({ name: "Input" })[0].props("modelValue")).toBe("watermark");
	});

	it("clears nothing on Save before the settings are loaded", async () => {
		useLycheeStateStore().is_se_enabled = true;
		let answer: (response: unknown) => void = () => {};
		vi.mocked(SettingsService.getAll).mockReturnValueOnce(new Promise((resolve) => (answer = resolve)) as never);
		const wrapper = mountPreview();
		await flushPromises();

		buttonLabelled(wrapper, "watermark.preview.save").vm.$emit("click");
		await flushPromises();

		expect(SettingsService.setConfigs).not.toHaveBeenCalled();
		expect(buttonLabelled(wrapper, "watermark.preview.save").props("disabled")).toBe(true);

		answer({ data: [{ cat: "Mod Watermarker", configs: [{ key: "watermark_photo_id", value: "watermark" }] }] });
		await flushPromises();

		expect(buttonLabelled(wrapper, "watermark.preview.save").props("disabled")).toBe(false);
	});
});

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
		// Nor the light id (Feature 146, FR-146-09).
		expect(sentConfigs(0).map((config) => config.key)).not.toContain("watermark_photo_id");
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

function refreshButton(wrapper: VueWrapper, index: number) {
	return wrapper.findAllComponents({ name: "Button" }).filter((button) => button.props("icon") === "lucide:refresh-cw")[index];
}

/** The light image: the overlay while it shows it, and the unseen one measured. */
function lightImages(wrapper: VueWrapper) {
	return wrapper.findAll('img[src="/uploads/light.jxl"]');
}

function setRect(element: Element, left: number, top: number, width: number, height: number) {
	element.getBoundingClientRect = () => ({
		left,
		top,
		width,
		height,
		right: left + width,
		bottom: top + height,
		x: left,
		y: top,
		toJSON: () => ({}),
	});
}

/** A 2D context of white pixels; its `drawImage` records the area of the photo that was measured. */
function stubCanvas() {
	const drawImage = vi.fn();
	vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue({
		drawImage,
		getImageData: (_x: number, _y: number, width: number, height: number) => ({ data: new Uint8ClampedArray(width * height * 4).fill(255) }),
	} as never);
	return drawImage;
}

/** Shows the background photo, 1000 × 500 px, in a box of `width` px. */
async function showPhoto(wrapper: VueWrapper, width: number) {
	wrapper.findAllComponents({ name: "Input" })[2].vm.$emit("update:modelValue", "photo");
	refreshButton(wrapper, 2).vm.$emit("click");
	await flushPromises();
	const photo = wrapper.find('img[alt="Preview background"]');
	Object.defineProperty(photo.element, "naturalWidth", { value: 1000 });
	Object.defineProperty(photo.element, "naturalHeight", { value: 500 });
	setRect(photo.element, 0, 0, width, width / 2);
	return photo;
}

describe("v8 WatermarkPreview measurement and images (Feature 140, FR-140-10, S-140-13)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_se_enabled = true;
	});

	afterEach(() => {
		vi.restoreAllMocks();
		vi.unstubAllGlobals();
		vi.clearAllMocks();
	});

	it("measures under the light image while the dark one is shown", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();
		const drawImage = stubCanvas();
		const photo = await showPhoto(wrapper, 1000);

		await buttonLabelled(wrapper, "watermark.preview.tone_options.dark").vm.$emit("click");
		// A dark image of another shape: its area must not be the one measured.
		setRect(wrapper.find('img[alt="Watermark"]').element, 100, 100, 200, 200);
		setRect(wrapper.find('img[src="/uploads/light.jxl"]').element, 100, 100, 200, 50);
		await photo.trigger("load");

		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/dark.jxl");
		expect(drawImage).toHaveBeenLastCalledWith(photo.element, 100, 100, 200, 50, 0, 0, 200, 50);
	});

	it("measures again when the photo box changes size, and stops observing it once closed", async () => {
		const observers: { callback: () => void; disconnect: ReturnType<typeof vi.fn> }[] = [];
		vi.stubGlobal(
			"ResizeObserver",
			class {
				callback: () => void;
				disconnect = vi.fn();
				constructor(callback: () => void) {
					this.callback = callback;
					observers.push(this);
				}
				observe() {}
				unobserve() {}
			},
		);
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();
		const drawImage = stubCanvas();
		const photo = await showPhoto(wrapper, 1000);
		await buttonLabelled(wrapper, "watermark.preview.tone_options.light").vm.$emit("click");
		lightImages(wrapper).forEach((image) => setRect(image.element, 100, 100, 200, 50));
		await photo.trigger("load");
		expect(drawImage).toHaveBeenLastCalledWith(photo.element, 100, 100, 200, 50, 0, 0, 200, 50);

		// Half as wide, the overlay kept at an absolute shift: it now covers other pixels of the photo.
		setRect(photo.element, 0, 0, 500, 250);
		lightImages(wrapper).forEach((image) => setRect(image.element, 60, 60, 100, 25));
		observers.at(-1)!.callback();

		expect(drawImage).toHaveBeenLastCalledWith(photo.element, 120, 120, 200, 50, 0, 0, 200, 50);
		wrapper.unmount();
		expect(observers.at(-1)!.disconnect).toHaveBeenCalled();
	});

	it("keeps the image asked for last, whatever the order of the answers", async () => {
		withSettings(DARK_ON);
		const wrapper = mountPreview();
		await flushPromises();
		await buttonLabelled(wrapper, "watermark.preview.tone_options.dark").vm.$emit("click");
		const answers: Record<string, { resolve: (value: unknown) => void; reject: (reason: unknown) => void }> = {};
		for (const id of ["a", "b", "c"]) {
			vi.mocked(ModerationService.getPhoto).mockImplementationOnce(
				() => new Promise((resolve, reject) => (answers[id] = { resolve, reject })) as never,
			);
			wrapper.findAllComponents({ name: "Input" })[1].vm.$emit("update:modelValue", id);
			refreshButton(wrapper, 1).vm.$emit("click");
		}

		answers.c.resolve({ data: { size_variants: { original: { url: "/uploads/c.jxl" } } } });
		await flushPromises();
		answers.a.resolve({ data: { size_variants: { original: { url: "/uploads/a.jxl" } } } });
		answers.b.reject(new Error("gone"));
		await flushPromises();

		expect(wrapper.find('img[alt="Watermark"]').attributes("src")).toBe("/uploads/c.jxl");
		expect(wrapper.text()).not.toContain("watermark.preview.watermark_load_error");
	});

	it("reports the light image as broken when it fails, also when the dark id gives the same image", async () => {
		withSettings({ ...DARK_ON, watermark_photo_id_dark: "light" });
		const wrapper = mountPreview();
		await flushPromises();

		await wrapper.find('img[alt="Watermark"]').trigger("error");

		expect(wrapper.find('img[alt="Watermark"]').exists()).toBe(false);
		expect(wrapper.text()).toContain("watermark.preview.watermark_load_error");
	});
});
