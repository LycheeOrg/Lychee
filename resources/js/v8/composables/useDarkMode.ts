/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import SettingsService from "@/services/settings-service";
import { COLOR_SCHEME_STORAGE_KEY, useColorSchemeStore } from "@/stores/ColorSchemeState";

function forgetBrowserScheme(): void {
	try {
		localStorage.removeItem(COLOR_SCHEME_STORAGE_KEY);
	} catch {
		// localStorage unavailable (private browsing, etc.) - nothing was stored.
	}
}

// Serializes setGlobal() calls so a setConfigs request is never sent before the
// previous one has settled - the endpoint applies each update independently, so
// concurrent requests could be processed out of order and leave `color_scheme`
// mismatched with the scheme shown.
let globalSetPending: Promise<void> = Promise.resolve();
// The scheme the server holds, restored when a save fails; taken from the store when no save is queued.
let confirmed: { default_scheme: App.Enum.ColorScheme; browser_scheme: App.Enum.ColorScheme | null } = {
	default_scheme: "light",
	browser_scheme: null,
};
let queued = 0;

/**
 * Writes of the colour scheme (Feature 145, DO-145-03); the store holds it.
 */
export function useDarkMode() {
	const store = useColorSchemeStore();

	/** This browser's choice; not synced to the backend. */
	function set(scheme: App.Enum.ColorScheme): void {
		store.browser_scheme = scheme;
		try {
			localStorage.setItem(COLOR_SCHEME_STORAGE_KEY, scheme);
		} catch {
			// localStorage unavailable (private browsing, etc.) - the choice still applies for this page load.
		}
	}

	/** Applies an admin default that was saved, and drops this browser's choice so it stops shadowing it. */
	function applyGlobal(scheme: App.Enum.ColorScheme): void {
		confirmed = { default_scheme: scheme, browser_scheme: null };
		store.default_scheme = scheme;
		store.browser_scheme = null;
		forgetBrowserScheme();
	}

	/**
	 * Admin variant: saves the instance-wide `color_scheme` and applies it at once;
	 * a failed save restores the scheme the server holds and rethrows.
	 */
	function setGlobal(scheme: App.Enum.ColorScheme): Promise<void> {
		if (queued === 0) {
			confirmed = { default_scheme: store.default_scheme, browser_scheme: store.browser_scheme };
		}
		queued++;
		store.default_scheme = scheme;
		store.browser_scheme = null;
		// A later queued call may have applied another scheme meanwhile.
		const isCurrent = () => store.default_scheme === scheme && store.browser_scheme === null;

		// `globalSetPending` never rejects (see below), so no rejection branch is needed here.
		const run = globalSetPending
			.then(() => SettingsService.setConfigs({ configs: [{ key: "color_scheme", value: scheme }] }))
			.then(
				() => {
					confirmed = { default_scheme: scheme, browser_scheme: null };
					if (isCurrent()) {
						forgetBrowserScheme();
					}
				},
				(error: unknown) => {
					if (isCurrent()) {
						store.default_scheme = confirmed.default_scheme;
						store.browser_scheme = confirmed.browser_scheme;
					}
					throw error;
				},
			);

		globalSetPending = run.catch(() => undefined).finally(() => queued--);
		return run;
	}

	return { set, setGlobal, applyGlobal };
}
