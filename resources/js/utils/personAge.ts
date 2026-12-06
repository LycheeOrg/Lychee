/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { getActiveLanguage, trans, trans_choice } from "laravel-vue-i18n";

type PersonAge = App.Http.Resources.Models.PersonAgeResource;

/**
 * Age text (Feature 128, FR-128-16): `34`, `7 mo`, `~34`, `< 1`.
 */
export function formatPersonAge(age: PersonAge): string {
	if (age.is_approximate) {
		return age.years === 0 ? trans("people.age.under_one") : trans("people.age.approximate", { years: String(age.years) });
	}
	if (age.years === 0 && age.months !== null) {
		// Plural forms per language (`:count mes|:count meses`); English has one form for every count.
		return trans_choice("people.age.months", age.months, { count: String(age.months) });
	}
	return String(age.years);
}

/**
 * Face label (FR-128-15): `Name, age`, or the name alone without an age.
 */
export function faceLabel(name: string, age: PersonAge | null | undefined): string {
	return age === null || age === undefined ? name : `${name}, ${formatPersonAge(age)}`;
}

/**
 * Birthdate text (FR-128-13): the year for a year-only birthdate (`YYYY`),
 * else the date in the given locale. Read as a calendar date, never shifted by the browser's time zone.
 */
export function formatBirthdate(birthdate: string, locale: string, month_style: "long" | "short" = "long"): string {
	const [year, month, day] = birthdate.split("-").map(Number);
	if (month === undefined || day === undefined) {
		return birthdate;
	}
	return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(locale, {
		year: "numeric",
		month: month_style,
		day: "numeric",
		timeZone: "UTC",
	});
}

// Lychee language codes that are not the BCP 47 tag Intl expects (lang/cz/ is Czech: cs).
const INTL_LOCALES: Record<string, string> = { cz: "cs" };

/**
 * Locale for birthdates: the browser's on an English install, the Lychee language otherwise (as the frame clock, FR-088-02).
 */
export function birthdateLocale(): string {
	const language = getActiveLanguage();
	if (language.toLowerCase().startsWith("en")) {
		return navigator.language;
	}
	return INTL_LOCALES[language] ?? language.replace("_", "-");
}

/**
 * Today's local calendar date as `YYYY-MM-DD`.
 */
export function todayString(): string {
	const now = new Date();
	return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, "0"), String(now.getDate()).padStart(2, "0")].join("-");
}

const MIN_YEAR = 1000;

/**
 * Birthdate to send (FR-128-02): `YYYY` from 1000 to this year, or a real `YYYY-MM-DD` from year 1000 up to today.
 * Null when the input is not valid.
 */
export function birthdateInput(is_year_only: boolean, year: string, date: string, today: string): string | null {
	return is_year_only ? yearInput(year, today) : dateInput(date, today);
}

function yearInput(year: string, today: string): string | null {
	const value = Number(year);
	return /^\d{4}$/.test(year) && value >= MIN_YEAR && year <= today.slice(0, 4) ? year : null;
}

function dateInput(date: string, today: string): string | null {
	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
	if (match === null || Number(match[1]) < MIN_YEAR || date > today) {
		return null;
	}
	const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
	const parsed = new Date(Date.UTC(year, month - 1, day));
	// Date.UTC rolls 30 February over to March: a real date reads back unchanged.
	return parsed.getUTCMonth() === month - 1 && parsed.getUTCDate() === day ? date : null;
}
