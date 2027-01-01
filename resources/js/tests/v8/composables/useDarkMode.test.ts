/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { nextTick } from "vue";
import { createPinia, setActivePinia } from "pinia";
import SettingsService from "@/services/settings-service";
import { useColorSchemeStore } from "@/stores/ColorSchemeState";
import { useDarkMode } from "@/v8/composables/useDarkMode";

vi.mock("@/services/settings-service", () => ({ default: { setConfigs: vi.fn() } }));

const KEY = "lychee-dark-mode-override";
const setConfigs = vi.mocked(SettingsService.setConfigs);

beforeEach(() => {
	document.body.dataset.colorScheme = "dark";
	vi.stubGlobal("matchMedia", (media: string) => ({ matches: false, media, addEventListener: () => {}, removeEventListener: () => {} }));
	setActivePinia(createPinia());
	setConfigs.mockReset();
});

afterEach(() => {
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	localStorage.clear();
	document.body.className = "";
	delete document.body.dataset.colorScheme;
});

// Feature 145 (FR-145-02, FR-145-06, FR-145-07, DO-145-03).
describe("useDarkMode", () => {
	it("stores and applies this browser's choice (S-145-06)", () => {
		useDarkMode().set("system");
		expect(localStorage.getItem(KEY)).toBe("system");
		expect(useColorSchemeStore().scheme).toBe("system");
	});

	it("applies the choice when localStorage throws (S-145-07)", async () => {
		vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
			throw new Error("QuotaExceededError");
		});
		expect(() => useDarkMode().set("light")).not.toThrow();
		expect(useColorSchemeStore().scheme).toBe("light");
		await nextTick();
		expect(document.body.classList.contains("dark")).toBe(false);
	});

	it("saves the admin default and clears the browser choice (S-145-08)", async () => {
		localStorage.setItem(KEY, "light");
		setConfigs.mockResolvedValue({} as never);
		const store = useColorSchemeStore();

		await useDarkMode().setGlobal("system");

		expect(setConfigs).toHaveBeenCalledTimes(1);
		expect(setConfigs).toHaveBeenCalledWith({ configs: [{ key: "color_scheme", value: "system" }] });
		expect(localStorage.getItem(KEY)).toBeNull();
		expect(store.default_scheme).toBe("system");
		expect(store.browser_scheme).toBeNull();
	});

	it("restores the previous scheme when saving fails (S-145-09)", async () => {
		localStorage.setItem(KEY, "light");
		const error = new Error("boom");
		setConfigs.mockRejectedValue(error);
		const store = useColorSchemeStore();

		await expect(useDarkMode().setGlobal("system")).rejects.toBe(error);

		expect(store.default_scheme).toBe("dark");
		expect(store.browser_scheme).toBe("light");
		expect(store.scheme).toBe("light");
		expect(localStorage.getItem(KEY)).toBe("light");
	});

	it("restores the scheme the server holds when two queued saves fail", async () => {
		localStorage.setItem(KEY, "light");
		setConfigs.mockRejectedValue(new Error("boom"));
		const store = useColorSchemeStore();
		const { setGlobal } = useDarkMode();

		const first = setGlobal("system");
		const second = setGlobal("dark");
		await Promise.allSettled([first, second]);

		expect(store.default_scheme).toBe("dark");
		expect(store.browser_scheme).toBe("light");
		expect(localStorage.getItem(KEY)).toBe("light");
	});

	it("applies an admin default saved elsewhere and clears the browser choice", async () => {
		localStorage.setItem(KEY, "dark");
		const store = useColorSchemeStore();

		useDarkMode().applyGlobal("light");

		expect(store.scheme).toBe("light");
		expect(localStorage.getItem(KEY)).toBeNull();
		await nextTick();
		expect(document.body.classList.contains("dark")).toBe(false);
	});

	it("keeps an admin default saved elsewhere when a pending save fails", async () => {
		let fail: () => void = () => {};
		setConfigs.mockReturnValueOnce(new Promise((_, reject) => (fail = () => reject(new Error("boom")))));
		const store = useColorSchemeStore();
		const { setGlobal, applyGlobal } = useDarkMode();

		const pending = setGlobal("light");
		applyGlobal("light");
		fail();
		await pending.catch(() => undefined);

		expect(store.default_scheme).toBe("light");
	});

	it("sends two quick saves in order (S-145-10)", async () => {
		let release: () => void = () => {};
		setConfigs.mockReturnValueOnce(new Promise((resolve) => (release = () => resolve({} as never)))).mockResolvedValueOnce({} as never);
		const { setGlobal } = useDarkMode();

		const first = setGlobal("light");
		const second = setGlobal("system");
		await Promise.resolve();
		expect(setConfigs).toHaveBeenCalledTimes(1);

		release();
		await Promise.all([first, second]);

		expect(setConfigs.mock.calls.map(([request]) => request.configs[0].value)).toEqual(["light", "system"]);
		expect(useColorSchemeStore().scheme).toBe("system");
	});
});
