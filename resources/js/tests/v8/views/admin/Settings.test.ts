/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { type DOMWrapper, flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { nextTick, reactive } from "vue";
import Settings from "@/v8/views/admin/Settings.vue";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import ConfirmSave from "@/v8/components/settings/ConfirmSave.vue";
import SettingsSearchResults from "@/v8/components/settings/SettingsSearchResults.vue";
import SelectLang from "@/v8/components/forms/settings/SelectLang.vue";
import SelectOptionsField from "@/v8/components/forms/settings/SelectOptionsField.vue";
import SettingsService from "@/services/settings-service";
import MaintenanceService from "@/services/maintenance-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSettingsStore } from "@/stores/SettingsState";
import { category, config, stubs } from "../../components/settings/settingsStubs";

const toastAdd = vi.fn();
const push = vi.fn();
const route = reactive<{ params: { tab: string | undefined } }>({ params: { tab: "" } });

vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: toastAdd }) }));
vi.mock("vue-router", () => ({ useRoute: () => route, useRouter: () => ({ push }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, loadLanguageAsync: vi.fn(() => Promise.resolve()) }));
// The colour picker's Vue package imports its stylesheet, which Node cannot load; this one picks a colour on click.
vi.mock("@dayflow/blossom-color-picker-vue", () => ({
	BlossomColorPicker: {
		emits: ["change"],
		template:
			"<button type=\"button\" data-picker @click=\"$emit('change', { hex: '#ff2056', hue: 349, saturation: 50, lightness: 56, originalSaturation: 100, alpha: 100, layer: 'outer' })\" />",
	},
}));
vi.mock("@/services/maintenance-service", () => ({ default: { register: vi.fn() } }));
vi.mock("@/services/settings-service", () => ({
	default: {
		getAll: vi.fn(),
		setConfigs: vi.fn(),
		init: vi.fn(),
		getLanguages: vi.fn(),
		getCss: vi.fn(),
		getJs: vi.fn(),
		setCss: vi.fn(),
		setJs: vi.fn(),
	},
}));

/** Fresh config objects on every call, as every `getAll` answer brings; `values` holds stored values that differ. */
function freshConfigs(values: Record<string, string> = {}, isPasswordSet = true): App.Http.Resources.Models.ConfigCategoryResource[] {
	const value = (key: string, saved: string) => values[key] ?? saved;
	return [
		category("Gallery", [
			config("site_title", "string", value("site_title", "Lychee"), { documentation: "Title of the gallery" }),
			config("accent_color", "color", value("accent_color", "#00A6F4"), { documentation: "Accent colour of the gallery" }),
			config("gallery_password", "password", "", { documentation: "Password of the gallery", is_set: isPasswordSet }),
		]),
		category(
			"System",
			[
				config("color_scheme", "light|dark|system", value("color_scheme", "light"), { documentation: "Colour scheme" }),
				config("lang", "string", value("lang", "en"), { documentation: "Language" }),
				config("primary_color", "color", value("primary_color", "#00A6F4"), { documentation: "Primary colour" }),
				config("nsfw_visible", "0|1", value("nsfw_visible", "0"), { documentation: "Sensitive albums visible" }),
				config("dropbox_key", "string", value("dropbox_key", ""), { documentation: "Dropbox API key" }),
				config("license_key", "string", value("license_key", ""), { documentation: "Supporter licence key" }),
				config("sorting_photos_col", "string", value("sorting_photos_col", "taken_at"), { documentation: "Sorting column of photos" }),
			],
			2,
		),
		category(
			"Frame",
			[
				config("mod_frame_enabled", "0|1", value("mod_frame_enabled", "0"), { documentation: "Enable Mod Frame" }),
				config("frame_refresh", "int", value("frame_refresh", "30"), { documentation: "Refresh of the frame", is_expert: true }),
			],
			20,
		),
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

const slotStub = { template: "<div><slot /></div>" };
const headerStub = { template: '<header><slot name="left" /><slot /></header>' };
const textareaStub = {
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<textarea :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};
// General's own ids must leave the document while searching.
const generalStub = {
	props: ["configs", "hash"],
	template: '<div data-general><input id="pp_dialog_nsfw_visible" /></div>',
};
// A child that writes through the store as General does: `save` writes one key with `setConfigs`.
const writerStub = {
	props: ["configs", "hash"],
	setup() {
		const { write, pendingValue: pending } = useSettingsStore();
		function save(key = "nsfw_visible", value = "1") {
			return write([{ key, value }], () => SettingsService.setConfigs({ configs: [{ key, value }] }).then((r) => r.data));
		}
		return { write, pending, save };
	},
	template: '<div data-general><button type="button" id="writer" @click="save().catch(() => {})" /></div>',
};
type Writer = {
	write: (values: { key: string; value: string }[], send: () => Promise<unknown>) => Promise<boolean>;
	pending: (key: string) => string | undefined;
	save: (key?: string, value?: string) => Promise<boolean>;
};

const collapsibleStub = { template: '<div><slot /><slot name="content" /></div>' };
const formFieldStub = { props: ["label"], template: '<div><slot /><slot name="hint" /></div>' };
const pageStubs = {
	...stubs,
	UCollapsible: collapsibleStub,
	Collapsible: collapsibleStub,
	UFormField: formFieldStub,
	FormField: formFieldStub,
	UHeader: headerStub,
	Header: headerStub,
	UTextarea: textareaStub,
	Textarea: textareaStub,
	RouterLink: slotStub,
	OpenLeftMenu: true,
	LoadingProgress: true,
	General: generalStub,
	AllSettings: { template: "<div data-all-settings />" },
};

let wrapper: VueWrapper | undefined;

async function mountSettings(tab = "", extraStubs: Record<string, unknown> = {}) {
	route.params.tab = tab;
	wrapper = mount(Settings, {
		props: { tab },
		global: { mocks: { $t: (key: string) => key }, stubs: { ...pageStubs, ...extraStubs } },
		attachTo: document.body,
	});
	await flushPromises();
	return wrapper;
}

function searchField(): HTMLInputElement {
	return document.querySelector("input[type='search']") as HTMLInputElement;
}

async function type(input: HTMLInputElement | HTMLTextAreaElement, text: string) {
	input.value = text;
	input.dispatchEvent(new Event("input"));
	await nextTick();
}

async function search(text: string) {
	await type(searchField(), text);
}

function liveRegion(): HTMLElement | null {
	return document.querySelector(".sr-only[role='status']");
}

function isSearching(): boolean {
	return wrapper!.findComponent(SettingsSearchResults).exists();
}

function toolbar() {
	return wrapper!.findComponent(ConfirmSave);
}

function saveButton() {
	return wrapper!.findAll("button").find((b) => b.text() === "settings.all.save");
}

async function clickSave() {
	await saveButton()!.trigger("click");
	await flushPromises();
}

/** Every request settled, and a task later, when the page puts focus back (FR-139-18). */
async function settled() {
	await flushPromises();
	await new Promise((resolve) => setTimeout(resolve));
}

function count(id: string): number {
	return document.querySelectorAll(`#${id}`).length;
}

function rowOf(key: string): HTMLElement {
	return document.getElementById(key)!.closest(".relative") as HTMLElement;
}

function hasResetIcon(key: string): boolean {
	return rowOf(key).querySelector("[data-icon='lucide:circle-alert']") !== null;
}

function checked(key: string): string | null {
	return document.getElementById(key)!.getAttribute("aria-checked");
}

/** The hex input of the only colour field shown (ColorField sets no id). */
function hexInput(): HTMLInputElement {
	return document.querySelector("input[placeholder='#000000']") as HTMLInputElement;
}

async function toggle(key: string) {
	document.getElementById(key)!.click();
	await nextTick();
}

async function pickColour() {
	(document.querySelector("[data-picker]") as HTMLElement).click();
	await nextTick();
}

describe("v8 Settings", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		window.scrollTo = vi.fn() as unknown as typeof window.scrollTo;
		// A one-off answer a test left unused must not reach the next test.
		Object.values(SettingsService).forEach((fn) => vi.mocked(fn).mockReset());
		vi.mocked(SettingsService.init).mockResolvedValue({ data: { default_old_settings: false, default_expert_settings: false } } as never);
		vi.mocked(SettingsService.getAll).mockImplementation(() => Promise.resolve({ data: freshConfigs() } as never));
		vi.mocked(SettingsService.setConfigs).mockImplementation(() => Promise.resolve({ data: freshConfigs() } as never));
		vi.mocked(SettingsService.getLanguages).mockResolvedValue({ data: ["en"] } as never);
		vi.mocked(SettingsService.getCss).mockResolvedValue({ data: "body {}" } as never);
		vi.mocked(SettingsService.getJs).mockResolvedValue({ data: "" } as never);
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.clearAllMocks();
		vi.useRealTimers();
	});

	describe("search field (FR-139-01, FR-139-08)", () => {
		for (const tab of ["", "Gallery", "CssJs", "all"]) {
			it(`is shown with its accessible name on the tab '${tab}'`, async () => {
				await mountSettings(tab);

				const field = searchField();
				expect(field).not.toBeNull();
				expect(field.getAttribute("aria-label")).toBe("settings.search.placeholder");
				expect(field.getAttribute("placeholder")).toBe("settings.search.placeholder");
				expect(field.getAttribute("icon")).toBe("lucide:search");
			});
		}

		it("shows the results in place of the sidebar and the tab content, without touching the route (FR-139-03, S-139-13)", async () => {
			await mountSettings("Gallery");
			expect(isSearching()).toBe(false);

			await search("frame");

			expect(isSearching()).toBe(true);
			expect(wrapper!.find("nav").isVisible()).toBe(false);
			expect(push).not.toHaveBeenCalled();
			expect(route.params.tab).toBe("Gallery");
		});

		it("treats a whitespace-only query as no search (S-139-07)", async () => {
			await mountSettings("Gallery");

			await search("   ");

			expect(isSearching()).toBe(false);
			expect(wrapper!.find("nav").isVisible()).toBe(true);
		});
	});

	describe("live region (FR-139-05, S-139-06)", () => {
		it("is empty before a query and while matches show, and announces no match", async () => {
			await mountSettings();
			expect(liveRegion()).not.toBeNull();
			expect(liveRegion()!.textContent!.trim()).toBe("");

			await search("frame");
			expect(liveRegion()!.textContent!.trim()).toBe("");

			await search("xyzzy");
			expect(liveRegion()!.textContent!.trim()).toBe("settings.search.no_results");
			expect(wrapper!.findComponent(SettingsSearchResults).element.contains(liveRegion())).toBe(false);
		});
	});

	describe("Escape (FR-139-06, S-139-08)", () => {
		function escape(target: Element, isComposing = false) {
			target.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true, isComposing }));
		}

		it("clears the query and shows the tab again", async () => {
			await mountSettings("Gallery");
			await search("frame");

			escape(searchField());
			await nextTick();

			expect(searchField().value).toBe("");
			expect(isSearching()).toBe(false);
			expect(wrapper!.find("nav").isVisible()).toBe(true);
		});

		it("does nothing on an empty field", async () => {
			await mountSettings("Gallery");

			escape(searchField());
			await nextTick();

			expect(searchField().value).toBe("");
			expect(isSearching()).toBe(false);
		});

		it("leaves the query alone in a result's control and while an input method composes", async () => {
			await mountSettings("Gallery");
			await search("title");

			escape(document.getElementById("site_title")!);
			escape(searchField(), true);
			await nextTick();

			expect(searchField().value).toBe("title");
			expect(isSearching()).toBe(true);
		});
	});

	describe("toolbar (FR-139-09, S-139-12, S-139-15)", () => {
		for (const tab of ["", "Gallery", "CssJs", "all"]) {
			it(`is expanded with Expert Mode enabled while searching on the tab '${tab}'`, async () => {
				await mountSettings(tab);
				const collapsed = tab === "" || tab === "CssJs";
				expect(toolbar().props("isCollapsed")).toBe(collapsed);

				await search("frame");
				expect(toolbar().props("isCollapsed")).toBe(false);
				expect(toolbar().props("hasExperts")).toBe(true);
				expect(toolbar().props("areAllSettingsEnabled")).toBe(false);
				expect(toolbar().props("isSearching")).toBe(true);

				await search("");
				expect(toolbar().props("isCollapsed")).toBe(collapsed);
				expect(toolbar().props("areAllSettingsEnabled")).toBe(tab === "all");
				expect(toolbar().props("isSearching")).toBe(false);
			});
		}
	});

	describe("Save in the results (FR-139-07, S-139-09)", () => {
		it("stores the edit, keeps the query and reloads", async () => {
			await mountSettings();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");

			await clickSave();

			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "site_title", value: "Photos" }] });
			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
			expect(searchField().value).toBe("title");
			expect(isSearching()).toBe(true);
		});

		it("keeps the query and the edit when Save fails", async () => {
			vi.mocked(SettingsService.setConfigs).mockRejectedValue({ response: { data: { message: "nope" } } });
			await mountSettings();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");

			await clickSave();

			expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
			expect(searchField().value).toBe("title");
			expect(saveButton()).toBeDefined();
			expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
		});
	});

	it("shows the field and the empty state for every query after a failed first load (FR-139-01, S-139-33)", async () => {
		vi.mocked(SettingsService.getAll).mockRejectedValue({ response: { data: { message: "nope" } } });
		await mountSettings();

		expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
		expect(searchField()).not.toBeNull();
		await search("title");

		expect(wrapper!.find("[data-empty]").exists()).toBe(true);
		expect(liveRegion()!.textContent!.trim()).toBe("settings.search.no_results");
	});

	it("keeps a pending edit on screen when a search starts during a reload, and Save sends it (FR-139-10, S-139-19)", async () => {
		await mountSettings("Gallery", { General: writerStub });
		await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
		route.params.tab = "";
		await flushPromises();
		const reload = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
		vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ nsfw_visible: "1" }) } as never);
		vi.mocked(SettingsService.getAll).mockReturnValueOnce(reload.promise as never);

		document.getElementById("writer")!.click();
		await flushPromises();
		await search("title");
		expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
		reload.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
		await flushPromises();

		expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
		await clickSave();
		expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "site_title", value: "Photos" }] });
	});

	describe("tab contents while searching (FR-139-13, S-139-21)", () => {
		it("keeps unsaved CSS of Custom CSS & JS without loading the files again", async () => {
			await mountSettings("CssJs", { CssJs: false });
			const css = () => document.querySelector("textarea") as HTMLTextAreaElement;
			await type(css(), "a { color: red; }");

			await search("frame");
			expect(css().closest("[style*='display: none']")).not.toBeNull();
			await search("");

			expect(css().value).toBe("a { color: red; }");
			expect(SettingsService.getCss).toHaveBeenCalledTimes(1);
		});

		it("unmounts General while searching and mounts it again after", async () => {
			await mountSettings();
			expect(count("pp_dialog_nsfw_visible")).toBe(1);

			await search("frame");
			expect(count("pp_dialog_nsfw_visible")).toBe(0);

			await search("");
			expect(count("pp_dialog_nsfw_visible")).toBe(1);
		});

		it("unmounts a category tab while searching, so each config-key id occurs once", async () => {
			await mountSettings("Gallery");
			expect(wrapper!.findAllComponents(ConfigGroup)).toHaveLength(1);

			await search("title");
			const results = wrapper!.findComponent(SettingsSearchResults).element;
			expect(wrapper!.findAllComponents(ConfigGroup).every((g) => results.contains(g.element))).toBe(true);
			expect(count("site_title")).toBe(1);

			await search("");
			expect(wrapper!.findAllComponents(ConfigGroup)).toHaveLength(1);
			expect(count("site_title")).toBe(1);
		});
	});

	describe("legend and sidebar colour", () => {
		// `text-primary` is 2.72:1 on white; the light theme takes the 700 shade, the dark theme keeps its colour.
		function expectDarkerShade(elements: DOMWrapper<Element>[]) {
			expect(elements.length).toBeGreaterThan(0);
			for (const element of elements) {
				expect(element.classes()).toEqual(expect.arrayContaining(["text-primary-700", "dark:text-primary"]));
				expect(element.classes()).not.toContain("text-primary");
			}
		}

		function legends() {
			return wrapper!.findAll("legend").filter((l) => l.isVisible());
		}

		for (const tab of ["Gallery", "CssJs"]) {
			it(`on the tab '${tab}' and its sidebar entry`, async () => {
				await mountSettings(tab, { CssJs: false });

				expectDarkerShade(legends());
				expectDarkerShade(wrapper!.findAll("nav a.font-semibold"));
			});
		}

		it("in the search results", async () => {
			await mountSettings("Gallery");
			await search("frame");

			expect(isSearching()).toBe(true);
			expectDarkerShade(legends());
		});
	});

	it("drops a colour picked less than 300 ms before a search, so Save sends nothing for it (FR-139-13, S-139-27)", async () => {
		await mountSettings("Gallery");
		vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] });

		(document.querySelector("[data-picker]") as HTMLElement).click();
		vi.advanceTimersByTime(100);
		await search("gallery");
		vi.advanceTimersByTime(300);
		await nextTick();

		expect(saveButton()).toBeUndefined();
		expect(hexInput().value).toBe("#00A6F4");
		vi.useRealTimers();
		await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
		await clickSave();
		expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "site_title", value: "Photos" }] });
	});

	it("sends nothing for a password typed and erased in Old settings style (FR-139-12, S-139-22)", async () => {
		await mountSettings("Gallery");
		useLycheeStateStore().is_old_style = true;
		await nextTick();
		const password = document.getElementById("gallery_password") as HTMLInputElement;
		expect(password.type).toBe("password");

		await type(password, "secret");
		await type(password, "");
		await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
		await clickSave();

		expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "site_title", value: "Photos" }] });
	});

	describe("what stays pending after a write and a reload (FR-139-16, FR-139-17)", () => {
		const reloadFails = () => vi.mocked(SettingsService.getAll).mockRejectedValueOnce({ response: { data: { message: "down" } } });

		it("Save succeeds and the reload fails: the field shows the saved value and nothing is pending (S-139-35)", async () => {
			await mountSettings("Frame");
			await toggle("mod_frame_enabled");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ mod_frame_enabled: "1" }) } as never);
			reloadFails();

			await clickSave();

			// The save succeeded; the failed reload is reported by the error overlay of the request, not by a toast.
			expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "success" }));
			expect(toastAdd).not.toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
			expect(checked("mod_frame_enabled")).toBe("true");
			expect(hasResetIcon("mod_frame_enabled")).toBe(false);
			expect(saveButton()).toBeUndefined();

			await toggle("mod_frame_enabled");
			expect(checked("mod_frame_enabled")).toBe("false");
			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenLastCalledWith({ configs: [{ key: "mod_frame_enabled", value: "0" }] });
		});

		it("Save fails without an answer: the edit stays pending until the reload returns it as stored (S-139-36)", async () => {
			await mountSettings("Frame");
			await toggle("mod_frame_enabled");
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));
			const reload = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reload.promise as never);

			await clickSave();
			expect(saveButton()).toBeDefined();

			reload.resolve({ data: freshConfigs({ mod_frame_enabled: "1" }) });
			await flushPromises();
			// The write ends once its reload has settled, so its toast comes then (DO-139-05).
			expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
			expect(saveButton()).toBeUndefined();
			expect(checked("mod_frame_enabled")).toBe("true");
			expect(hasResetIcon("mod_frame_enabled")).toBe(false);
		});

		it("Save fails and the server stored nothing: the edit stays pending after the reload (S-139-36)", async () => {
			await mountSettings("Frame");
			await toggle("mod_frame_enabled");
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			await clickSave();

			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
			expect(saveButton()).toBeDefined();
			expect(checked("mod_frame_enabled")).toBe("true");
			expect(hasResetIcon("mod_frame_enabled")).toBe(true);
		});

		it("keeps an edit that arrives while Save is open (FR-139-17)", async () => {
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const written = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] });

			await pickColour();
			await saveButton()!.trigger("click");
			vi.advanceTimersByTime(300);
			vi.useRealTimers();
			written.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();

			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "site_title", value: "Photos" }] });
			expect(saveButton()).toBeDefined();
			expect(hexInput().value).toBe("#FF2056");
			expect(hasResetIcon("site_title")).toBe(false);
		});

		it("keeps a newer value of a sent key pending, while the loaded config holds the sent one (FR-139-17)", async () => {
			await mountSettings("Gallery");
			await type(hexInput(), "#BBBBBB");
			const written = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: freshConfigs({ accent_color: "#BBBBBB" }) } as never);
			vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] });

			await pickColour();
			await saveButton()!.trigger("click");
			vi.advanceTimersByTime(300);
			vi.useRealTimers();
			written.resolve({ data: freshConfigs({ accent_color: "#BBBBBB" }) });
			await flushPromises();

			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "accent_color", value: "#BBBBBB" }] });
			expect(saveButton()).toBeDefined();
			expect(hexInput().value).toBe("#FF2056");
			(hexInput().closest(".relative")!.querySelector("[data-icon='lucide:circle-alert']") as HTMLElement).click();
			await nextTick();
			expect(hexInput().value).toBe("#BBBBBB");
		});

		it("applies the stored configs that Save returns, even when the reload fails (FR-139-17)", async () => {
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: freshConfigs({}, false) } as never);
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, " Photos ");
			await type(document.getElementById("gallery_password") as HTMLInputElement, "secret");
			expect(rowOf("gallery_password").textContent).toContain("settings.password_field.not_set");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ site_title: "Photos" }, true) } as never);
			reloadFails();

			await clickSave();

			expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
			expect(hasResetIcon("site_title")).toBe(false);
			expect((document.getElementById("gallery_password") as HTMLInputElement).value).toBe("");
			expect(rowOf("gallery_password").textContent).not.toContain("settings.password_field.not_set");
			expect(saveButton()).toBeUndefined();
		});

		it("keeps a pending password clear across a reload, as the stored password never reaches the page", async () => {
			await mountSettings("Gallery");
			await rowOf("gallery_password")
				.querySelectorAll("button")
				.forEach((b) => b.textContent?.includes("settings.password_field.clear") && b.click());
			await nextTick();
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			await clickSave();

			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
			expect(saveButton()).toBeDefined();
			expect(rowOf("gallery_password").textContent).toContain("settings.password_field.not_set");
		});

		it("applies the colour scheme after a Save by the value it sent (FR-145-06)", async () => {
			await mountSettings("System");
			wrapper!
				.findAllComponents(SelectOptionsField)
				.find((field) => (field.props() as { config: { key: string } }).config.key === "color_scheme")!
				.vm.$emit("filled", "color_scheme", "dark");
			await nextTick();

			await clickSave();

			expect(document.body.classList.contains("dark")).toBe(true);
			document.body.classList.remove("dark");
		});

		it("keeps the results and the saved values when the reload after a Save in them fails (S-139-29)", async () => {
			await mountSettings();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ site_title: "Photos" }) } as never);
			reloadFails();

			await clickSave();

			expect(isSearching()).toBe(true);
			expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
			expect(hasResetIcon("site_title")).toBe(false);
			expect(saveButton()).toBeUndefined();
		});
	});

	describe("the source an upload sets beside a background (FR-146-07, S-146-14)", () => {
		const MARKER = "site:0123456789abcdef.jpg";
		const MODE_RANGE = "static|photo_id|random|latest_album_cover|random_from_album";
		const pressed = (key: string) => rowOf(key).querySelector("button[data-color='primary']")?.textContent?.trim();

		function withBackgrounds(mode: string, landscape = "", portrait = "") {
			return [
				...freshConfigs(),
				category(
					"Landing",
					[
						config("landing_background_landscape", "string", landscape),
						config("landing_background_landscape_mode", MODE_RANGE, mode),
						config("landing_background_portrait", "string", portrait),
						config("landing_background_portrait_mode", MODE_RANGE, mode),
					],
					30,
				),
			];
		}

		/** A write from General, as it sends it; its reload brings the stored source `reloaded`, another editor's. */
		async function generalWrite(reloaded: string, landscape = "") {
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: withBackgrounds("static") } as never);
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds(reloaded, landscape) } as never);
			await useSettingsStore().write([{ key: "nsfw_visible", value: "1" }], () =>
				SettingsService.setConfigs({ configs: [{ key: "nsfw_visible", value: "1" }] }).then((r) => r.data),
			);
			await flushPromises();
		}

		it("keeps the upload's URL source pending through a reload, shows it as changed and sends it with the marker", async () => {
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds("static") } as never);
			await mountSettings("Landing");
			// What an upload in All settings fills (ConfigGroup.test.ts): the marker and `static`, the saved source here.
			useSettingsStore().update("landing_background_landscape", MARKER);
			useSettingsStore().update("landing_background_landscape_mode", "static");

			await generalWrite("random_from_album");

			expect(pressed("landing_background_landscape_mode")).toBe("static");
			expect(hasResetIcon("landing_background_landscape_mode")).toBe(true);
			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenLastCalledWith({
				configs: [
					{ key: "landing_background_landscape", value: MARKER },
					{ key: "landing_background_landscape_mode", value: "static" },
				],
			});
		});

		it("keeps no source once it is reverted, and none for a typed marker", async () => {
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds("static") } as never);
			await mountSettings("Landing");
			useSettingsStore().update("landing_background_landscape", MARKER);
			useSettingsStore().update("landing_background_landscape_mode", "static");
			useSettingsStore().revert("landing_background_landscape_mode");
			useSettingsStore().update("landing_background_portrait", MARKER);

			await generalWrite("random_from_album");

			expect(pressed("landing_background_landscape_mode")).toBe("random_from_album");
			expect(hasResetIcon("landing_background_landscape_mode")).toBe(false);
			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenLastCalledWith({
				configs: [
					{ key: "landing_background_landscape", value: MARKER },
					{ key: "landing_background_portrait", value: MARKER },
				],
			});
		});
		it("drops a marker the reload returns as stored, and the source beside it with it (FR-139-17)", async () => {
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds("static") } as never);
			await mountSettings("Landing");
			useSettingsStore().update("landing_background_landscape", MARKER);
			useSettingsStore().update("landing_background_landscape_mode", "static");

			await generalWrite("static", MARKER);

			expect(useSettingsStore().modified).toEqual([]);
			expect(saveButton()).toBeUndefined();
		});

		it("keeps a source that differs from the reload once the marker is stored: the upload's and one picked after it", async () => {
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds("photo_id") } as never);
			await mountSettings("Landing");
			useSettingsStore().update("landing_background_landscape", MARKER);
			useSettingsStore().update("landing_background_landscape_mode", "static");
			useSettingsStore().update("landing_background_portrait", MARKER);
			useSettingsStore().update("landing_background_portrait_mode", "random");

			// Another editor saved both markers, under `random_from_album`.
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: withBackgrounds("static") } as never);
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: withBackgrounds("random_from_album", MARKER, MARKER) } as never);
			await useSettingsStore().write([{ key: "nsfw_visible", value: "1" }], () =>
				SettingsService.setConfigs({ configs: [{ key: "nsfw_visible", value: "1" }] }).then((r) => r.data),
			);
			await flushPromises();

			expect(useSettingsStore().modified).toEqual([
				{ key: "landing_background_landscape_mode", value: "static" },
				{ key: "landing_background_portrait_mode", value: "random" },
			]);
			expect(pressed("landing_background_landscape_mode")).toBe("static");
			expect(hasResetIcon("landing_background_landscape_mode")).toBe(true);
		});
	});

	describe("one write at a time (FR-139-18, DO-139-05, S-139-30)", () => {
		type Answer = { data: App.Http.Resources.Models.ConfigCategoryResource[] };

		function content(): HTMLFieldSetElement {
			return document.querySelector("nav")!.closest("fieldset") as HTMLFieldSetElement;
		}

		function writer(): Writer {
			return wrapper!.findComponent(writerStub).vm as unknown as Writer;
		}

		function deferWrite() {
			const written = deferred<Answer>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			const reloaded = deferred<Answer>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reloaded.promise as never);
			return { written, reloaded };
		}

		it("closes the content and shows Save loading until the write and its reload have settled", async () => {
			await mountSettings("Gallery");
			expect(content().disabled).toBe(false);
			expect(content().getAttribute("role")).toBe("none");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const { written, reloaded } = deferWrite();

			await saveButton()!.trigger("click");
			await saveButton()!.trigger("click");

			expect(content().disabled).toBe(true);
			expect(content().className).toContain("pointer-events-none");
			expect(content().contains(searchField())).toBe(false);
			expect(toolbar().props("isSaving")).toBe(true);
			expect(SettingsService.setConfigs).toHaveBeenCalledTimes(1);

			written.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			expect(content().disabled).toBe(true);

			reloaded.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			expect(content().disabled).toBe(false);
			expect(content().className).not.toContain("pointer-events-none");
			expect(toolbar().props("isSaving")).toBe(false);
		});

		it("sends nothing for a Save with nothing pending", async () => {
			await mountSettings("Gallery");

			toolbar().vm.$emit("save");
			await flushPromises();

			expect(SettingsService.setConfigs).not.toHaveBeenCalled();
			expect(SettingsService.getAll).toHaveBeenCalledTimes(1);
		});

		it("keeps a write made while busy as a pending edit and sends nothing", async () => {
			await mountSettings("", { General: writerStub });
			deferWrite();
			void writer().save();
			await nextTick();
			const send = vi.fn(() => Promise.resolve());

			const result = await writer().write([{ key: "primary_color", value: "#123456" }], send);

			expect(result).toBe(false);
			expect(send).not.toHaveBeenCalled();
			expect(writer().pending("primary_color")).toBe("#123456");
			expect(saveButton()).toBeDefined();
		});

		it("gives a pending edit of the written key the written value at once", async () => {
			await mountSettings("Gallery", { General: writerStub });
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			route.params.tab = "";
			await flushPromises();
			deferWrite();

			void writer().save("site_title", "Other");
			await nextTick();

			expect(writer().pending("site_title")).toBe("Other");
		});

		it("reloads after a failed write too, then rejects", async () => {
			await mountSettings("", { General: writerStub });
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			await expect(writer().save()).rejects.toThrow("Network Error");

			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
			expect(content().disabled).toBe(false);
		});

		it("sets a key written without returned configs (Register) to the value sent, trimmed as the server does", async () => {
			await mountSettings("", { General: writerStub });
			const hash = wrapper!.findComponent(writerStub).props("hash");
			vi.mocked(SettingsService.getAll).mockRejectedValueOnce(new Error("Network Error"));

			const result = await writer().write([{ key: "license_key", value: " KEY\u200B" }], () => Promise.resolve());
			await flushPromises();

			expect(result).toBe(true);
			const configs = wrapper!.findComponent(writerStub).props("configs") as App.Http.Resources.Models.ConfigCategoryResource[];
			expect(configs.flatMap((c) => c.configs).find((c) => c.key === "license_key")?.value).toBe("KEY");
			expect(wrapper!.findComponent(writerStub).props("hash")).not.toBe(hash);
			expect(saveButton()).toBeUndefined();
		});

		it("stays busy when the page is left and entered again during a write, until the write has settled", async () => {
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const written = deferred<Answer>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			await saveButton()!.trigger("click");

			wrapper!.unmount();
			await mountSettings("Gallery");
			expect(content().disabled).toBe(true);

			written.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			expect(content().disabled).toBe(false);
		});

		it("forgets the pending edits when the page is left", async () => {
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			expect(useSettingsStore().modified).toEqual([{ key: "site_title", value: "Photos" }]);

			wrapper!.unmount();
			wrapper = undefined;

			expect(useSettingsStore().modified).toEqual([]);
		});

		for (const late of ["answers", "fails"]) {
			it(`ignores a load of an earlier visit that ${late} late`, async () => {
				const earlier = deferred<Answer>();
				vi.mocked(SettingsService.getAll).mockReturnValueOnce(earlier.promise as never);
				await mountSettings("Gallery");
				wrapper!.unmount();
				await mountSettings("Gallery");
				// The pending edit equals the earlier visit's value, so applying that load would drop it.
				await type(document.getElementById("site_title") as HTMLInputElement, "Photos");

				if (late === "answers") {
					earlier.resolve({ data: freshConfigs({ site_title: "Photos" }) });
				} else {
					earlier.reject({ response: { data: { message: "down" } } });
				}
				await flushPromises();

				const store = useSettingsStore();
				expect(store.configs!.flatMap((c) => c.configs).find((c) => c.key === "site_title")?.value).toBe("Lychee");
				expect(store.modified).toEqual([{ key: "site_title", value: "Photos" }]);
				expect(toastAdd).not.toHaveBeenCalled();
			});
		}

		it("applies only the newest load when the reload of a write answers before the mount load of the next visit", async () => {
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const written = deferred<Answer>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			await saveButton()!.trigger("click");
			wrapper!.unmount();
			const mountLoad = deferred<Answer>();
			const reload = deferred<Answer>();
			vi.mocked(SettingsService.getAll)
				.mockReturnValueOnce(mountLoad.promise as never)
				.mockReturnValueOnce(reload.promise as never);
			await mountSettings("Gallery");

			written.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			reload.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			// The pending edit equals the older load's value, so applying that load would drop it.
			await type(document.getElementById("site_title") as HTMLInputElement, "Lychee");
			mountLoad.resolve({ data: freshConfigs() });
			await flushPromises();

			const store = useSettingsStore();
			expect(store.configs!.flatMap((c) => c.configs).find((c) => c.key === "site_title")?.value).toBe("Photos");
			expect(store.modified).toEqual([{ key: "site_title", value: "Lychee" }]);
		});

		describe("focus", () => {
			it("goes back to the control that started a write once it has settled", async () => {
				await mountSettings("", { General: writerStub });
				const control = document.getElementById("writer") as HTMLButtonElement;
				const { written, reloaded } = deferWrite();
				control.focus();

				control.click();
				await nextTick();
				control.blur();
				written.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
				reloaded.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
				await settled();

				expect(document.activeElement).toBe(control);
			});

			it("goes to the search field once Save has stored the last pending edit", async () => {
				await mountSettings("Gallery");
				await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
				vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ site_title: "Photos" }) } as never);
				(saveButton()!.element as HTMLButtonElement).focus();

				await saveButton()!.trigger("click");
				await settled();

				expect(saveButton()).toBeUndefined();
				expect(document.activeElement).toBe(searchField());
			});

			it("stays where the user moved it during the write", async () => {
				await mountSettings("", { General: writerStub });
				const { written, reloaded } = deferWrite();
				const control = document.getElementById("writer") as HTMLButtonElement;
				control.focus();

				control.click();
				await nextTick();
				searchField().focus();
				written.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
				reloaded.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
				await settled();

				expect(document.activeElement).toBe(searchField());
			});

			for (const success of [true, false]) {
				it(`goes ${success ? "to the search field once a successful Register has removed its button" : "back to Register after a refused key"}`, async () => {
					await mountSettings("", { General: false });
					await type(document.getElementById("licenseKey") as HTMLInputElement, "KEY");
					vi.mocked(MaintenanceService.register).mockResolvedValueOnce({ data: { success } } as never);
					const register = wrapper!.findAll("button").find((b) => b.text() === "dialogs.register.register")!.element as HTMLButtonElement;
					register.focus();

					register.click();
					await settled();

					expect(register.isConnected).toBe(!success);
					expect(document.activeElement).toBe(success ? searchField() : register);
				});
			}
		});
	});

	describe("General follows modified (FR-139-14, S-139-23 … S-139-25, S-139-30)", () => {
		const realGeneral = { General: false };

		function modified(): { key: string; value: string | null }[] {
			return (wrapper!.vm as unknown as { modified: { key: string; value: string | null }[] }).modified;
		}

		function generalButton(text: string) {
			return wrapper!.findAll("button").find((b) => b.text() === text)!;
		}

		it("shows a Dropbox key edited in the results, and Save sends it (S-139-23)", async () => {
			await mountSettings("", realGeneral);
			await search("dropbox");
			await type(document.getElementById("dropbox_key") as HTMLInputElement, "new-dbx");

			await search("");
			expect((document.getElementById("api_key") as HTMLInputElement).value).toBe("new-dbx");
			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "dropbox_key", value: "new-dbx" }] });
		});

		it("saves a Dropbox key typed in General together with a result (S-139-24)", async () => {
			await mountSettings("", realGeneral);
			await type(document.getElementById("api_key") as HTMLInputElement, "typed-dbx");
			expect(saveButton()).toBeDefined();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const stored = { dropbox_key: "typed-dbx", site_title: "Photos" };
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs(stored) } as never);
			vi.mocked(SettingsService.getAll).mockResolvedValueOnce({ data: freshConfigs(stored) } as never);

			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenCalledWith({
				configs: [
					{ key: "dropbox_key", value: "typed-dbx" },
					{ key: "site_title", value: "Photos" },
				],
			});
			await search("");

			expect((document.getElementById("api_key") as HTMLInputElement).value).toBe("typed-dbx");
			expect(saveButton()).toBeUndefined();
		});

		it("keeps a typed Dropbox key pending when that Save fails (S-139-24)", async () => {
			await mountSettings("", realGeneral);
			await type(document.getElementById("api_key") as HTMLInputElement, "typed-dbx");
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			await clickSave();
			await search("");

			expect((document.getElementById("api_key") as HTMLInputElement).value).toBe("typed-dbx");
			expect(modified()).toEqual([
				{ key: "dropbox_key", value: "typed-dbx" },
				{ key: "site_title", value: "Photos" },
			]);
		});

		it("writes a switch with a pending edit at once, and success drops the edit (S-139-25)", async () => {
			await mountSettings("", realGeneral);
			await search("sensitive");
			await toggle("nsfw_visible");
			await search("");
			expect(checked("pp_dialog_nsfw_visible")).toBe("true");
			const written = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);

			await toggle("pp_dialog_nsfw_visible");
			expect(modified()).toEqual([{ key: "nsfw_visible", value: "0" }]);
			expect(SettingsService.setConfigs).toHaveBeenCalledWith({ configs: [{ key: "nsfw_visible", value: "0" }] });
			written.resolve({ data: freshConfigs() });
			await flushPromises();

			expect(modified()).toEqual([]);
			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
		});

		it("keeps the new value of a key with a pending edit when its write from General fails (S-139-25)", async () => {
			await mountSettings("", realGeneral);
			await search("language");
			(wrapper!.vm as unknown as { update: (key: string, value: string) => void }).update("lang", "de");
			await search("");
			const select = wrapper!.findComponent(SelectLang);
			expect(select.find("[role='combobox']").attributes("data-value")).toBe("de");
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			select.findComponent(stubs.USelectMenu).vm.$emit("update:modelValue", "fr");
			await nextTick();
			expect(modified()).toEqual([{ key: "lang", value: "fr" }]);
			await flushPromises();

			expect(SettingsService.getAll).toHaveBeenCalledTimes(2);
			expect(modified()).toEqual([{ key: "lang", value: "fr" }]);
		});

		it("shows the stored value again after a failed write of a switch without a pending edit (S-139-25)", async () => {
			await mountSettings("", realGeneral);
			vi.mocked(SettingsService.setConfigs).mockRejectedValueOnce(new Error("Network Error"));

			await toggle("pp_dialog_nsfw_visible");
			await flushPromises();

			expect(checked("pp_dialog_nsfw_visible")).toBe("false");
			expect(modified()).toEqual([]);
		});

		it("keeps a key that Register refused, with the error message (S-139-25)", async () => {
			await mountSettings("", realGeneral);
			await type(document.getElementById("licenseKey") as HTMLInputElement, "BADKEY");
			vi.mocked(MaintenanceService.register).mockResolvedValueOnce({ data: { success: false } } as never);

			await generalButton("dialogs.register.register").trigger("click");
			await flushPromises();

			expect(MaintenanceService.register).toHaveBeenCalledWith("BADKEY");
			expect((document.getElementById("licenseKey") as HTMLInputElement).value).toBe("BADKEY");
			expect(wrapper!.text()).toContain("dialogs.register.invalid_license");
			expect(modified()).toEqual([{ key: "license_key", value: "BADKEY" }]);
		});

		it("drops a pending edit on a reset in General without a request (S-139-25)", async () => {
			await mountSettings("", realGeneral);
			await search("sorting");
			(wrapper!.vm as unknown as { update: (key: string, value: string) => void }).update("sorting_photos_col", "title");
			await search("");
			const reset = document.getElementById("sorting_photos_col")!.closest(".flex")!.querySelector("[data-icon='lucide:circle-alert']");

			(reset as HTMLElement).click();
			await flushPromises();

			expect(modified()).toEqual([]);
			expect(SettingsService.setConfigs).not.toHaveBeenCalled();
		});

		it("keeps a colour changed in General while another General write runs as a pending edit (S-139-30)", async () => {
			await mountSettings("", realGeneral);
			const written = deferred<{ data: App.Http.Resources.Models.ConfigCategoryResource[] }>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			await toggle("pp_dialog_nsfw_visible");

			await type(hexInput(), "#123456");
			expect(SettingsService.setConfigs).toHaveBeenCalledTimes(1);
			written.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
			await flushPromises();

			expect(modified()).toEqual([{ key: "primary_color", value: "#123456" }]);
			await clickSave();
			expect(SettingsService.setConfigs).toHaveBeenLastCalledWith({ configs: [{ key: "primary_color", value: "#123456" }] });
		});
	});

	describe("the view changes only when the page is not busy (FR-139-15, S-139-26, S-139-28, S-139-29)", () => {
		type Answer = { data: App.Http.Resources.Models.ConfigCategoryResource[] };
		const realGeneral = { General: false };

		function deferWrite() {
			const written = deferred<Answer>();
			vi.mocked(SettingsService.setConfigs).mockReturnValueOnce(written.promise as never);
			const reloaded = deferred<Answer>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reloaded.promise as never);
			return { written, reloaded };
		}

		function generalMounted(): boolean {
			return document.getElementById("pp_dialog_nsfw_visible") !== null;
		}

		it("opens the results on a query typed during a General write once the write and its reload have settled (S-139-26, S-139-28)", async () => {
			await mountSettings("", realGeneral);
			const { written, reloaded } = deferWrite();
			await toggle("pp_dialog_nsfw_visible");

			await search("sensitive");
			expect(isSearching()).toBe(false);
			expect(generalMounted()).toBe(true);
			written.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
			await flushPromises();
			expect(isSearching()).toBe(false);
			expect(generalMounted()).toBe(true);
			expect(toolbar().props("isCollapsed")).toBe(true);
			expect(toolbar().props("hasExperts")).toBe(false);

			reloaded.resolve({ data: freshConfigs({ nsfw_visible: "1" }) });
			await flushPromises();
			expect(isSearching()).toBe(true);
			expect(generalMounted()).toBe(false);
			expect(checked("nsfw_visible")).toBe("true");
			expect(toolbar().props("isCollapsed")).toBe(false);
		});

		it("opens the results on a query typed during a Save only once the Save and its reload have settled (S-139-28)", async () => {
			await mountSettings("Gallery");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			const { written, reloaded } = deferWrite();

			await saveButton()!.trigger("click");
			await search("title");
			expect(isSearching()).toBe(false);
			written.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			expect(isSearching()).toBe(false);

			reloaded.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();
			expect(isSearching()).toBe(true);
			expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
		});

		it("opens the results after a refused Register with the typed key pending (S-139-26)", async () => {
			await mountSettings("", realGeneral);
			await type(document.getElementById("licenseKey") as HTMLInputElement, "BADKEY");
			const registered = deferred<{ data: { success: boolean } }>();
			vi.mocked(MaintenanceService.register).mockReturnValueOnce(registered.promise as never);
			await wrapper!
				.findAll("button")
				.find((b) => b.text() === "dialogs.register.register")!
				.trigger("click");

			await search("licence");
			expect(isSearching()).toBe(false);
			expect(generalMounted()).toBe(true);
			registered.resolve({ data: { success: false } });
			await flushPromises();

			expect(isSearching()).toBe(true);
			expect((document.getElementById("license_key") as HTMLInputElement).value).toBe("BADKEY");
		});

		it("keeps the results with the query during the reload after a Save in them (S-139-29)", async () => {
			await mountSettings();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ site_title: "Photos" }) } as never);
			const reloaded = deferred<Answer>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reloaded.promise as never);

			await clickSave();
			expect(isSearching()).toBe(true);
			reloaded.resolve({ data: freshConfigs({ site_title: "Photos" }) });
			await flushPromises();

			expect(isSearching()).toBe(true);
			expect(searchField().value).toBe("title");
			expect((document.getElementById("site_title") as HTMLInputElement).value).toBe("Photos");
		});

		it("keeps the last matches when the query is cleared during that reload, then shows the saved value in General (S-139-29)", async () => {
			await mountSettings("", realGeneral);
			await search("dropbox");
			await type(document.getElementById("dropbox_key") as HTMLInputElement, "new-dbx");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ dropbox_key: "new-dbx" }) } as never);
			const reloaded = deferred<Answer>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reloaded.promise as never);

			await clickSave();
			await search("");
			expect(isSearching()).toBe(true);
			expect(rowOf("dropbox_key").style.display).toBe("");
			reloaded.resolve({ data: freshConfigs({ dropbox_key: "new-dbx" }) });
			await flushPromises();

			expect(isSearching()).toBe(false);
			expect((document.getElementById("api_key") as HTMLInputElement).value).toBe("new-dbx");
		});

		it("follows the query once a failed reload has settled (S-139-29)", async () => {
			await mountSettings();
			await search("title");
			await type(document.getElementById("site_title") as HTMLInputElement, "Photos");
			vi.mocked(SettingsService.setConfigs).mockResolvedValueOnce({ data: freshConfigs({ site_title: "Photos" }) } as never);
			const reloaded = deferred<Answer>();
			vi.mocked(SettingsService.getAll).mockReturnValueOnce(reloaded.promise as never);

			await clickSave();
			await search("");
			expect(isSearching()).toBe(true);
			reloaded.reject({ response: { data: { message: "down" } } });
			await flushPromises();

			expect(isSearching()).toBe(false);
			expect(toastAdd).not.toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
		});
	});
});
