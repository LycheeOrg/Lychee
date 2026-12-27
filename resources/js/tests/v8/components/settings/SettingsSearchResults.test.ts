/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { nextTick } from "vue";
import { createPinia, setActivePinia } from "pinia";
import SettingsSearchResults from "@/v8/components/settings/SettingsSearchResults.vue";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import { useTranslation } from "@/composables/useTranslation";
import { filterConfigCategories, isSettingShown, searchTerms } from "@/v8/utils/settingsSearch";
import { category, config, stubs } from "./settingsStubs";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@dayflow/blossom-color-picker-vue", () => ({ BlossomColorPicker: { template: "<div />" } }));
vi.mock("@/services/settings-service", () => ({ default: { getLanguages: vi.fn(() => Promise.resolve({ data: ["en"] })) } }));

const categories = [
	category("Frame", [
		config("mod_frame_enabled", "0|1", "0", { documentation: "Enable Mod Frame" }),
		config("frame_time", "0|1", "0", { documentation: "Show the current time" }),
	]),
	category("Gallery", [
		config("site_title", "string", "Lychee", { documentation: "Title of the gallery" }),
		config("email", "string", "admin@example.com", { documentation: "Email of the gallery" }),
	]),
	category("Nsfw", [
		config("hide_nsfw_in_frame", "0|1", "1", { documentation: "Hide sensitive albums in frame", required_keys: ["mod_frame_enabled"] }),
	]),
];
const allConfigs = categories.flatMap((c) => c.configs);

/** The matches as the Settings page computes them. */
function matches(query: string) {
	return filterConfigCategories(categories, searchTerms(query), useTranslation(), (c) =>
		isSettingShown(c, { isOldStyle: false, isExpertShown: true }),
	);
}

let wrapper: VueWrapper | undefined;

function mountResults(query: string) {
	wrapper = mount(SettingsSearchResults, {
		props: { configs: categories, matches: matches(query), modified: [] },
		global: { mocks: { $t: (key: string) => key }, stubs },
		attachTo: document.body,
	});
	return wrapper;
}

function shownLegends(): string[] {
	return wrapper!
		.findAll("legend")
		.filter((l) => l.isVisible())
		.map((l) => l.text());
}

function row(key: string): HTMLElement {
	return document.getElementById(key)!.closest(".relative") as HTMLElement;
}

