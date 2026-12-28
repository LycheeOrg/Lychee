/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { nextTick } from "vue";
import { loadLanguageAsync } from "laravel-vue-i18n";
import General from "@/v8/components/settings/General.vue";
import SelectLang from "@/v8/components/forms/settings/SelectLang.vue";
import SelectOptionsField from "@/v8/components/forms/settings/SelectOptionsField.vue";
import SettingsService from "@/services/settings-service";
import MaintenanceService from "@/services/maintenance-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSettingsStore, type ConfigValue } from "@/stores/SettingsState";
import { category, config, stubs } from "./settingsStubs";

const toastAdd = vi.fn();
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: toastAdd }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, loadLanguageAsync: vi.fn(() => Promise.resolve()) }));
vi.mock("@dayflow/blossom-color-picker-vue", () => ({ BlossomColorPicker: { template: "<div />" } }));
vi.mock("@/services/settings-service", () => ({
	default: { setConfigs: vi.fn(), getLanguages: vi.fn(() => Promise.resolve({ data: ["en", "de"] })) },
}));
vi.mock("@/services/maintenance-service", () => ({ default: { register: vi.fn() } }));

function systemConfigs(values: Record<string, string> = {}): App.Http.Resources.Models.ConfigCategoryResource[] {
	const value = (key: string, saved: string) => values[key] ?? saved;
	return [
		category("System", [
			config("color_scheme", "light|dark|system", value("color_scheme", "light")),
			config("lang", "string", value("lang", "en")),
			config("nsfw_visible", "0|1", value("nsfw_visible", "0")),
			config("dropbox_key", "string", value("dropbox_key", "saved-dbx")),
			config("license_key", "string", value("license_key", "")),
			config("map_display", "0|1", value("map_display", "0")),
			config("sorting_photos_col", "string", value("sorting_photos_col", "taken_at")),
		]),
	];
}

function deferred<T>() {
	let resolve!: (value: T) => void;
	let reject!: (reason: unknown) => void;
	const promise = new Promise<T>((res, rej) => {
		resolve = res;
		reject = rej;
	});
	return { promise, resolve, reject };
}

type Write = { values: ConfigValue[]; send: () => Promise<unknown>; result: ReturnType<typeof deferred<boolean>> };

const collapsibleStub = { template: '<div><slot /><slot name="content" /></div>' };
const formFieldStub = { props: ["label"], template: '<div><slot /><slot name="hint" /></div>' };

let wrapper: VueWrapper | undefined;
let writes: Write[];

async function mountGeneral(values: Record<string, string> = {}) {
	// As on the Settings page: `filled` and `reset` change the pending edits in the store; its write is a double that
	// records each call and settles when the test says.
	const settingsStore = useSettingsStore();
	vi.spyOn(settingsStore, "write").mockImplementation((values, send) => {
		const result = deferred<boolean>();
		writes.push({ values, send, result });
		return result.promise;
	});
	wrapper = mount(General, {
		props: {
			configs: systemConfigs(values),
			hash: "first",
			onFilled: settingsStore.update,
			onReset: settingsStore.revert,
		},
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { ...stubs, UCollapsible: collapsibleStub, Collapsible: collapsibleStub, UFormField: formFieldStub, FormField: formFieldStub },
		},
		attachTo: document.body,
	});
	// General reads its configs once mounted.
	await flushPromises();
	return wrapper;
}

function input(id: string): HTMLInputElement {
	return document.getElementById(id) as HTMLInputElement;
}

async function type(id: string, text: string) {
	input(id).value = text;
	input(id).dispatchEvent(new Event("input"));
	await nextTick();
}

async function click(id: string) {
	document.getElementById(id)!.click();
	await nextTick();
}

function button(text: string) {
	return wrapper!.findAll("button").find((b) => b.text() === text)!;
}

async function reload(values: Record<string, string> = {}) {
	await wrapper!.setProps({ configs: systemConfigs(values), hash: Math.random().toString() });
}

