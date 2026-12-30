/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import SiteImages from "@/v8/views/admin/SiteImages.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import SettingsService from "@/services/settings-service";
import SiteImageService from "@/v8/services/site-image-service";
import { category, config, stubs } from "../../components/settings/settingsStubs";

const { toastAdd } = vi.hoisted(() => ({ toastAdd: vi.fn() }));

vi.mock("@/services/settings-service", () => ({ default: { getAll: vi.fn(), setConfigs: vi.fn() } }));
vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: toastAdd }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const KEYS = [
	"site_logo",
	"landing_logo",
	"landing_header_logo",
	"landing_background_landscape",
	"landing_background_portrait",
	"sm_card_image_url",
	"watermark_photo_id",
	"watermark_photo_id_dark",
];
const LOGO = "site:abcdefghijklmnopqrstuvwx.webp";
const UPLOADED = "site:zyxwvutsrqponmlkjihgfedc.png";
const site = { is_site_image: true };

/** `Settings::getAll` in an order of its own; without SE preview it leaves the watermark keys out. */
function settings(watermarks = true) {
	return {
		data: [
			category("Mod Welcome", [
				config("landing_background_portrait_mode", "string", "random_from_album"),
				config("landing_background_portrait", "string", "abcdefghijklmnopqrstuvwx", site),
				config("landing_background_landscape", "string", "https://example.com/bg.jpg", site),
				config("landing_background_landscape_mode", "string", "static"),
				config("landing_logo", "string", "", site),
				config("landing_header_logo", "string", "https://example.com/header.png", site),
			]),
			category(
				"Mod Watermarker",
				watermarks
					? [
							config("watermark_photo_id_dark", "string", "", { ...site, require_se: true }),
							config("watermark_photo_id", "string", "site:wwwwwwwwwwwwwwwwwwwwwwww.png", {
								...site,
								require_se: true,
								preview_url: "https://cdn.example.com/wm.png",
							}),
						]
					: [],
			),
			category("Smart", [config("sm_card_image_url", "string", "qwertyuiopasdfghjklzxcvb", site)]),
			category("Gallery", [config("site_logo", "string", LOGO, { ...site, preview_url: "https://cdn.example.com/logo.webp" })]),
		],
	} as never;
}

const headerStub = { template: "<header><slot name='left' /><slot /><slot name='right' /></header>" };

let wrapper: VueWrapper | undefined;

async function mountPage() {
	wrapper = mount(SiteImages, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { ...stubs, UHeader: headerStub, Header: headerStub, OpenLeftMenu: true },
		},
	});
	await flushPromises();
	return wrapper;
}

function row(key: string) {
	return wrapper!.findAll("li")[KEYS.indexOf(key)];
}

function uploadButton(key: string) {
	return row(key).find('button[aria-label="settings.site_image.upload"]');
}

function removeButton(key: string) {
	return row(key).find('button[aria-label="settings.site_image.remove"]');
}

function saveButton() {
	return wrapper!.find('button[label="settings.all.save"]');
}

function thumbnail(key: string): string | undefined {
	return row(key).find('img[alt="settings.site_image.preview"]').attributes("src");
}

function changed(key: string): boolean {
	return row(key).find('[data-icon="lucide:circle-alert"]').exists();
}

async function upload(key: string, value = UPLOADED, url = "https://cdn.example.com/upload.png") {
	vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value, url } } as never);
	wrapper!
		.findAllComponents({ name: "FileUpload" })
		[KEYS.indexOf(key)].vm.$emit("update:modelValue", new File(["png"], "a.png", { type: "image/png" }));
	await flushPromises();
}

async function save() {
	await saveButton().trigger("click");
	await flushPromises();
}

function sent(call = 0) {
	return vi.mocked(SettingsService.setConfigs).mock.calls[call][0].configs;
}

