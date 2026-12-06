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
	it("shows the colour dot, ✓ and the dimmed ✕ from the album row", () => {
		const picked = flagsOf({ colour_label: "red", cull_status: CullStatus.PICKED });
		expect([picked.colourLabel.value, picked.isPicked.value, picked.isRejected.value]).toEqual(["red", true, false]);

		const rejected = flagsOf({ colour_label: null, cull_status: CullStatus.REJECTED });
		expect([rejected.colourLabel.value, rejected.isPicked.value, rejected.isRejected.value]).toEqual([null, false, true]);
	});

	it("shows nothing when the fields are absent (visitors)", () => {
		const flags = flagsOf({});
		expect([flags.colourLabel.value, flags.isPicked.value, flags.isRejected.value]).toEqual([null, false, false]);
	});

	it("shows nothing without Pro, though values are stored (FR-129-16)", () => {
		useLycheeStateStore().is_pro_enabled = false;
		const flags = flagsOf({ colour_label: "blue", cull_status: CullStatus.REJECTED });
		expect([flags.colourLabel.value, flags.isPicked.value, flags.isRejected.value]).toEqual([null, false, false]);
	});
});
