/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import SiteImageUpload from "@/v8/components/forms/settings/SiteImageUpload.vue";
import SiteImageService from "@/v8/services/site-image-service";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import { stubs } from "../../settings/settingsStubs";

vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
const toastAdd = vi.fn();
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: toastAdd }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const MARKER = "site:abcdefghijklmnopqrstuvwx.png";

let wrapper: VueWrapper | undefined;

function mountUpload() {
	wrapper = mount(SiteImageUpload, { global: { mocks: { $t: (key: string) => key }, stubs } });
	return wrapper;
}

function pick() {
	wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", new File(["png"], "logo.png", { type: "image/png" }));
}

function button() {
	return wrapper!.find('button[aria-label="settings.site_image.upload"]');
}

describe("v8 SiteImageUpload (Feature 146, FR-146-07 … FR-146-09, S-146-14)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("emits the uploaded image and remembers its URL", async () => {
		vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
		mountUpload();

		pick();
		await flushPromises();

		expect(wrapper!.emitted("uploaded")).toEqual([[{ value: MARKER, url: "/uploads/site/new.png" }]]);
		expect(useSiteImagesStore().urls[MARKER]).toBe("/uploads/site/new.png");
	});

	it("shows the button as loading while the upload runs", async () => {
		let finish: (value: unknown) => void = () => {};
		vi.mocked(SiteImageService.upload).mockReturnValueOnce(new Promise((resolve) => (finish = resolve)) as never);
		mountUpload();

		pick();
		await flushPromises();
		expect(button().attributes("data-loading")).toBe("true");

		finish({ data: { value: MARKER, url: "/uploads/site/new.png" } });
		await flushPromises();
		expect(button().attributes("data-loading")).toBeUndefined();
	});

	it.each([422, 413])("names the accepted files when the server answers %i", async (status) => {
		vi.mocked(SiteImageService.upload).mockRejectedValueOnce({ response: { status } });
		mountUpload();

		pick();
		await flushPromises();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "settings.site_image.upload_failed" }));
		expect(wrapper!.emitted("uploaded")).toBeUndefined();
		expect(button().attributes("data-loading")).toBeUndefined();
	});

	it("shows the error when the request gets no response", async () => {
		vi.mocked(SiteImageService.upload).mockRejectedValueOnce({ message: "Network Error" });
		mountUpload();

		pick();
		await flushPromises();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "Network Error" }));
		expect(button().attributes("data-loading")).toBeUndefined();
	});

	it("leaves any other failure to the global error handling", async () => {
		vi.mocked(SiteImageService.upload).mockRejectedValueOnce({ response: { status: 500 } });
		mountUpload();

		pick();
		await flushPromises();

		expect(toastAdd).not.toHaveBeenCalled();
		expect(button().attributes("data-loading")).toBeUndefined();
	});

	it("labels the button and asks for PNG, JPEG or WebP", () => {
		mountUpload();

		expect(button().exists()).toBe(true);
		expect(wrapper!.find("[data-accept]").attributes("data-accept")).toBe("image/png,image/jpeg,image/webp");
	});
});
