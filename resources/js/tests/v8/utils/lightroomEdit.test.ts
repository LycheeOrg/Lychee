/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { lightroomControls, lightroomGroups } from "@/v8/utils/lightroomEdit";

/** Feature 131, FR-131-13 (UI-131-01, S-131-24). */

type Edit = App.Http.Resources.Lightroom.LightroomEditResource;

function edit(values: Partial<Edit> = {}): Edit {
	return {
		camera_raw_version: "15.0",
		process_version: "15.4",
		camera_profile: "Adobe Color",
		is_monochrome: false,
		white_balance: null,
		temperature: null,
		tint: null,
		incremental_temperature: null,
		incremental_tint: null,
		exposure: null,
		contrast: null,
		highlights: null,
		shadows: null,
		whites: null,
		blacks: null,
		texture: null,
		clarity: null,
		dehaze: null,
		vibrance: null,
		saturation: null,
		tone_curve_name: null,
		has_local_adjustments: false,
		look: null,
		tone_curves: null,
		parametric_curve: null,
		hsl: null,
		gray_mixer: null,
		color_grading: null,
		sharpening: null,
		noise_reduction: null,
		vignette: null,
		grain: null,
		lens_corrections: null,
		transform: null,
		calibration: null,
		crop: null,
		local_adjustments: null,
		...values,
	};
}

const keys = (e: Edit) => lightroomGroups(e).map((g) => g.key);
const rows = (e: Edit, group: string) => lightroomGroups(e).find((g) => g.key === group)?.rows ?? [];

describe("lightroomGroups (FR-131-13)", () => {
	it("lists only the groups the edit has", () => {
		expect(keys(edit())).toEqual([]);
		expect(keys(edit({ exposure: 0.47, sharpening: { amount: 40, radius: 1, detail: 25, masking: 0 } }))).toEqual(["basic", "detail"]);
	});

	it("omits zero and empty values", () => {
		expect(rows(edit({ exposure: 0, contrast: 51, highlights: null, white_balance: "" }), "basic")).toEqual([
			{ label: "gallery.lightroom.fields.contrast", value: "+51" },
		]);
	});

	it("formats signed, decimal and Kelvin values", () => {
		expect(rows(edit({ white_balance: "As Shot", temperature: 5200, exposure: 0.47, dehaze: -4, shadows: -38 }), "basic")).toEqual([
			{ label: "gallery.lightroom.fields.white_balance", value: "As Shot" },
			{ label: "gallery.lightroom.fields.temperature", value: "5200 K" },
			{ label: "gallery.lightroom.fields.exposure", value: "+0.47" },
			{ label: "gallery.lightroom.fields.shadows", value: "−38" },
			{ label: "gallery.lightroom.fields.dehaze", value: "−4" },
		]);
	});

	it("shows one row per adjusted colour in HSL", () => {
		const hsl = { red: { hue: 10, saturation: -21, luminance: 0 }, orange: null, yellow: { hue: 0, saturation: 0, luminance: 0 } };
		expect(rows(edit({ hsl }), "colour")).toEqual([{ label: "gallery.lightroom.fields.hsl_red", value: "H +10 · S −21" }]);
	});

	it("summarises masks and counts spots", () => {
		const local_adjustments = {
			mask_groups: [{ name: "Darken Background", exposure: -0.125, contrast: 0, clarity: 10, masks: [{ type: "Mask/Image" }] }],
			brushes: [],
			linear_gradients: [],
			radial_gradients: [],
			spots: [{ type: "heal" }, { type: "clone" }],
		};
		expect(rows(edit({ local_adjustments, has_local_adjustments: true }), "masks")).toEqual([
			{ label: "Darken Background", value: "gallery.lightroom.fields.exposure −0.13 · gallery.lightroom.fields.clarity +10" },
			{ label: "gallery.lightroom.fields.spots", value: "2" },
		]);
	});
});

describe("lightroomControls (S-131-24)", () => {
	const base = { canSeeLightroom: true, isSmartAlbum: false, photoOwnerId: 2, userId: 1, hasEdit: true };

	it("shows the button only for a photo with an edit; the key works whenever the right holds", () => {
		expect(lightroomControls(base)).toEqual({ canToggle: true, showButton: true });
		expect(lightroomControls({ ...base, hasEdit: false })).toEqual({ canToggle: true, showButton: false });
	});

	it("offers nothing without the right", () => {
		expect(lightroomControls({ ...base, canSeeLightroom: false })).toEqual({ canToggle: false, showButton: false });
	});

	it("needs the photo owner in a smart album", () => {
		expect(lightroomControls({ ...base, isSmartAlbum: true })).toEqual({ canToggle: false, showButton: false });
		expect(lightroomControls({ ...base, isSmartAlbum: true, userId: 2 })).toEqual({ canToggle: true, showButton: true });
	});
});
