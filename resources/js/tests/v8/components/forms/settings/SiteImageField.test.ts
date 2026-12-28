/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import SiteImageField from "@/v8/components/forms/settings/SiteImageField.vue";
import SiteImageService from "@/v8/services/site-image-service";
import { config, stubs } from "../../settings/settingsStubs";

vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
const toastAdd = vi.fn();
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: toastAdd }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const MARKER = "site:abcdefghijklmnopqrstuvwx.png";

function logo(value: string, extra: Partial<App.Http.Resources.Models.ConfigResource> = {}) {
	return config("site_logo", "string", value, { is_site_image: true, ...extra });
}

let wrapper: VueWrapper | undefined;

function mountField(siteLogo = logo("")) {
	wrapper = mount(SiteImageField, { props: { config: siteLogo }, global: { mocks: { $t: (key: string) => key }, stubs } });
	return wrapper;
}

async function pick(file = new File(["png"], "logo.png", { type: "image/png" })) {
	wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", file);
	await flushPromises();
	return file;
}

function thumbnail() {
	return wrapper!.find("img");
}

describe("v8 SiteImageField (Feature 146, FR-146-07, S-146-14)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("puts the uploaded image into the field and shows it", async () => {
		vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
		mountField();

		const file = await pick();

		expect(SiteImageService.upload).toHaveBeenCalledWith(file);
		expect(wrapper!.emitted("filled")).toEqual([["site_logo", MARKER]]);
		expect((wrapper!.find("input").element as HTMLInputElement).value).toBe(MARKER);
		expect(thumbnail().attributes("src")).toBe("/uploads/site/new.png");
		// The changed-field icon reverts the upload.
		expect(wrapper!.find('[data-icon="lucide:circle-alert"]').exists()).toBe(true);
	});

	it("shows the saved image from its preview_url", () => {
		mountField(logo(MARKER, { preview_url: "/uploads/site/saved.png" }));

		expect(thumbnail().attributes("src")).toBe("/uploads/site/saved.png");
	});

	it("shows a URL as the thumbnail and no thumbnail for a photo ID or an empty value", async () => {
		mountField(logo("https://example.com/logo.png"));
		expect(thumbnail().attributes("src")).toBe("https://example.com/logo.png");

		await wrapper!.setProps({ config: logo("abcdefghijklmnopqrstuvwx") });
		expect(thumbnail().exists()).toBe(false);

		await wrapper!.setProps({ config: logo("") });
		expect(thumbnail().exists()).toBe(false);
	});

	it("keeps the value and shows an error toast when the upload fails", async () => {
		vi.mocked(SiteImageService.upload).mockRejectedValueOnce(new Error("422"));
		mountField(logo("https://example.com/logo.png"));

		await pick();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "settings.site_image.upload_failed" }));
		expect(wrapper!.emitted("filled")).toBeUndefined();
		expect((wrapper!.find("input").element as HTMLInputElement).value).toBe("https://example.com/logo.png");
	});

	it("labels the upload button and the thumbnail, and asks for PNG, JPEG or WebP", () => {
		mountField(logo(MARKER, { preview_url: "/uploads/site/saved.png" }));

		expect(wrapper!.find('button[aria-label="settings.site_image.upload"]').exists()).toBe(true);
		expect(thumbnail().attributes("alt")).toBe("settings.site_image.preview");
		expect(wrapper!.find("[data-accept]").attributes("data-accept")).toBe("image/png,image/jpeg,image/webp");
	});
});
