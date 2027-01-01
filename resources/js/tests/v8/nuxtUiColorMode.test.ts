/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { createApp } from "vue";
import ui from "@nuxt/ui/vue-plugin";

afterEach(() => {
	vi.unstubAllGlobals();
	localStorage.clear();
	document.documentElement.className = "";
});

// Feature 145 (FR-145-05, S-145-13): Lychee sets the scheme on <body> only.
describe("Nuxt UI colour mode", () => {
	it("is off", () => {
		vi.stubGlobal("matchMedia", (media: string) => ({ matches: true, media, addEventListener: () => {}, removeEventListener: () => {} }));

		createApp({}).use(ui);

		expect(localStorage.getItem("vueuse-color-scheme")).toBeNull();
		expect(document.documentElement.classList.contains("dark")).toBe(false);
	});
});
