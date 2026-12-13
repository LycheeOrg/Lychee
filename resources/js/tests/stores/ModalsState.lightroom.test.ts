/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { useTogglablesStateStore } from "@/stores/ModalsState";

/** Feature 132, UI-132-01 (owner 2026-12-13): Lightroom panels open by default, closed ones and "Show all" remembered. */

describe("Lightroom panels in the togglables store", () => {
	beforeEach(() => setActivePinia(createPinia()));

	it("opens every panel by default", () => {
		const store = useTogglablesStateStore();

		expect(store.isLightroomGroupOpen("basic")).toBe(true);
		expect(store.isLightroomGroupOpen("masks")).toBe(true);
	});

	it("keeps a closed panel closed, whatever the drawer does, until it is opened again", () => {
		const store = useTogglablesStateStore();

		store.toggleLightroomGroup("tone_curve");
		store.is_lightroom_open = true;
		store.is_lightroom_open = false;
		store.is_lightroom_open = true;

		expect(store.isLightroomGroupOpen("tone_curve")).toBe(false);
		expect(store.isLightroomGroupOpen("basic")).toBe(true);

		store.toggleLightroomGroup("tone_curve");
		expect(store.isLightroomGroupOpen("tone_curve")).toBe(true);
	});

	it('keeps "Show all" through closing and reopening the drawer, off by default', () => {
		const store = useTogglablesStateStore();
		expect(store.lightroom_show_all).toBe(false);

		store.lightroom_show_all = true;
		store.is_lightroom_open = false;
		store.is_lightroom_open = true;

		expect(store.lightroom_show_all).toBe(true);
	});
});
