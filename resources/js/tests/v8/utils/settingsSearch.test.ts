/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { filterConfigCategories, isSettingShown, normaliseSearchText, searchTerms, type SettingsSearchTexts } from "@/v8/utils/settingsSearch";

type Config = App.Http.Resources.Models.ConfigResource;
type Category = App.Http.Resources.Models.ConfigCategoryResource;

function config(key: string, documentation: string, details = "", extra: Partial<Config> = {}): Config {
	return {
		key,
		type: "string",
		value: "",
		is_set: false,
		documentation,
		details,
		is_expert: false,
		require_se: false,
		order: null,
		required_keys: [],
		is_site_image: false,
		preview_url: null,
		...extra,
	};
}

function category(cat: string, name: string, configs: Config[]): Category {
	return { cat, name, description: "", configs, priority: 0 };
}

// The page passes the translated texts of the active locale; here they are the texts of the configs themselves.
const texts: SettingsSearchTexts = {
	tDoc: (c) => c.documentation,
	tDetails: (c) => c.details,
	tCatName: (c) => c.name,
};

const always = () => true;

function keys(categories: Category[]): string[][] {
	return categories.map((c) => [c.cat, ...c.configs.map((config) => config.key)]);
}

function find(query: string, categories: Category[], isShown: (config: Config) => boolean = always): string[][] {
	return keys(filterConfigCategories(categories, searchTerms(query), texts, isShown));
}

const frame = category("Mod Frame", "Frame", [
	config("mod_frame_enabled", "Enable Mod Frame"),
	config("mod_frame_clock_time_enabled", "Show the current time", "Override it on one device by adding ?clock_time_enabled=1"),
	config("mod_frame_refresh", "Refresh rate of the frame"),
]);
const gallery = category("Gallery", "Galérie", [
	config("site_title", "Title of the website"),
	config("landing_title", "Landing page title", "Shown on the <i class='pi pi-exclamation-triangle'></i> landing page <code>only</code>."),
]);

describe("searchTerms", () => {
	it("splits the query on whitespace into normalised words (FR-139-02)", () => {
		expect(searchTerms("  Frame\tTIME\n")).toEqual(["frame", "time"]);
	});

	it("gives no words for a whitespace-only query (S-139-07)", () => {
		expect(searchTerms("")).toEqual([]);
		expect(searchTerms(" \t\n　")).toEqual([]);
	});

	it("keeps a word of punctuation as it is (S-139-34)", () => {
		expect(searchTerms("?")).toEqual(["?"]);
	});
});

describe("normaliseSearchText", () => {
	it("ignores case and diacritics (S-139-03)", () => {
		expect(normaliseSearchText("Galérie")).toBe("galerie");
		expect(normaliseSearchText("GALERIE")).toBe("galerie");
	});

	it("maps the Greek final sigma and the Turkish dotless i (S-139-03)", () => {
		expect(normaliseSearchText("ΡΥΘΜΙΣ")).toBe("ρυθμισ");
		expect(normaliseSearchText("Ρυθμίσεις")).toBe("ρυθμισεισ");
		expect(normaliseSearchText("BAŞLIĞI")).toBe("basligi");
		expect(normaliseSearchText("başlığı")).toBe("basligi");
	});

	it("removes HTML tags and keeps the text between them (S-139-05)", () => {
		expect(normaliseSearchText("Shown on the <i class='pi pi-exclamation-triangle'></i> <code>Landing</code> page")).toBe(
			"shown on the  landing page",
		);
	});

	it("removes a nested tag up to its first `>` and keeps a `<` that no `>` follows (S-139-05)", () => {
		expect(normaliseSearchText("<scr<b>ipt>Rated 1.0 to <2.0 stars")).toBe("ipt>rated 1.0 to <2.0 stars");
	});
});

