/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { birthdateInput, faceLabel, formatBirthdate, formatPersonAge } from "@/utils/personAge";

// Same replacement rule as laravel-vue-i18n, on the English strings of lang/en/people.php.
const english: Record<string, string> = {
	"people.age.months": ":count mo",
	"people.age.approximate": "~:years",
	"people.age.under_one": "< 1",
};
function replace(text: string, replacements: Record<string, string>): string {
	return Object.entries(replacements).reduce((result, [name, value]) => result.replace(`:${name}`, value), text);
}
vi.mock("laravel-vue-i18n", () => ({
	getActiveLanguage: () => "en",
	trans: (key: string, replacements: Record<string, string> = {}) => replace(english[key] ?? key, replacements),
	// Two-form rule (one, other), as for English: a single form serves every count.
	trans_choice: (key: string, count: number, replacements: Record<string, string> = {}) => {
		const forms = (english[key] ?? key).split("|");
		return replace(forms[count === 1 ? 0 : forms.length - 1], replacements);
	},
}));

function age(years: number, months: number | null, is_approximate: boolean): App.Http.Resources.Models.PersonAgeResource {
	return { years, months, is_approximate };
}

describe("formatPersonAge (FR-128-16, Q-128-04 A)", () => {
	it("writes whole years for an exact birthdate", () => {
		expect(formatPersonAge(age(34, null, false))).toBe("34");
	});

	it("writes months under one year", () => {
		expect(formatPersonAge(age(0, 7, false))).toBe("7 mo");
		expect(formatPersonAge(age(0, 0, false))).toBe("0 mo");
	});

	it("lets the language pick the plural form of the months", () => {
		english["people.age.months"] = ":count mes|:count meses";
		try {
			expect(formatPersonAge(age(0, 1, false))).toBe("1 mes");
			expect(formatPersonAge(age(0, 7, false))).toBe("7 meses");
		} finally {
			english["people.age.months"] = ":count mo";
		}
	});

	it("marks a year-only age as approximate", () => {
		expect(formatPersonAge(age(34, null, true))).toBe("~34");
	});

	it("writes < 1 for a year-only age in the birth year", () => {
		expect(formatPersonAge(age(0, null, true))).toBe("< 1");
	});
});

describe("faceLabel (FR-128-15)", () => {
	it("appends the age when there is one", () => {
		expect(faceLabel("Alice", age(34, null, false))).toBe("Alice, 34");
		expect(faceLabel("Léa", age(0, 7, false))).toBe("Léa, 7 mo");
	});

	it("keeps the name alone without an age", () => {
		expect(faceLabel("Alice", null)).toBe("Alice");
		expect(faceLabel("Alice", undefined)).toBe("Alice");
	});
});

describe("formatBirthdate (FR-128-13)", () => {
	it("keeps a year-only birthdate as the year", () => {
		expect(formatBirthdate("1962", "en")).toBe("1962");
	});

	it("writes a full date in the locale, without a time zone shift", () => {
		expect(formatBirthdate("1990-03-12", "en")).toBe("March 12, 1990");
		expect(formatBirthdate("1990-03-12", "fr")).toBe("12 mars 1990");
		expect(formatBirthdate("1990-01-01", "en-US")).toBe("January 1, 1990");
	});

	it("can use a short month", () => {
		expect(formatBirthdate("1990-03-12", "en", "short")).toBe("Mar 12, 1990");
		expect(formatBirthdate("1962", "en", "short")).toBe("1962");
	});
});

describe("birthdateInput (FR-128-02, FR-128-13)", () => {
	const today = "2026-12-06";

	it("accepts a year from 1000 to this year", () => {
		expect(birthdateInput(true, "1990", "", today)).toBe("1990");
		expect(birthdateInput(true, "1000", "", today)).toBe("1000");
		expect(birthdateInput(true, "2026", "", today)).toBe("2026");
	});

	it("refuses other years", () => {
		expect(birthdateInput(true, "0999", "", today)).toBeNull();
		expect(birthdateInput(true, "2027", "", today)).toBeNull();
		expect(birthdateInput(true, "90", "", today)).toBeNull();
		expect(birthdateInput(true, "", "", today)).toBeNull();
	});

	it("accepts a real date up to today", () => {
		expect(birthdateInput(false, "", "1990-03-12", today)).toBe("1990-03-12");
		expect(birthdateInput(false, "", "2026-12-06", today)).toBe("2026-12-06");
		expect(birthdateInput(false, "", "2000-02-29", today)).toBe("2000-02-29");
	});

	it("refuses invalid or future dates", () => {
		expect(birthdateInput(false, "", "2026-12-07", today)).toBeNull();
		expect(birthdateInput(false, "", "1990-02-30", today)).toBeNull();
		expect(birthdateInput(false, "", "2001-02-29", today)).toBeNull();
		expect(birthdateInput(false, "", "0999-12-31", today)).toBeNull();
		expect(birthdateInput(false, "", "", today)).toBeNull();
	});
});
