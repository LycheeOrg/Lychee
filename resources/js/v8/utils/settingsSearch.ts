/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/** The translated texts of a setting, from `useTranslation`; passed in so the matching stays pure. */
export type SettingsSearchTexts = {
	tDoc: (config: { key: string; documentation: string }) => string;
	tDetails: (config: { key: string; details: string }) => string;
	tCatName: (category: { key: string; name: string }) => string;
};

/**
 * Case- and diacritic-insensitive form of a text: NFD with the combining marks removed, lower case,
 * the Greek final sigma as sigma (lower-casing turns a word-final `Σ` into `ς`) and the Turkish
 * dotless `ı` as `i` (lower-casing turns `I` into `i`). NFD also splits voiced kana and Hangul
 * syllables, so a query finds more, never less (FR-139-02).
 */
function fold(text: string): string {
	return text.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().replace(/ς/g, "σ").replace(/ı/g, "i");
}

/** A label or help text as matched: HTML tags removed (their attributes never match), then folded. */
export function normaliseSearchText(text: string): string {
	// Repeated until nothing changes, the form CodeQL accepts; one pass already leaves no `<…>`, so a second only confirms.
	let stripped = text;
	let previous: string;
	do {
		previous = stripped;
		stripped = stripped.replace(/<[^>]*>/g, "");
	} while (stripped !== previous);
	return fold(stripped);
}

/** The words of a query, normalised; none for an empty or whitespace-only query. */
export function searchTerms(query: string): string[] {
	return fold(query)
		.split(/\s+/)
		.filter((term) => term !== "");
}

/**
 * The categories in loaded order, each with its shown settings that contain every term in their key,
 * label, help text or category name; categories left without a setting are dropped (FR-139-02, FR-139-04).
 */
export function filterConfigCategories(
	categories: App.Http.Resources.Models.ConfigCategoryResource[],
	terms: string[],
	texts: SettingsSearchTexts,
	isShown: (config: App.Http.Resources.Models.ConfigResource) => boolean,
): App.Http.Resources.Models.ConfigCategoryResource[] {
	return categories
		.map((category) => {
			const categoryName = normaliseSearchText(texts.tCatName({ key: category.cat, name: category.name }));
			const configs = category.configs.filter((config) => {
				// Words never hold whitespace, so none can match across the line breaks between the fields.
				const haystack = [
					fold(config.key),
					normaliseSearchText(texts.tDoc(config)),
					normaliseSearchText(texts.tDetails(config)),
					categoryName,
				].join("\n");
				return isShown(config) && terms.every((term) => haystack.includes(term));
			});
			return { ...category, configs };
		})
		.filter((category) => category.configs.length > 0);
}

/**
 * Whether a setting is listed at all: `email` never, `version` only in Old settings style, expert
 * settings only when `isExpertShown` (the tab views pass Expert Mode, the search results `true`).
 */
export function isSettingShown(
	config: App.Http.Resources.Models.ConfigResource,
	{ isOldStyle, isExpertShown }: { isOldStyle: boolean; isExpertShown: boolean },
): boolean {
	// We do not show that yet, may be later...
	if (config.key === "email") {
		return false;
	}

	if (!isOldStyle && config.key === "version") {
		return false;
	}

	return !config.is_expert || isExpertShown;
}