describe("filterConfigCategories", () => {
	it("finds one word in a label, grouped by category in loaded order (S-139-01)", () => {
		expect(find("title", [frame, gallery])).toEqual([["Gallery", "site_title", "landing_title"]]);
	});

	it("needs every word, each in any of key, label, help text and category name (S-139-02)", () => {
		// "frame" is in the category name, "time" in a label.
		expect(find("frame time", [frame, gallery])).toEqual([["Mod Frame", "mod_frame_clock_time_enabled"]]);
		// "device" only in the help text, "current" only in the label.
		expect(find("device current", [frame, gallery])).toEqual([["Mod Frame", "mod_frame_clock_time_enabled"]]);
		expect(find("frame xyzzy", [frame, gallery])).toEqual([]);
	});

	it("matches no setting for a word in no field (S-139-06)", () => {
		expect(find("xyzzy", [frame, gallery])).toEqual([]);
	});

	it("ignores case and diacritics (S-139-03)", () => {
		expect(find("GALERIE website", [frame, gallery])).toEqual([["Gallery", "site_title"]]);
		expect(find("galérie WEBSITE", [frame, gallery])).toEqual([["Gallery", "site_title"]]);
	});

	it("finds Greek with a final sigma and Turkish with a dotless i (S-139-03)", () => {
		const greek = category("Gallery", "Γκαλερί", [config("site_title", "Ρυθμίσεις τίτλου")]);
		const turkish = category("Gallery", "Galeri", [config("site_title", "Sitenin başlığı")]);

		expect(find("ΡΥΘΜΙΣ", [greek])).toEqual([["Gallery", "site_title"]]);
		expect(find("BAŞLIĞI", [turkish])).toEqual([["Gallery", "site_title"]]);
	});

	it("finds Chinese by substring and Japanese kana with or without voicing marks (S-139-03)", () => {
		const chinese = category("Gallery", "画廊", [config("site_title", "网站标题"), config("site_owner", "网站所有者")]);
		const japanese = category("Gallery", "ギャラリー", [config("site_title", "サイトのタイトル"), config("site_owner", "サイトの所有者が")]);

		expect(find("标题", [chinese])).toEqual([["Gallery", "site_title"]]);
		expect(find("か", [japanese])).toEqual([["Gallery", "site_owner"]]);
		expect(find("キャラ", [japanese])).toEqual([["Gallery", "site_title", "site_owner"]]);
	});

	it("finds a key fragment in any locale (S-139-04)", () => {
		const german = category("Mod Frame", "Rahmen", [config("mod_frame_enabled", "Rahmen aktivieren"), config("site_title", "Titel")]);

		expect(find("mod_frame", [german])).toEqual([["Mod Frame", "mod_frame_enabled"]]);
	});

	it("matches text between HTML tags, not inside them (S-139-05)", () => {
		expect(find("only", [gallery])).toEqual([["Gallery", "landing_title"]]);
		expect(find("class", [gallery])).toEqual([]);
		expect(find("pi-exclamation-triangle", [gallery])).toEqual([]);
	});

	it("matches a word of punctuation literally (S-139-34)", () => {
		expect(find("?", [frame, gallery])).toEqual([["Mod Frame", "mod_frame_clock_time_enabled"]]);
		expect(find(".", [frame])).toEqual([]);
	});

	it("keeps category and setting order and drops categories without matches (S-139-01)", () => {
		expect(find("e", [gallery, frame])).toEqual([
			["Gallery", "site_title", "landing_title"],
			["Mod Frame", "mod_frame_enabled", "mod_frame_clock_time_enabled", "mod_frame_refresh"],
		]);
		expect(find("refresh", [gallery, frame])).toEqual([["Mod Frame", "mod_frame_refresh"]]);
	});

	it("drops a category whose only matches are hidden (S-139-11)", () => {
		const hidden = (c: Config) => c.key !== "mod_frame_refresh";

		expect(find("refresh", [gallery, frame], hidden)).toEqual([]);
		expect(find("frame", [gallery, frame], hidden)).toEqual([["Mod Frame", "mod_frame_enabled", "mod_frame_clock_time_enabled"]]);
	});

	it("leaves the loaded categories unchanged", () => {
		find("refresh", [gallery, frame]);

		expect(frame.configs).toHaveLength(3);
	});
});

describe("isSettingShown (DO-139-02)", () => {
	const plain = config("site_title", "Title");
	const expert = config("expert_flag", "Expert", "", { is_expert: true });

	it("never shows email", () => {
		expect(isSettingShown(config("email", "E-mail"), { isOldStyle: true, isExpertShown: true })).toBe(false);
	});

	it("shows version only in Old settings style", () => {
		expect(isSettingShown(config("version", "Version"), { isOldStyle: false, isExpertShown: true })).toBe(false);
		expect(isSettingShown(config("version", "Version"), { isOldStyle: true, isExpertShown: true })).toBe(true);
	});

	it("shows expert settings only when asked to", () => {
		expect(isSettingShown(expert, { isOldStyle: false, isExpertShown: false })).toBe(false);
		expect(isSettingShown(expert, { isOldStyle: false, isExpertShown: true })).toBe(true);
		expect(isSettingShown(plain, { isOldStyle: false, isExpertShown: false })).toBe(true);
	});
});