describe("v8 SiteImages page (Feature 146, FR-146-14 … FR-146-17)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_init = true;
		lycheeStore.is_se_enabled = true;
		vi.mocked(SettingsService.getAll).mockResolvedValue(settings());
		vi.mocked(SettingsService.setConfigs).mockResolvedValue(settings());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
	});

	it("lists the eight keys in the fixed order (S-146-18)", async () => {
		await mountPage();

		expect(wrapper!.findAll("li").map((li) => li.find("p").text())).toEqual(KEYS.map((key) => `Label of ${key}`));
	});

	it("shows the thumbnail from preview_url or a URL value, the placeholder for a photo ID and No image for an empty value (S-146-18)", async () => {
		await mountPage();

		expect(thumbnail("site_logo")).toBe("https://cdn.example.com/logo.webp");
		expect(row("site_logo").text()).toContain(LOGO);
		expect(thumbnail("landing_header_logo")).toBe("https://example.com/header.png");
		expect(row("sm_card_image_url").find("img").exists()).toBe(false);
		expect(row("sm_card_image_url").find('[data-icon="lucide:image"]').exists()).toBe(true);
		expect(row("landing_logo").text()).toContain("settings.site_image.none");
		expect(removeButton("landing_logo").exists()).toBe(false);
		expect(removeButton("site_logo").exists()).toBe(true);
	});

	it("labels the buttons for screen readers (NFR-146-05)", async () => {
		await mountPage();

		expect(wrapper!.findAll('button[aria-label="settings.site_image.upload"]')).toHaveLength(8);
		expect(removeButton("site_logo").exists()).toBe(true);
		expect(saveButton().exists()).toBe(true);
		expect(wrapper!.text()).toContain("settings.site_image.title");
	});

	it("marks an uploaded row changed and enables Save; the changed icon resets it (S-146-19)", async () => {
		await mountPage();
		expect(saveButton().attributes("disabled")).toBeDefined();

		await upload("landing_logo");

		expect(changed("landing_logo")).toBe(true);
		expect(thumbnail("landing_logo")).toBe("https://cdn.example.com/upload.png");
		expect(row("landing_logo").text()).toContain(UPLOADED);
		expect(saveButton().attributes("disabled")).toBeUndefined();

		// A button, so the keyboard reaches it.
		await row("landing_logo").find('button[aria-label="settings.all.reset_tooltip"]').trigger("click");

		expect(changed("landing_logo")).toBe(false);
		expect(saveButton().attributes("disabled")).toBeDefined();
	});

	it("sends only the changed keys in one call and shows the response's values (S-146-19)", async () => {
		await mountPage();
		await removeButton("site_logo").trigger("click");
		await upload("landing_logo");
		expect(row("site_logo").text()).toContain("settings.site_image.none");

		const response = settings();
		const configs = (response as { data: App.Http.Resources.Models.ConfigCategoryResource[] }).data.flatMap((c) => c.configs);
		Object.assign(
			configs.find((c) => c.key === "site_logo")!,
			{ value: "", preview_url: null },
		);
		Object.assign(
			configs.find((c) => c.key === "landing_logo")!,
			{ value: UPLOADED, preview_url: "https://cdn.example.com/saved.png" },
		);
		vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce(response);
		await save();

		expect(SettingsService.setConfigs).toHaveBeenCalledTimes(1);
		expect(sent()).toEqual([
			{ key: "site_logo", value: "" },
			{ key: "landing_logo", value: UPLOADED },
		]);
		expect(changed("site_logo")).toBe(false);
		expect(changed("landing_logo")).toBe(false);
		expect(thumbnail("landing_logo")).toBe("https://cdn.example.com/saved.png");
		expect(saveButton().attributes("disabled")).toBeDefined();
		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "success", summary: "settings.toasts.change_saved" }));
	});

	it("keeps an upload that finishes while Save runs pending for the next Save", async () => {
		await mountPage();
		let uploadDone: (value: unknown) => void = () => {};
		vi.mocked(SiteImageService.upload).mockReturnValueOnce(new Promise((resolve) => (uploadDone = resolve)) as never);
		wrapper!
			.findAllComponents({ name: "FileUpload" })
			[KEYS.indexOf("landing_logo")].vm.$emit("update:modelValue", new File(["png"], "a.png", { type: "image/png" }));
		await removeButton("site_logo").trigger("click");
		let saveDone: (value: unknown) => void = () => {};
		vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(new Promise((resolve) => (saveDone = resolve)) as never);
		await saveButton().trigger("click");

		uploadDone({ data: { value: UPLOADED, url: "https://cdn.example.com/upload.png" } });
		await flushPromises();
		saveDone(settings());
		await flushPromises();

		expect(sent()).toEqual([{ key: "site_logo", value: "" }]);
		expect(changed("landing_logo")).toBe(true);
		expect(thumbnail("landing_logo")).toBe("https://cdn.example.com/upload.png");
		expect(saveButton().attributes("disabled")).toBeUndefined();
	});

	it("hides the reset of a changed row while Save runs, so it cannot bring back a file the save deletes", async () => {
		await mountPage();
		await upload("site_logo");
		let saveFailed: (reason: unknown) => void = () => {};
		vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(new Promise((_, reject) => (saveFailed = reject)) as never);
		await saveButton().trigger("click");

		expect(changed("site_logo")).toBe(false);

		// A failed save keeps the change, and its reset comes back.
		saveFailed({ response: { status: 422, data: { message: "nope" } } });
		await flushPromises();
		expect(changed("site_logo")).toBe(true);
	});

	it("shows the toast of a failed upload and leaves the row (S-146-19)", async () => {
		await mountPage();
		vi.mocked(SiteImageService.upload).mockRejectedValueOnce({ response: { status: 422 } });
		wrapper!.findAllComponents({ name: "FileUpload" })[1].vm.$emit("update:modelValue", new File(["x"], "a.gif", { type: "image/gif" }));
		await flushPromises();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ detail: "settings.site_image.upload_failed" }));
		expect(changed("landing_logo")).toBe(false);
		expect(saveButton().attributes("disabled")).toBeDefined();
	});

	it("shows the toast of a failed save and keeps the changes (S-146-19)", async () => {
		await mountPage();
		await upload("landing_logo");
		vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce({ response: { status: 422, data: { message: "nope" } } });
		await save();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", summary: "settings.toasts.error", detail: "nope" }));
		expect(changed("landing_logo")).toBe(true);
		expect(saveButton().attributes("disabled")).toBeUndefined();
	});

	it("shows the source and the hint of a background from an album, without remove; an upload switches it to URL (S-146-20)", async () => {
		await mountPage();
		const portrait = () => row("landing_background_portrait");

		expect(portrait().text()).toContain("landing_config.field_background_mode");
		expect(portrait().text()).toContain("landing_config.background_mode_options.random_from_album");
		expect(portrait().text()).toContain("settings.site_image.to_static");
		expect(portrait().find("img").exists()).toBe(false);
		expect(removeButton("landing_background_portrait").exists()).toBe(false);

		await upload("landing_background_portrait");

		expect(portrait().text()).toContain("landing_config.background_mode_options.static");
		expect(portrait().text()).not.toContain("settings.site_image.to_static");
		expect(thumbnail("landing_background_portrait")).toBe("https://cdn.example.com/upload.png");

		await save();

		expect(sent()).toEqual([
			{ key: "landing_background_portrait_mode", value: "static" },
			{ key: "landing_background_portrait", value: UPLOADED },
		]);
	});

	it("sends a changed background in static mode with its mode (S-146-20)", async () => {
		await mountPage();
		expect(row("landing_background_landscape").text()).toContain("landing_config.background_mode_options.static");
		expect(thumbnail("landing_background_landscape")).toBe("https://example.com/bg.jpg");

		await removeButton("landing_background_landscape").trigger("click");
		await save();

		expect(sent()).toEqual([
			{ key: "landing_background_landscape_mode", value: "static" },
			{ key: "landing_background_landscape", value: "" },
		]);
	});

	it("locks the watermark rows without SE and labels them from the watermark page when getAll leaves them out (S-146-21)", async () => {
		useLycheeStateStore().is_se_enabled = false;
		vi.mocked(SettingsService.getAll).mockResolvedValue(settings(false));
		await mountPage();

		for (const key of ["watermark_photo_id", "watermark_photo_id_dark"]) {
			expect(row(key).find("p").text()).toBe(`watermark.preview.${key}`);
			expect(row(key).find("p").classes()).toContain("text-primary");
			expect(row(key).text()).toContain("settings.site_image.requires_se");
			expect(row(key).text()).not.toContain("settings.site_image.none");
			expect(uploadButton(key).element.matches(":disabled")).toBe(true);
		}
		expect(uploadButton("site_logo").element.matches(":disabled")).toBe(false);

		await removeButton("site_logo").trigger("click");
		await save();

		expect(sent().map((c) => c.key)).toEqual(["site_logo"]);
	});

	it("shows a saved watermark without SE but disables its buttons (S-146-21)", async () => {
		useLycheeStateStore().is_se_enabled = false;
		await mountPage();

		expect(row("watermark_photo_id").find("p").text()).toBe("Label of watermark_photo_id");
		expect(thumbnail("watermark_photo_id")).toBe("https://cdn.example.com/wm.png");
		expect(removeButton("watermark_photo_id").element.matches(":disabled")).toBe(true);
		expect(uploadButton("watermark_photo_id_dark").element.matches(":disabled")).toBe(true);
	});

	it("uploads, removes and saves the watermarks with SE (S-146-21)", async () => {
		await mountPage();
		expect(row("watermark_photo_id").text()).not.toContain("settings.site_image.requires_se");

		await removeButton("watermark_photo_id").trigger("click");
		await upload("watermark_photo_id_dark");
		await save();

		expect(sent()).toEqual([
			{ key: "watermark_photo_id", value: "" },
			{ key: "watermark_photo_id_dark", value: UPLOADED },
		]);
	});
});
