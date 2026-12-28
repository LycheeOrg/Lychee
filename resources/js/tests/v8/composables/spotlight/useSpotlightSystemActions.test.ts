/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { ref } from "vue";
import type { Router } from "vue-router";
import { useSpotlightSystemActions } from "@/v8/composables/spotlight/useSpotlightSystemActions";

function actions(scheme: App.Enum.ColorScheme, canEdit: boolean, setGlobal = vi.fn(() => Promise.resolve())) {
	const set = vi.fn();
	const toast = { add: vi.fn() };
	const close = vi.fn();
	const rights = ref({ settings: { can_edit: canEdit } } as App.Http.Resources.Rights.GlobalRightsResource);
	const items = useSpotlightSystemActions([], {} as Router, ref(scheme), rights, set, setGlobal, toast, ref(false), vi.fn(), close);
	return { items: items.value, set, setGlobal, toast, close };
}

// Feature 145 (FR-145-07, NFR-145-05, S-145-11).
describe("useSpotlightSystemActions colour scheme", () => {
	it.each([
		["light", ["search-palette.dark_mode", "search-palette.system_mode"], ["lucide:moon", "lucide:monitor"]],
		["dark", ["search-palette.light_mode", "search-palette.system_mode"], ["lucide:sun", "lucide:monitor"]],
		["system", ["search-palette.light_mode", "search-palette.dark_mode"], ["lucide:sun", "lucide:moon"]],
	] as const)("lists the two schemes other than %s", (scheme, labels, icons) => {
		const { items } = actions(scheme, false);
		expect(items.map((item) => item.label)).toEqual(labels);
		expect(items.map((item) => item.icon)).toEqual(icons);
	});

	it("saves this browser's choice for a guest", () => {
		const { items, set, setGlobal, close } = actions("light", false);
		items[1].onSelect?.(new Event("select"));
		expect(close).toHaveBeenCalled();
		expect(set).toHaveBeenCalledWith("system");
		expect(setGlobal).not.toHaveBeenCalled();
	});

	it("saves the admin default for an admin", () => {
		const { items, set, setGlobal } = actions("light", true);
		items[0].onSelect?.(new Event("select"));
		expect(setGlobal).toHaveBeenCalledWith("dark");
		expect(set).not.toHaveBeenCalled();
	});

	it("shows an error toast when the admin save fails", async () => {
		const setGlobal = vi.fn(() => Promise.reject({ response: { data: { message: "nope" } } }));
		const { items, toast } = actions("dark", true, setGlobal);
		items[0].onSelect?.(new Event("select"));
		await vi.waitFor(() => expect(toast.add).toHaveBeenCalled());
		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "nope" }));
	});
});
