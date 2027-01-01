/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSettingsStore } from "@/stores/SettingsState";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import SiteImageService from "@/v8/services/site-image-service";
import { config, stubs } from "./settingsStubs";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/v8/services/site-image-service", () => ({ default: { upload: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
// The colour picker's Vue package imports its stylesheet, which Node cannot load.
vi.mock("@dayflow/blossom-color-picker-vue", () => ({ BlossomColorPicker: { template: "<div />" } }));
vi.mock("@/services/settings-service", () => ({ default: { getLanguages: vi.fn(() => Promise.resolve({ data: ["en", "de"] })) } }));

type Config = App.Http.Resources.Models.ConfigResource;

const configs = [
	config("email", "string", "admin@example.com"),
	config("version", "string", "080000"),
	config("site_title", "string", "Lychee"),
	config("expert_flag", "0|1", "0", { is_expert: true }),
	config("req_flag", "0|1", "0"),
	config("dep_setting", "string", "x", { required_keys: ["req_flag"] }),
	config("expert_dep", "string", "y", { is_expert: true, required_keys: ["req_flag"] }),
];

let wrapper: VueWrapper | undefined;

function mountGroup(props: Record<string, unknown> = {}) {
	wrapper = mount(ConfigGroup, {
		props: { configs, allConfigs: configs, modified: [], ...props },
		global: { mocks: { $t: (key: string) => key }, stubs },
		attachTo: document.body,
	});
	return wrapper;
}

function row(key: string): HTMLElement {
	const control = document.getElementById(key);
	if (control === null) {
		throw new Error(`no control for ${key}`);
	}
	return control.closest(".relative") as HTMLElement;
}

/** The part of a row that is dimmed: always its last child, after the highlight. */
function rowBody(key: string): HTMLElement {
	return row(key).lastElementChild as HTMLElement;
}

function rowFieldset(key: string): HTMLFieldSetElement {
	const body = rowBody(key);
	expect(body.tagName).toBe("FIELDSET");
	return body as HTMLFieldSetElement;
}

function isHighlighted(key: string): boolean {
	return row(key).querySelector(".animate-pulse") !== null;
}

/** Whether `focus()` moves the focus to the control (jsdom focuses only connected, enabled elements). */
function takesFocus(key: string): boolean {
	(document.activeElement as HTMLElement | null)?.blur();
	const control = document.getElementById(key) as HTMLElement;
	control.focus();
	return document.activeElement === control;
}

