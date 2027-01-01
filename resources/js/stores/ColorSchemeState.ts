/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { defineStore } from "pinia";
import { computed, ref, watch } from "vue";
import { usePreferredDark } from "@vueuse/core";

/** This browser's choice, read by the inline script of vueapp.blade.php too. */
export const COLOR_SCHEME_STORAGE_KEY = "lychee-dark-mode-override";

// Any other stored value counts as light, as in the inline script (FR-145-02).
function readBrowserScheme(): App.Enum.ColorScheme | null {
	try {
		const value = localStorage.getItem(COLOR_SCHEME_STORAGE_KEY);
		if (!value) {
			return null;
		}
		return ["light", "dark", "system"].includes(value) ? (value as App.Enum.ColorScheme) : "light";
	} catch {
		return null;
	}
}

/**
 * Colour scheme of the page (Feature 145, DO-145-03): the admin default from
 * `data-color-scheme` of `<body>`, this browser's choice, which wins, and the
 * device for `system`. Same rule as the inline script, so the first paint and
 * the app agree; `dark` on `<body>` follows `is_dark`.
 */
export const useColorSchemeStore = defineStore("color-scheme-store", () => {
	const default_scheme = ref((document.body.dataset.colorScheme ?? "light") as App.Enum.ColorScheme);
	const browser_scheme = ref(readBrowserScheme());
	const scheme = computed(() => browser_scheme.value ?? default_scheme.value);
	const is_system_dark = usePreferredDark();
	const is_dark = computed(() => scheme.value === "dark" || (scheme.value === "system" && is_system_dark.value));

	watch(is_dark, (dark) => document.body.classList.toggle("dark", dark), { immediate: true });

	return { default_scheme, browser_scheme, scheme, is_system_dark, is_dark };
});
