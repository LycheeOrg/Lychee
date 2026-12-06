/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { intlLocale } from "@/utils/intlLocale";
import { formatBirthdate } from "@/utils/personAge";

const i18n = vi.hoisted(() => ({ language: "en" }));
vi.mock("laravel-vue-i18n", () => ({ getActiveLanguage: () => i18n.language, trans: (key: string) => key, trans_choice: (key: string) => key }));

describe("intlLocale", () => {
	afterEach(() => {
		i18n.language = "en";
	});

	it("uses the browser's locale on an English install", () => {
		expect(intlLocale()).toBe(navigator.language);
	});

	it("uses the Lychee language as a BCP 47 tag otherwise", () => {
		i18n.language = "fr";
		expect(intlLocale()).toBe("fr");
		i18n.language = "zh_CN";
		expect(intlLocale()).toBe("zh-CN");
	});

	it("maps the Lychee code cz to Czech (cs)", () => {
		i18n.language = "cz";
		expect(intlLocale()).toBe("cs");
		expect(formatBirthdate("1990-03-12", intlLocale())).toBe("12. března 1990");
	});
});
