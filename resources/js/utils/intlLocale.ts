/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { getActiveLanguage } from "laravel-vue-i18n";

// Lychee language codes that are not the BCP 47 tag Intl expects (lang/cz/ is Czech: cs).
const INTL_LOCALES: Record<string, string> = { cz: "cs" };

/**
 * Locale for dates shown or typed in the page: the browser's on an English install,
 * the Lychee language otherwise (as the frame clock, FR-088-02).
 */
export function intlLocale(): string {
	const language = getActiveLanguage();
	if (language.toLowerCase().startsWith("en")) {
		return navigator.language;
	}
	return INTL_LOCALES[language] ?? language.replace("_", "-");
}
