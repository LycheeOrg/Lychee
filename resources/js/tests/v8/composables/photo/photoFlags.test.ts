/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { ref } from "vue";
import { usePhotoFlags } from "@/v8/composables/photo/photoFlags";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useAlbumStore } from "@/stores/AlbumState";
import { CullStatus } from "@/utils/cullStatus";

type Photo = App.Http.Resources.Models.PhotoResource;

function flagsOf(values: Partial<Photo>) {
	const photo = ref({ is_highlighted: false, is_validated: true, ...values } as Photo);
	return usePhotoFlags(photo, ref(false), ref(false));
}

beforeEach(() => {
	setActivePinia(createPinia());
	useLycheeStateStore().is_pro_enabled = true;
});

describe("thumbnail culling badges (Feature 129, FR-129-13)", () => {
	it("shows the colour label, ✓ and the dimmed ✕ from the album row", () => {
		const picked = flagsOf({ colour_label: "red", cull_status: CullStatus.PICKED });
		expect([picked.colourLabel.value, picked.isPicked.value, picked.isRejected.value]).toEqual(["red", true, false]);

		const rejected = flagsOf({ colour_label: null, cull_status: CullStatus.REJECTED });
		expect([rejected.colourLabel.value, rejected.isPicked.value, rejected.isRejected.value]).toEqual([null, false, true]);
	});

	it("shows nothing when the fields are absent (visitors)", () => {
		const flags = flagsOf({});
		expect([flags.colourLabel.value, flags.isPicked.value, flags.isRejected.value]).toEqual([null, false, false]);
	});

	it("puts the colour label in a glow around the thumbnail, no offset (UI-129-04)", () => {
		expect(flagsOf({ colour_label: "red" }).shadowClass.value).toBe("shadow-[0_0_12px_4px] shadow-red-500/70");
		expect(flagsOf({ colour_label: "blue" }).shadowClass.value).toBe("shadow-[0_0_12px_4px] shadow-blue-500/70");
	});

	it("keeps the black shadow without a label, visitors included", () => {
		expect(flagsOf({ colour_label: null }).shadowClass.value).toBe("shadow-md shadow-black/25");
		expect(flagsOf({}).shadowClass.value).toBe("shadow-md shadow-black/25");
	});

	it("shows the stored values without Pro too (FR-129-16, Q-129-28)", () => {
		useLycheeStateStore().is_pro_enabled = false;
		const flags = flagsOf({ colour_label: "blue", cull_status: CullStatus.REJECTED });
		expect([flags.colourLabel.value, flags.isPicked.value, flags.isRejected.value]).toEqual(["blue", false, true]);
	});
});

describe("highlight flag (Feature 129, Q-129-37: display only)", () => {
	function inAlbum(rights: Partial<App.Http.Resources.Rights.AlbumRightsResource>) {
		useLycheeStateStore().is_highlighted_flag_enabled = true;
		useAlbumStore().modelAlbum = { id: "a1", rights } as unknown as App.Http.Resources.Models.HeadAlbumResource;
		return flagsOf({ is_highlighted: true }).showHighlightedFlag.value;
	}

	it("shows to whoever highlight_visibility names, even without edit or highlight rights", () => {
		expect(inAlbum({ can_see_highlight: true, can_edit: false, can_highlight: false })).toBe(true);
	});

	it("hides from the others, even editors and highlighters", () => {
		expect(inAlbum({ can_see_highlight: false, can_edit: true, can_highlight: true })).toBe(false);
	});
});