describe("General (FR-139-14)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		writes = [];
		vi.mocked(SettingsService.setConfigs).mockResolvedValue({ data: systemConfigs() } as never);
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
		document.body.classList.remove("dark");
	});

	it("colours the System legend with the darker shade in the light theme only", async () => {
		await mountGeneral();

		const legend = wrapper!.findAll("legend").find((l) => l.text() === "settings.system.header")!;
		expect(legend.classes()).toEqual(expect.arrayContaining(["text-primary-700", "dark:text-primary"]));
		expect(legend.classes()).not.toContain("text-primary");
	});

	describe("pending values (FR-139-10, S-139-23)", () => {
		it("shows them in its field, switch and inputs, at mount and after a reload", async () => {
			useSettingsStore().modified = [
				{ key: "lang", value: "de" },
				{ key: "nsfw_visible", value: "1" },
				{ key: "dropbox_key", value: "pending-dbx" },
				{ key: "license_key", value: "PENDING" },
			];
			await mountGeneral();
			const shown = () => [
				wrapper!.findComponent(SelectLang).find("[role='combobox']").attributes("data-value"),
				document.getElementById("pp_dialog_nsfw_visible")!.getAttribute("aria-checked"),
				input("api_key").value,
				input("licenseKey").value,
			];

			expect(shown()).toEqual(["de", "true", "pending-dbx", "PENDING"]);
			await reload();
			expect(shown()).toEqual(["de", "true", "pending-dbx", "PENDING"]);
		});
	});

	describe("Dropbox key and licence key inputs (S-139-24)", () => {
		it("emit the typed text as a pending edit, and reset when it is the saved text again", async () => {
			await mountGeneral();

			await type("api_key", "typed-dbx");
			await type("licenseKey", "TYPED");
			expect(wrapper!.emitted("filled")).toEqual([
				["dropbox_key", "typed-dbx"],
				["license_key", "TYPED"],
			]);

			await type("api_key", "saved-dbx");
			expect(wrapper!.emitted("reset")).toEqual([["dropbox_key"]]);
			expect(writes).toHaveLength(0);
		});

		it("keep the typed text on screen across a reload", async () => {
			await mountGeneral();
			await type("api_key", "typed-dbx");

			await reload();

			expect(input("api_key").value).toBe("typed-dbx");
		});
	});

	describe("writes through the store (DO-139-05, S-139-25)", () => {
		it("hands a field change, a switch and Set key to the store's write, sending nothing itself", async () => {
			await mountGeneral();

			await click("map_display");
			await click("pp_dialog_nsfw_visible");
			await type("api_key", "typed-dbx");
			await button("settings.dropbox.set_key").trigger("click");

			expect(writes.map((w) => w.values)).toEqual([
				[{ key: "map_display", value: "1" }],
				[{ key: "nsfw_visible", value: "1" }],
				[{ key: "dropbox_key", value: "typed-dbx" }],
			]);
			expect(SettingsService.setConfigs).not.toHaveBeenCalled();

			const stored = systemConfigs({ map_display: "1" });
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: stored } as never);
			await expect(writes[0].send()).resolves.toBe(stored);
			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "map_display", value: "1" }] });
		});

		it("shows its success toast only for a write that resolves true", async () => {
			await mountGeneral();
			await click("map_display");
			await click("pp_dialog_nsfw_visible");

			writes[0].result.resolve(false);
			writes[1].result.reject(new Error("failed"));
			await flushPromises();
			expect(toastAdd).not.toHaveBeenCalled();

			await click("pp_dialog_nsfw_visible");
			writes[2].result.resolve(true);
			await flushPromises();
			expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "success" }));
		});

		it("applies the colour scheme only once its write resolves true (FR-145-06)", async () => {
			await mountGeneral();
			const pick = (value: string) =>
				wrapper!
					.findAllComponents(SelectOptionsField)
					.find((field) => (field.props() as { config: { key: string } }).config.key === "color_scheme")!
					.vm.$emit("filled", "color_scheme", value);

			pick("dark");
			await nextTick();
			expect(writes[0].values).toEqual([{ key: "color_scheme", value: "dark" }]);
			expect(document.body.classList.contains("dark")).toBe(false);
			writes[0].result.reject(new Error("failed"));
			await flushPromises();
			expect(document.body.classList.contains("dark")).toBe(false);

			pick("dark");
			writes[1].result.resolve(true);
			await flushPromises();
			expect(document.body.classList.contains("dark")).toBe(true);
		});

		it("loads the language file only once its write resolves true", async () => {
			await mountGeneral();
			const select = wrapper!.findComponent(SelectLang).findComponent(stubs.USelectMenu);

			select.vm.$emit("update:modelValue", "de");
			await nextTick();
			expect(writes[0].values).toEqual([{ key: "lang", value: "de" }]);
			expect(loadLanguageAsync).not.toHaveBeenCalled();

			writes[0].result.resolve(true);
			await flushPromises();
			expect(loadLanguageAsync).toHaveBeenCalledWith("de");
		});

		it("forwards a reset and writes nothing", async () => {
			useSettingsStore().modified = [{ key: "sorting_photos_col", value: "title" }];
			await mountGeneral();

			const reset = document.getElementById("sorting_photos_col")!.closest(".flex")!.querySelector("[data-icon='lucide:circle-alert']");
			(reset as HTMLElement).click();
			await nextTick();

			expect(wrapper!.emitted("reset")).toEqual([["sorting_photos_col"]]);
			expect(writes).toHaveLength(0);
		});
	});

	describe("Register (FR-139-14, S-139-25)", () => {
		it("makes the attempted key pending, also when it is the saved one, and writes it through the store", async () => {
			await mountGeneral({ license_key: "KEY" });

			await button("dialogs.register.register").trigger("click");

			expect(wrapper!.emitted("filled")).toEqual([["license_key", "KEY"]]);
			expect(writes[0].values).toEqual([{ key: "license_key", value: "KEY" }]);
			expect(MaintenanceService.register).not.toHaveBeenCalled();
		});

		it("sends the key and fails on success false", async () => {
			await mountGeneral();
			await type("licenseKey", "KEY");
			await button("dialogs.register.register").trigger("click");

			vi.mocked(MaintenanceService.register).mockResolvedValueOnce({ data: { success: false } } as never);
			await expect(writes[0].send()).rejects.toBeDefined();
			expect(MaintenanceService.register).toHaveBeenCalledWith("KEY");

			vi.mocked(MaintenanceService.register).mockResolvedValueOnce({ data: { success: true } } as never);
			await expect(writes[0].send()).resolves.toBeUndefined();
		});

		it("sets the Supporter Edition flags once it succeeds", async () => {
			await mountGeneral();
			await type("licenseKey", "KEY");
			await button("dialogs.register.register").trigger("click");

			writes[0].result.resolve(true);
			await flushPromises();

			expect(useLycheeStateStore().is_se_enabled).toBe(true);
			expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "success" }));
		});

		it("shows the error message once it fails", async () => {
			await mountGeneral();
			await type("licenseKey", "KEY");
			await button("dialogs.register.register").trigger("click");

			writes[0].result.reject(new Error("invalid"));
			await flushPromises();

			expect(wrapper!.text()).toContain("dialogs.register.invalid_license");
			expect(useLycheeStateStore().is_se_enabled).toBe(false);
		});
	});
});
