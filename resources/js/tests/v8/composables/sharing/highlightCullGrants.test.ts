/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { ref } from "vue";

const canEdit = vi.hoisted(() => ({ value: true }));
vi.mock("@/composables/useGlobalRights", () => ({
	useGlobalRights: () => ({ rights: { value: { root_album: { can_upload: true, can_edit: canEdit.value } } } }),
}));

import { useHighlightCullGrants } from "@/v8/composables/sharing/highlightCullGrants";
import { useLycheeStateStore } from "@/stores/LycheeState";

beforeEach(() => {
	setActivePinia(createPinia());
	canEdit.value = true;
	useLycheeStateStore().is_pro_enabled = true;
	useLycheeStateStore().is_culling_enabled = true;
});

describe("highlight and cull grants of a sharing row (Feature 129, FR-129-07)", () => {
	it("shows both ticked and locked while Edit is ticked, without changing them (UI-129-06)", () => {
		const edit = ref(false);
		const grants = useHighlightCullGrants(edit);
		grants.load({ grants_highlight: false, grants_cull: true });

		expect([grants.highlightShown.value, grants.cullShown.value]).toEqual([false, true]);
		expect(grants.isHighlightLocked.value).toBe(false);

		edit.value = true;
		expect([grants.highlightShown.value, grants.cullShown.value]).toEqual([true, true]);
		expect([grants.isHighlightLocked.value, grants.isCullLocked.value]).toEqual([true, true]);
		expect(grants.payload()).toEqual({ grants_highlight: false, grants_cull: true });
	});

	it("stores what the checkbox sets", () => {
		const grants = useHighlightCullGrants(ref(false));
		grants.highlightShown.value = true;

		expect(grants.payload()).toEqual({ grants_highlight: true, grants_cull: false });
	});

	it("sends cull as false without Pro, so a lapsed grant is cleared (S-129-22, Q-129-25)", () => {
		useLycheeStateStore().is_pro_enabled = false;
		const grants = useHighlightCullGrants(ref(false));
		grants.load({ grants_highlight: true, grants_cull: true });

		expect(grants.isCullOffered.value).toBe(false);
		expect(grants.payload()).toEqual({ grants_highlight: true, grants_cull: false });
	});

	it("sends cull as false while culling is off, even on Pro (FR-129-21)", () => {
		useLycheeStateStore().is_culling_enabled = false;
		const grants = useHighlightCullGrants(ref(false));
		grants.load({ grants_highlight: true, grants_cull: true });

		expect(grants.isCullOffered.value).toBe(false);
		expect(grants.payload()).toEqual({ grants_highlight: true, grants_cull: false });
	});

	it("needs the sharer's edit right to give either, but lets a given one be removed", () => {
		canEdit.value = false;
		const grants = useHighlightCullGrants(ref(false));
		grants.load({ grants_highlight: true, grants_cull: false });

		expect(grants.isHighlightLocked.value).toBe(false);
		expect(grants.isCullLocked.value).toBe(true);
	});
});