describe("ConfigGroup", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	describe("rows of the tab views (pinned before the visibility rule moves)", () => {
		it("never shows email and shows version only in Old settings style (S-139-11)", () => {
			mountGroup();
			expect(document.getElementById("email")).toBeNull();
			expect(document.getElementById("version")).toBeNull();
			expect(document.getElementById("site_title")).not.toBeNull();
			wrapper?.unmount();

			useLycheeStateStore().is_old_style = true;
			mountGroup();
			expect(document.getElementById("email")).toBeNull();
			expect(document.getElementById("version")).not.toBeNull();
		});

		it("hides expert settings while Expert Mode is off", () => {
			mountGroup();
			expect(document.getElementById("expert_flag")).toBeNull();
			wrapper?.unmount();

			useLycheeStateStore().is_expert_mode = true;
			mountGroup();
			expect(document.getElementById("expert_flag")).not.toBeNull();
		});

		it("greys out a row whose required keys are off", () => {
			mountGroup();

			expect(rowBody("dep_setting").className).toContain("opacity-50");
			expect(rowBody("dep_setting").className).toContain("pointer-events-none");
			expect(rowBody("site_title").className).not.toContain("opacity-50");
		});

		it("highlights the required setting while a dimmed row is hovered (S-139-10)", async () => {
			mountGroup();

			row("dep_setting").dispatchEvent(new MouseEvent("mouseenter"));
			await wrapper!.vm.$nextTick();
			expect(isHighlighted("req_flag")).toBe(true);

			row("dep_setting").dispatchEvent(new MouseEvent("mouseleave"));
			await wrapper!.vm.$nextTick();
			expect(isHighlighted("req_flag")).toBe(false);
		});
	});

	describe("Old settings style (FR-139-12, S-139-22)", () => {
		it("renders PasswordField for a password config and OldField for the others", () => {
			useLycheeStateStore().is_old_style = true;
			const password = config("gallery_password", "password", "", { is_set: true });
			mountGroup({ configs: [password, configs[2]], allConfigs: [password, configs[2]] });

			expect(wrapper!.findAllComponents({ name: "PasswordField" })).toHaveLength(1);
			expect(wrapper!.findAllComponents({ name: "OldField" })).toHaveLength(1);
			expect((document.getElementById("gallery_password") as HTMLInputElement).type).toBe("password");
		});
	});

	describe("site images (Feature 146, FR-146-07, S-146-14)", () => {
		const MARKER = "site:abcdefghijklmnopqrstuvwx.png";

		function logo(value: string, extra: Partial<Config> = {}) {
			return config("site_logo", "site_image", value, extra);
		}

		function mountLogo(siteLogo = logo("")) {
			return mountGroup({ configs: [siteLogo], allConfigs: [siteLogo] });
		}

		function thumbnail() {
			return wrapper!.find(`img[alt="settings.site_image.preview"]`);
		}

		it("renders a site_image config as SiteImageField with the upload inside it, and OldField in Old settings style", () => {
			const logoConfig = logo("");
			mountGroup({ configs: [logoConfig, configs[2]], allConfigs: [logoConfig, configs[2]] });
			expect(wrapper!.findAllComponents({ name: "SiteImageField" })).toHaveLength(1);
			expect(wrapper!.findAllComponents({ name: "StringField" })).toHaveLength(1);
			expect(wrapper!.findAllComponents({ name: "SiteImageUpload" })).toHaveLength(1);
			wrapper!.unmount();

			useLycheeStateStore().is_old_style = true;
			mountGroup({ configs: [logoConfig], allConfigs: [logoConfig] });
			expect(wrapper!.findAllComponents({ name: "SiteImageUpload" })).toHaveLength(0);
			expect(wrapper!.findAllComponents({ name: "OldField" })).toHaveLength(1);
		});

		it("puts the uploaded image into the field and shows it", async () => {
			vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
			mountLogo();

			wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", new File(["png"], "logo.png", { type: "image/png" }));
			await flushPromises();

			expect(wrapper!.emitted("filled")).toEqual([["site_logo", MARKER]]);
			expect((document.getElementById("site_logo") as HTMLInputElement).value).toBe(MARKER);
			expect(thumbnail().attributes("src")).toBe("/uploads/site/new.png");
			// The changed-field icon reverts the upload.
			expect(wrapper!.find('[data-icon="lucide:circle-alert"]').exists()).toBe(true);
		});

		describe("a background whose source is a photo or an album (Q-146-10)", () => {
			const MODES = "static|photo_id|random|latest_album_cover|random_from_album";
			const pressed = (key: string) => row(key).querySelector("button[data-color='primary']")?.textContent?.trim();

			function mountBackground(mode: string) {
				const background = config("landing_background_landscape", "site_image", "");
				const modeConfig = config("landing_background_landscape_mode", MODES, mode);
				const settings = useSettingsStore();
				const group = [modeConfig, background];
				// As the Settings page does: every edit goes to the store.
				return mountGroup({ configs: group, allConfigs: group, modified: settings.modified, onFilled: settings.update });
			}

			async function upload() {
				vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
				wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", new File(["png"], "bg.png", { type: "image/png" }));
				await flushPromises();
			}

			it("switches the source to URL with the upload, and the source field shows it as changed", async () => {
				mountBackground("random_from_album");

				await upload();

				expect(wrapper!.emitted("filled")).toEqual([
					["landing_background_landscape", MARKER],
					["landing_background_landscape_mode", "static"],
				]);
				expect(pressed("landing_background_landscape_mode")).toBe("static");
				expect(row("landing_background_landscape_mode").querySelector("[data-icon='lucide:circle-alert']")).not.toBeNull();
			});

			it("sends the URL source with the upload when it is URL already, so a source changed elsewhere meanwhile is overwritten", async () => {
				mountBackground("static");

				await upload();

				expect(wrapper!.emitted("filled")).toEqual([
					["landing_background_landscape", MARKER],
					["landing_background_landscape_mode", "static"],
				]);
				expect(pressed("landing_background_landscape_mode")).toBe("static");
				// Same as saved: not marked changed.
				expect(row("landing_background_landscape_mode").querySelector("[data-icon='lucide:circle-alert']")).toBeNull();
			});

			it("leaves the source alone when typing, and for a key without a source", async () => {
				mountBackground("photo_id");
				await wrapper!.find("#landing_background_landscape").setValue("https://example.com/bg.jpg");
				expect(wrapper!.emitted("filled")).toEqual([["landing_background_landscape", "https://example.com/bg.jpg"]]);
				expect(pressed("landing_background_landscape_mode")).toBe("photo_id");
				wrapper!.unmount();

				vi.mocked(SiteImageService.upload).mockResolvedValueOnce({ data: { value: MARKER, url: "/uploads/site/new.png" } } as never);
				mountLogo();
				wrapper!.findComponent({ name: "FileUpload" }).vm.$emit("update:modelValue", new File(["png"], "logo.png", { type: "image/png" }));
				await flushPromises();
				expect(wrapper!.emitted("filled")).toEqual([["site_logo", MARKER]]);
			});
		});

		it("shows the saved image from its preview_url", () => {
			mountLogo(logo(MARKER, { preview_url: "/uploads/site/saved.png" }));

			expect(thumbnail().attributes("src")).toBe("/uploads/site/saved.png");
		});

		it("prefers the fresh preview_url of the saved value over the URL kept from its upload", () => {
			useSiteImagesStore().urls[MARKER] = "/uploads/site/expired.png";
			mountLogo(logo(MARKER, { preview_url: "/uploads/site/fresh.png" }));

			expect(thumbnail().attributes("src")).toBe("/uploads/site/fresh.png");
		});

		it("shows a root-relative or relative path as the thumbnail", () => {
			for (const value of ["/img/logo.png", "dist/cat.webp"]) {
				wrapper?.unmount();
				mountLogo(logo(value));
				expect(thumbnail().attributes("src")).toBe(value);
			}
		});

		it("shows a URL as the thumbnail and a placeholder for a photo ID or an empty value", async () => {
			mountLogo(logo("https://example.com/logo.png"));
			expect(thumbnail().attributes("src")).toBe("https://example.com/logo.png");

			for (const value of ["abcdefghijklmnopqrstuvwx", ""]) {
				wrapper!.unmount();
				mountLogo(logo(value));
				expect(thumbnail().exists()).toBe(false);
				expect(wrapper!.find('[data-icon="lucide:image"]').exists()).toBe(true);
			}
		});
	});

	describe("rows in a native fieldset (FR-139-04)", () => {
		it("gives the fieldset of a row that is not locked role none, so it is no unnamed group", () => {
			useLycheeStateStore().is_expert_mode = true;
			mountGroup();

			for (const key of ["site_title", "expert_flag", "dep_setting"]) {
				expect(rowFieldset(key).getAttribute("role")).toBe("none");
				expect(rowFieldset(key).disabled).toBe(false);
			}
		});
	});

	describe("visibleKeys (FR-139-07, S-139-14)", () => {
		it("hides rows outside the set without unmounting them", async () => {
			mountGroup({ visibleKeys: new Set(["site_title"]) });
			const hidden = document.getElementById("req_flag");

			expect(row("site_title").style.display).toBe("");
			expect(hidden).not.toBeNull();
			expect(row("req_flag").style.display).toBe("none");

			await wrapper!.setProps({ visibleKeys: new Set(["req_flag"]) });
			expect(document.getElementById("req_flag")).toBe(hidden);
			expect(row("req_flag").style.display).toBe("");
			expect(row("site_title").style.display).toBe("none");
		});

		it("shows every row without the prop", () => {
			mountGroup();

			expect(row("site_title").style.display).toBe("");
			expect(row("req_flag").style.display).toBe("");
		});
	});

	describe("dimExperts (FR-139-04, S-139-12, S-139-17)", () => {
		it("lists expert settings locked while Expert Mode is off", () => {
			mountGroup({ dimExperts: true });
			const fieldset = rowFieldset("expert_flag");

			expect(fieldset.disabled).toBe(true);
			expect(fieldset.hasAttribute("role")).toBe(false);
			expect(fieldset.className).toContain("opacity-50");
			expect(fieldset.className).toContain("pointer-events-none");
		});

		it("keeps the controls of a locked row out of the keyboard, unlike an unlocked one", () => {
			mountGroup({ dimExperts: true });

			expect(takesFocus("req_flag")).toBe(true);
			expect(takesFocus("expert_flag")).toBe(false);
		});

		it("names the reason next to the expert icon, outside any aria-hidden element", () => {
			mountGroup({ dimExperts: true });
			const reason = [...row("expert_flag").querySelectorAll(".sr-only")].find((e) => e.textContent?.trim() === "settings.all.expert_settings");

			expect(reason).toBeDefined();
			expect(reason!.closest("[aria-hidden='true']")).toBeNull();
			expect(row("expert_flag").querySelector("[data-icon='lucide:graduation-cap']")).not.toBeNull();
			expect(row("site_title").querySelector(".sr-only")).toBeNull();
		});

		it("unlocks expert settings once Expert Mode is on", async () => {
			mountGroup({ dimExperts: true });
			useLycheeStateStore().is_expert_mode = true;
			await wrapper!.vm.$nextTick();
			const fieldset = rowFieldset("expert_flag");

			expect(fieldset.disabled).toBe(false);
			expect(fieldset.getAttribute("role")).toBe("none");
			expect(fieldset.className).not.toContain("opacity-50");
			expect(row("expert_flag").querySelector(".sr-only")).toBeNull();
			expect(takesFocus("expert_flag")).toBe(true);
		});

		it("keeps an expert row with unmet required keys greyed out either way", async () => {
			mountGroup({ dimExperts: true });
			useLycheeStateStore().is_expert_mode = true;
			await wrapper!.vm.$nextTick();

			expect(rowFieldset("expert_dep").className).toContain("opacity-50");
			expect(rowFieldset("expert_dep").disabled).toBe(false);
		});
	});

	describe("hoveredRequiredKeys model (FR-139-03, S-139-10)", () => {
		it("highlights the rows whose key is in the bound value", async () => {
			mountGroup({ hoveredRequiredKeys: ["req_flag"], "onUpdate:hoveredRequiredKeys": vi.fn() });

			expect(isHighlighted("req_flag")).toBe(true);
			expect(isHighlighted("site_title")).toBe(false);

			await wrapper!.setProps({ hoveredRequiredKeys: [] });
			expect(isHighlighted("req_flag")).toBe(false);
		});

		it("emits the required keys on enter and none on leave", async () => {
			mountGroup({ hoveredRequiredKeys: [], "onUpdate:hoveredRequiredKeys": vi.fn() });

			row("dep_setting").dispatchEvent(new MouseEvent("mouseenter"));
			row("dep_setting").dispatchEvent(new MouseEvent("mouseleave"));
			await wrapper!.vm.$nextTick();

			expect(wrapper!.emitted("update:hoveredRequiredKeys")).toEqual([[["req_flag"]], [[]]]);
			// The bound value decides: nothing is highlighted until the parent passes the keys back.
			expect(isHighlighted("req_flag")).toBe(false);
		});
	});

	describe("pending values (FR-139-10, S-139-16, S-139-19)", () => {
		type Case = { name: string; config: Config; pending: string; oldStyle?: boolean; shown: (row: Element) => string | null | undefined };

		const checked = (row: Element) => row.querySelector("[role='switch']")?.getAttribute("aria-checked");
		const input = (row: Element) => row.querySelector("input")?.value;
		const selected = (row: Element) => row.querySelector("[role='combobox']")?.getAttribute("data-value");
		const pressed = (row: Element) => row.querySelector("button[data-color='primary']")?.textContent?.trim();

		const cases: Case[] = [
			{ name: "bool", config: config("b_flag", "0|1", "0"), pending: "1", shown: checked },
			{ name: "string", config: config("s_text", "string", "saved"), pending: "typed", shown: input },
			{ name: "number", config: config("n_int", "int", "3"), pending: "7", shown: input },
			{ name: "int range", config: config("n_range", "int:1:10", "3"), pending: "5", shown: input },
			{ name: "slider", config: config("s_slider", "a|b|c", "a"), pending: "c", shown: pressed },
			{ name: "zip slider", config: config("zip_deflate_level", "-1|0|1|2|3|4|5|6|7|8|9", "6"), pending: "9", shown: pressed },
			{ name: "select", config: config("album_decoration", "NONE|LAYERS|ALBUM|PHOTO|ALL", "LAYERS"), pending: "ALL", shown: selected },
			{ name: "select options", config: config("default_license", "license", "none"), pending: "CC0", shown: selected },
			{ name: "language", config: config("lang", "string", "en"), pending: "de", shown: selected },
			{ name: "colour", config: config("c_color", "color", "#00A6F4"), pending: "#FF2056", shown: input },
			{ name: "site image", config: config("site_logo", "site_image", "saved"), pending: "typed", shown: input },
			{ name: "Old settings style", config: config("o_text", "string", "saved"), pending: "typed", oldStyle: true, shown: input },
		];

		function mountWith(c: Case, pending: { key: string; value: string }[], isOnSettingsPage = true) {
			useLycheeStateStore().is_old_style = c.oldStyle === true;
			// As the Settings page keeps them: its pending edits in the store; on another page the store holds none.
			useSettingsStore().modified = isOnSettingsPage ? pending : [];
			wrapper = mount(ConfigGroup, {
				props: { configs: [c.config], allConfigs: [c.config], modified: pending },
				global: { mocks: { $t: (key: string) => key }, stubs },
				attachTo: document.body,
			});
			return wrapper.find(".relative").element;
		}

		const resetIcon = (row: Element) => row.querySelector("[data-icon='lucide:circle-alert']");

		for (const c of cases) {
			it(`${c.name}: starts from the pending value, with its reset action`, () => {
				const row = mountWith(c, [{ key: c.config.key, value: c.pending }]);

				expect(c.shown(row)).toBe(c.name === "bool" ? "true" : c.pending);
				expect(resetIcon(row)).not.toBeNull();
			});

			it(`${c.name}: reset shows the saved value and emits reset`, async () => {
				const row = mountWith(c, [{ key: c.config.key, value: c.pending }]);

				(resetIcon(row) as HTMLElement).click();
				await wrapper!.vm.$nextTick();

				expect(c.shown(row)).toBe(c.name === "bool" ? "false" : c.config.value);
				expect(wrapper!.emitted("reset")).toEqual([[c.config.key]]);
			});

			it(`${c.name}: keeps the pending value when the configs reload`, async () => {
				const row = mountWith(c, [{ key: c.config.key, value: c.pending }]);

				await wrapper!.setProps({ configs: [{ ...c.config }], allConfigs: [{ ...c.config }] });

				expect(c.shown(row)).toBe(c.name === "bool" ? "true" : c.pending);
			});

			it(`${c.name}: shows the saved value without a pending edit or outside the Settings page`, async () => {
				const saved = c.name === "bool" ? "false" : c.config.value;
				let row = mountWith(c, []);
				expect(c.shown(row)).toBe(saved);
				expect(resetIcon(row)).toBeNull();
				wrapper!.unmount();

				row = mountWith(c, [{ key: c.config.key, value: c.pending }], false);
				expect(c.shown(row)).toBe(saved);
				await wrapper!.setProps({ configs: [{ ...c.config }], allConfigs: [{ ...c.config }] });
				expect(c.shown(row)).toBe(saved);
			});
		}

		it("colour: an unfinished hex code goes back to the pending colour on blur, not to the saved one", async () => {
			const colour = cases.find((c) => c.name === "colour")!;
			const row = mountWith(colour, [{ key: colour.config.key, value: colour.pending }]);
			const hex = row.querySelector("input") as HTMLInputElement;

			hex.value = "#ab";
			hex.dispatchEvent(new Event("input"));
			await wrapper!.vm.$nextTick();
			hex.dispatchEvent(new Event("blur"));
			await wrapper!.vm.$nextTick();

			expect(hex.value).toBe(colour.pending);
		});

		it("colour: shows reset by the hex, also for a pending colour that differs only in saturation, and not for an unfinished hex", async () => {
			const colour = { ...cases.find((c) => c.name === "colour")!, config: config("c_color", "color", "#BF4040") };
			// Same hue and lightness as the saved #BF4040, full saturation.
			let row = mountWith(colour, [{ key: "c_color", value: "#FF0000" }]);
			expect(resetIcon(row)).not.toBeNull();
			const typeHex = async (text: string) => {
				const hex = row.querySelector("input") as HTMLInputElement;
				hex.value = text;
				hex.dispatchEvent(new Event("input"));
				await wrapper!.vm.$nextTick();
			};
			await typeHex("#AB");
			expect(resetIcon(row)).not.toBeNull();
			wrapper!.unmount();

			row = mountWith(colour, []);
			await typeHex("#AB");
			expect(resetIcon(row)).toBeNull();
		});

		const password = config("gallery_password", "password", "", { is_set: true });
		const passwordCase: Case = { name: "password", config: password, pending: "", shown: input };
		const badge = (row: Element) => row.textContent ?? "";

		it("password: shows a pending new password masked, also after a reload", async () => {
			const row = mountWith(passwordCase, [{ key: "gallery_password", value: "secret" }]);

			expect(input(row)).toBe("secret");
			expect(row.querySelector("input")?.type).toBe("password");
			await wrapper!.setProps({ configs: [{ ...password }], allConfigs: [{ ...password }] });
			expect(input(row)).toBe("secret");
		});

		it("password: shows a pending clear as cleared, also after a reload", async () => {
			const row = mountWith(passwordCase, [{ key: "gallery_password", value: "" }]);

			expect(badge(row)).toContain("settings.password_field.not_set");
			expect(input(row)).toBe("");
			await wrapper!.setProps({ configs: [{ ...password }], allConfigs: [{ ...password }] });
			expect(badge(row)).toContain("settings.password_field.not_set");
		});

		it("password: shows an empty input and the badge from is_set without a pending edit or outside the Settings page", () => {
			let row = mountWith(passwordCase, []);
			expect(input(row)).toBe("");
			expect(badge(row)).toContain("settings.password_field.set");
			expect(badge(row)).not.toContain("settings.password_field.not_set");
			wrapper!.unmount();

			row = mountWith(passwordCase, [{ key: "gallery_password", value: "" }], false);
			expect(badge(row)).not.toContain("settings.password_field.not_set");
		});
	});
});
