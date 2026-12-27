/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import view from "../../../views/vueapp.blade.php?raw";

// Feature 145 (FR-145-03, NFR-145-01, NFR-145-04, S-145-12): the inline script
// of the page picks the scheme before the first paint. It runs in <head>, before
// the parser has created <body>, and sets the class in the microtask after <body>
// is inserted, so no frame shows the server class.
const script = [...new DOMParser().parseFromString(view, "text/html").scripts]
	.map((s) => s.textContent ?? "")
	.find((s) => s.includes("lychee-dark-mode-override"));

type Scheme = "light" | "dark" | "system";

async function run(adminDefault: Scheme, choice: Scheme | null, deviceDark: boolean): Promise<boolean> {
	document.body?.remove();
	localStorage.clear();
	if (choice !== null) {
		localStorage.setItem("lychee-dark-mode-override", choice);
	}
	vi.stubGlobal("matchMedia", (media: string) => ({ matches: deviceDark && media === "(prefers-color-scheme: dark)", media }));
	new Function(script as string)();
	const body = document.createElement("body");
	body.className = adminDefault === "dark" ? "antialiased dark" : "antialiased";
	body.dataset.colorScheme = adminDefault;
	document.documentElement.append(body);
	await Promise.resolve();
	return body.classList.contains("dark");
}

afterEach(() => {
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	localStorage.clear();
});

describe("vueapp inline colour scheme script", () => {
	it("is in the page", () => {
		expect(script).toBeDefined();
	});

	const schemes: Scheme[] = ["light", "dark", "system"];
	for (const adminDefault of schemes) {
		for (const choice of [null, ...schemes]) {
			for (const deviceDark of [false, true]) {
				const scheme = choice ?? adminDefault;
				const expected = scheme === "dark" || (scheme === "system" && deviceDark);
				it(`default ${adminDefault}, choice ${choice}, device ${deviceDark ? "dark" : "light"}: dark is ${expected}`, async () => {
					expect(await run(adminDefault, choice, deviceDark)).toBe(expected);
				});
			}
		}
	}

	it("falls back to the admin default when localStorage throws", async () => {
		vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
			throw new Error("SecurityError");
		});
		expect(await run("dark", null, false)).toBe(true);
		expect(await run("light", null, true)).toBe(false);
		expect(await run("system", null, true)).toBe(true);
	});
});
