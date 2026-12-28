/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import LandingBackgroundField from "@/v8/components/landing/LandingBackgroundField.vue";
import SiteImageService from "@/v8/services/site-image-service";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import { category, config, stubs } from "../settings/settingsStubs";

vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
vi.mock("@/services/moderation-service", () => ({ default: { getPhoto: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const MARKER = "site:abcdefghijklmnopqrstuvwx.jpg";
const formFieldStub = { template: "<div><slot /><slot name='hint' /></div>" };

let wrapper: VueWrapper | undefined;

function mountField(mode: App.Enum.LandingBackgroundModeType, value: string) {
	wrapper = mount(LandingBackgroundField, {
		props: { label: "Background", mode, value },
		global: { mocks: { $t: (key: string) => key }, stubs: { ...stubs, UFormField: formFieldStub, FormField: formFieldStub } },
	});
	return wrapper;
}

function last(event: string): unknown {
	return wrapper!.emitted(event)?.at(-1)?.[0];
}

/** The site image keys as `Settings::getAll` gives them to the landing page editor. */
function saved(...configs: App.Http.Resources.Models.ConfigResource[]) {
	useSiteImagesStore().rememberConfigs([category("Mod Welcome", configs)]);
}

describe("v8 LandingBackgroundField site images (Feature 146, FR-146-08, S-146-15)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("offers the upload only in static mode", () => {
		mountField("static", "");
		// The upload sits in the input, as in All settings.
		expect(wrapper!.find("input").element.parentElement!.querySelector("[data-accept]")).not.toBeNull();
		wrapper!.unmount();

		for (const mode of ["photo_id", "random", "latest_album_cover", "random_from_album"] as const) {
			mountField(mode, "");
			expect(wrapper!.findComponent({ name: "FileUpload" }).exists()).toBe(false);
			wrapper!.unmount();
		}
		wrapper = undefined;
	});

	it("sets the marker and shows the uploaded file", async () => {
		vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.jpg" } } as never);
		mountField("static", "https://example.com/bg.jpg");

		wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", new File(["jpg"], "bg.jpg", { type: "image/jpeg" }));
		await flushPromises();

		expect(last("update:value")).toBe(MARKER);
		expect(last("update:resolvedUrl")).toBe("/uploads/site/new.jpg");
	});

	it("shows the preview_url of a saved marker", async () => {
		saved(config("landing_background_landscape", "string", MARKER, { is_site_image: true, preview_url: "/uploads/site/saved.jpg" }));
		mountField("static", MARKER);
		await flushPromises();

		expect(last("update:resolvedUrl")).toBe("/uploads/site/saved.jpg");
	});

	it("shows the preview_url of a marker copied from another site image key", async () => {
		saved(
			config("landing_background_landscape", "string", "", { is_site_image: true }),
			config("site_logo", "string", MARKER, { is_site_image: true, preview_url: "/uploads/site/logo.jpg" }),
		);
		mountField("static", MARKER);
		await flushPromises();

		expect(last("update:resolvedUrl")).toBe("/uploads/site/logo.jpg");
	});

	it("shows no image for an unknown marker", async () => {
		mountField("static", "site:zzzzzzzzzzzzzzzzzzzzzzzz.jpg");
		await flushPromises();

		expect(last("update:resolvedUrl")).toBe("");
	});

	it("passes a URL as today", async () => {
		mountField("static", "https://example.com/bg.jpg");
		await flushPromises();
		expect(last("update:resolvedUrl")).toBe("https://example.com/bg.jpg");
	});
});
