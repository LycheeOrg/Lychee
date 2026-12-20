/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { effectScope, nextTick, ref } from "vue";
import { useAuthorTime } from "@/v8/composables/comments/useAuthorTime";

const MINUTE = 60_000;
const DAY = 24 * 60 * MINUTE;

/** A deadline on this browser's clock (Q-133-15 A). */
const at = (iso: string): number => Date.parse(iso);

function start(end: () => number | null) {
	const scope = effectScope();
	const open = scope.run(() => useAuthorTime(end))!;
	return { open, scope };
}

/** Feature 133, D23: the author's 10 minutes. */
describe("useAuthorTime", () => {
	beforeEach(() => {
		vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"], now: new Date("2026-12-15T10:00:00Z") });
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it("is closed on comments that are not the reader's", () => {
		expect(start(() => null).open.value).toBe(false);
	});

	it("is closed when the end has passed", () => {
		expect(start(() => at("2026-12-15T09:59:59Z")).open.value).toBe(false);
	});

	it("closes at the end", () => {
		const { open } = start(() => at("2026-12-15T10:10:00Z"));
		vi.advanceTimersByTime(10 * MINUTE - 1);
		expect(open.value).toBe(true);
		vi.advanceTimersByTime(1);
		expect(open.value).toBe(false);
	});

	it("stays open until an end further off than a timer can wait", () => {
		const { open } = start(() => at("2027-01-14T10:00:00Z"));
		vi.advanceTimersByTime(29 * DAY);
		expect(open.value).toBe(true);
		vi.advanceTimersByTime(DAY);
		expect(open.value).toBe(false);
	});

	it("follows a new end", async () => {
		const end = ref<number | null>(at("2026-12-15T10:10:00Z"));
		const { open } = start(() => end.value);
		end.value = at("2026-12-15T10:20:00Z");
		await nextTick();
		vi.advanceTimersByTime(15 * MINUTE);
		expect(open.value).toBe(true);

		end.value = null;
		await nextTick();
		expect(open.value).toBe(false);
	});

	it("leaves no timer behind", () => {
		const { scope } = start(() => at("2026-12-15T10:10:00Z"));
		expect(vi.getTimerCount()).toBe(1);
		scope.stop();
		expect(vi.getTimerCount()).toBe(0);
	});
});