describe("SettingsSearchResults", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.useRealTimers();
	});

	it("lists the matching categories in loaded order, each under its legend (FR-139-03)", () => {
		mountResults("frame");

		expect(shownLegends()).toEqual(["Category Frame", "Category Nsfw"]);
		expect(wrapper!.find("[data-empty]").exists()).toBe(false);
	});

	it("shows only the matching rows of a category (FR-139-07)", () => {
		mountResults("time");

		expect(shownLegends()).toEqual(["Category Frame"]);
		expect(row("frame_time").style.display).toBe("");
		expect(row("mod_frame_enabled").style.display).toBe("none");
	});

	it("hides a category whose only match is never shown (FR-139-04, S-139-11)", () => {
		mountResults("email");

		expect(shownLegends()).toEqual([]);
		expect(document.getElementById("email")).toBeNull();
		expect(wrapper!.find("[data-empty]").exists()).toBe(true);
	});

	it("shows only the empty state when nothing matches (FR-139-05, S-139-06)", () => {
		mountResults("xyzzy");

		const empty = wrapper!.find("[data-empty]");
		expect(empty.exists()).toBe(true);
		expect(empty.text()).toBe("settings.search.no_results");
		expect(empty.attributes("data-icon")).toBe("lucide:search-x");
		expect(shownLegends()).toEqual([]);
	});

	it("passes every config of the page to each group, and locks expert rows (FR-139-03, FR-139-04)", () => {
		mountResults("frame");

		const groups = wrapper!.findAllComponents(ConfigGroup);
		expect(groups).toHaveLength(categories.length);
		for (const group of groups) {
			expect(group.props("allConfigs")).toEqual(allConfigs);
			expect(group.props("dimExperts")).toBe(true);
		}
	});

	it("passes edits and resets up (S-139-09)", async () => {
		mountResults("title");

		const input = document.getElementById("site_title") as HTMLInputElement;
		input.value = "Photos";
		input.dispatchEvent(new Event("input"));
		await wrapper!.vm.$nextTick();
		expect(wrapper!.emitted("filled")).toEqual([["site_title", "Photos"]]);

		(row("site_title").querySelector("[data-icon='lucide:circle-alert']") as HTMLElement).click();
		expect(wrapper!.emitted("reset")).toEqual([["site_title"]]);
	});

	it("highlights a required setting in another category while its dependent is hovered (S-139-10)", async () => {
		mountResults("frame");

		row("hide_nsfw_in_frame").dispatchEvent(new MouseEvent("mouseenter"));
		await wrapper!.vm.$nextTick();
		expect(row("mod_frame_enabled").querySelector(".animate-pulse")).not.toBeNull();

		row("hide_nsfw_in_frame").dispatchEvent(new MouseEvent("mouseleave"));
		await wrapper!.vm.$nextTick();
		expect(row("mod_frame_enabled").querySelector(".animate-pulse")).toBeNull();
	});

	it("keeps every group and field mounted while the query changes (FR-139-07, NFR-139-02, S-139-14)", async () => {
		mountResults("time");
		const uids = wrapper!.findAllComponents(ConfigGroup).map((g) => g.vm.$.uid);
		const field = document.getElementById("site_title");

		await wrapper!.setProps({ matches: matches("title") });
		expect(shownLegends()).toEqual(["Category Gallery"]);
		await wrapper!.setProps({ matches: matches("xyzzy") });
		await wrapper!.setProps({ matches: matches("time") });

		expect(wrapper!.findAllComponents(ConfigGroup).map((g) => g.vm.$.uid)).toEqual(uids);
		expect(document.getElementById("site_title")).toBe(field);
	});

	it("mounts the rows in chunks of 40, one chunk a frame after each paint, the shown ones first (NFR-139-02)", async () => {
		vi.useFakeTimers({ toFake: ["requestAnimationFrame", "cancelAnimationFrame", "setTimeout", "clearTimeout"] });
		const big = (cat: string) =>
			category(
				cat,
				Array.from({ length: 30 }, (_, i) => config(`${cat}_${i}`, "0|1", "0")),
			);
		const configs = [
			big("A"),
			big("B"),
			big("C"),
			category("Frame", [config("frame_time", "0|1", "0", { documentation: "Show the current time" })]),
		];
		const shown = filterConfigCategories(configs, searchTerms("time"), useTranslation(), () => true);
		wrapper = mount(SettingsSearchResults, {
			props: { configs, matches: shown, modified: [] },
			global: { mocks: { $t: (key: string) => key }, stubs },
			attachTo: document.body,
		});
		const legends = () => wrapper!.findAll("legend").map((l) => l.text());
		const rows = () => wrapper!.findAll(".relative.flex.gap-2").length;
		const field = document.getElementById("frame_time");

		// The shown row and the next 39 in loaded order: A_0 … A_29, B_0 … B_8.
		expect(rows()).toBe(40);
		expect(legends()).toEqual(["Category A", "Category B", "Category Frame"]);
		expect(shownLegends()).toEqual(["Category Frame"]);

		// The next chunk runs right after the next paint, not before it.
		vi.advanceTimersToNextFrame();
		await nextTick();
		expect(rows()).toBe(40);
		vi.advanceTimersToNextTimer();
		await nextTick();
		expect(rows()).toBe(80);
		expect(legends()).toEqual(["Category A", "Category B", "Category C", "Category Frame"]);

		vi.advanceTimersToNextFrame();
		vi.advanceTimersToNextTimer();
		await nextTick();
		expect(rows()).toBe(91);
		expect(vi.getTimerCount()).toBe(0);
		expect(shownLegends()).toEqual(["Category Frame"]);
		expect(document.getElementById("frame_time")).toBe(field);
	});

	it("mounts the keys a reload adds, during the chunks or after them, in one chain (NFR-139-02)", async () => {
		vi.useFakeTimers({ toFake: ["requestAnimationFrame", "cancelAnimationFrame", "setTimeout", "clearTimeout"] });
		const configs = ["A", "B", "C"].map((cat) =>
			category(
				cat,
				Array.from({ length: 30 }, (_, i) => config(`${cat}_${i}`, "0|1", "0")),
			),
		);
		const shown = (all: typeof configs, query: string) => filterConfigCategories(all, searchTerms(query), useTranslation(), () => true);
		wrapper = mount(SettingsSearchResults, {
			props: { configs, matches: shown(configs, "A_0"), modified: [] },
			global: { mocks: { $t: (key: string) => key }, stubs },
			attachTo: document.body,
		});
		const rows = () => wrapper!.findAll(".relative.flex.gap-2").length;
		const field = document.getElementById("A_0");

		// A reload while the chunks run: still one chunk scheduled at a time.
		const reloaded = [...configs, category("D", [config("D_0", "0|1", "0")])];
		await wrapper.setProps({ configs: reloaded, matches: shown(reloaded, "A_0") });
		expect(vi.getTimerCount()).toBe(1);
		while (vi.getTimerCount() > 0) {
			vi.advanceTimersToNextFrame();
			vi.advanceTimersToNextTimer();
		}
		await nextTick();
		expect(rows()).toBe(91);

		// A reload after the last chunk, as saving `enable_se_preview` brings the SE settings.
		const withSe = [...reloaded, category("Se", [config("extract_zip_on_upload", "0|1", "0", { documentation: "Extract zip on upload" })])];
		await wrapper.setProps({ configs: withSe, matches: shown(withSe, "extract") });
		expect(document.getElementById("extract_zip_on_upload")).not.toBeNull();
		expect(document.getElementById("A_0")).toBe(field);
	});
});
