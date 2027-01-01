/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { nextTick } from "vue";
import { createPinia, setActivePinia } from "pinia";
import { useColorSchemeStore } from "@/stores/ColorSchemeState";

/** Stubs `matchMedia` for a device in light or dark; the returned function flips it and fires `change`. */
function stubDevice(dark: boolean): (dark: boolean) => void {
	const listeners = new Set<(event: { matches: boolean }) => void>();
	const query = {
		matches: dark,
		media: "(prefers-color-scheme: dark)",
		addEventListener: (_: string, listener: (event: { matches: boolean }) => void) => listeners.add(listener),
		removeEventListener: (_: string, listener: (event: { matches: boolean }) => void) => listeners.delete(listener),
	};
	vi.stubGlobal("matchMedia", () => query);
	return (next: boolean) => {
		query.matches = next;
		listeners.forEach((listener) => listener({ matches: next }));
	};
}

function createStore(adminDefault: App.Enum.ColorScheme, choice: App.Enum.ColorScheme | null, deviceDark: boolean) {
	document.body.dataset.colorScheme = adminDefault;
	if (choice !== null) {
		localStorage.setItem("lychee-dark-mode-override", choice);
	}
	const flip = stubDevice(deviceDark);
	setActivePinia(createPinia());
	return { store: useColorSchemeStore(), flip };
}

afterEach(() => {
	vi.unstubAllGlobals();
	localStorage.clear();
	document.body.className = "";
	delete document.body.dataset.colorScheme;
});

// Feature 145 (FR-145-02, FR-145-04, DO-145-03).
describe("ColorSchemeState", () => {
	it("takes the admin default from the page without a browser choice (S-145-01)", () => {
		const { store } = createStore("system", null, false);
		expect(store.default_scheme).toBe("system");
		expect(store.browser_scheme).toBeNull();
		expect(store.scheme).toBe("system");
	});

	it("lets the browser choice win over the admin default (S-145-02)", () => {
		const { store } = createStore("dark", "light", true);
		expect(store.scheme).toBe("light");
		expect(store.is_dark).toBe(false);
		expect(document.body.classList.contains("dark")).toBe(false);
	});

	it("follows a dark device for system (S-145-03)", () => {
		const { store } = createStore("system", null, true);
		expect(store.is_system_dark).toBe(true);
		expect(store.is_dark).toBe(true);
		expect(document.body.classList.contains("dark")).toBe(true);
	});

	it("drops dark when the device turns light while open (S-145-04)", async () => {
		const { store, flip } = createStore("light", "system", true);
		expect(document.body.classList.contains("dark")).toBe(true);
		flip(false);
		await nextTick();
		expect(store.is_dark).toBe(false);
		expect(document.body.classList.contains("dark")).toBe(false);
	});

	it.each(["light", "dark"] as const)("ignores device changes for %s (S-145-05)", async (scheme) => {
		const { store, flip } = createStore(scheme, null, scheme === "light");
		flip(scheme !== "light");
		await nextTick();
		expect(store.is_dark).toBe(scheme === "dark");
		expect(document.body.classList.contains("dark")).toBe(scheme === "dark");
	});

	it("reads an empty browser choice as none", () => {
		const { store } = createStore("dark", "" as App.Enum.ColorScheme, false);
		expect(store.browser_scheme).toBeNull();
		expect(store.scheme).toBe("dark");
	});

	it("reads an unknown browser choice as light, as the inline script does (FR-145-02)", () => {
		const { store } = createStore("dark", "invalid" as App.Enum.ColorScheme, true);
		expect(store.scheme).toBe("light");
		expect(store.is_dark).toBe(false);
	});
});
