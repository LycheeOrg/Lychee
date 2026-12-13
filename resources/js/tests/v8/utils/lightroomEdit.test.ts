/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { lightroomControls, lightroomGroups, regionValue } from "@/v8/utils/lightroomEdit";
import {
	COLOURFUL_TRACK,
	NEUTRAL_LUMINANCE_TRACK,
	SCALES,
	TEMPERATURE_TRACK,
	TINT_TRACK,
	gauge,
	hueTrack,
	luminanceTrack,
	saturationTrack,
	wheelDot,
} from "@/v8/utils/lightroomScales";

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
const group = (e: Edit, key: string) => lightroomGroups(e).find((g) => g.key === key);
const rows = (e: Edit, key: string) => group(e, key)?.sections.flatMap((s) => s.rows) ?? [];
/** Rows without their gauges, to check labels and values. */
const texts = (e: Edit, key: string) => rows(e, key).map(({ label, value }) => ({ label, value }));
const gaugeOf = (e: Edit, key: string, label: string) => rows(e, key).find((r) => r.label === label)?.gauge;
const F = "gallery.lightroom.fields.";

describe("lightroomGroups (FR-131-13)", () => {
	it("lists only the groups the edit has", () => {
		expect(keys(edit())).toEqual([]);
		expect(keys(edit({ exposure: 0.47, sharpening: { amount: 40, radius: 1, detail: 25, masking: 0 } }))).toEqual(["basic", "detail"]);
	});

	it("omits zero and empty values", () => {
		expect(texts(edit({ exposure: 0, contrast: 51, highlights: null, white_balance: "" }), "basic")).toEqual([
			{ label: F + "contrast", value: "+51" },
		]);
	});

	it("formats signed, decimal and Kelvin values", () => {
		expect(texts(edit({ white_balance: "As Shot", temperature: 5200, exposure: 0.47, dehaze: -4, shadows: -38 }), "basic")).toEqual([
			{ label: F + "white_balance", value: "As Shot" },
			{ label: F + "temperature", value: "5200 K" },
			{ label: F + "exposure", value: "+0.47" },
			{ label: F + "shadows", value: "−38" },
			{ label: F + "dehaze", value: "−4" },
		]);
	});

	it("draws a gauge for every ranged slider, none for text", () => {
		const e = edit({ white_balance: "As Shot", exposure: 0.2, highlights: -7, sharpening: { amount: 40, radius: 1, detail: 25, masking: 0 } });

		expect(gaugeOf(e, "basic", F + "white_balance")).toBeUndefined();
		expect(gaugeOf(e, "basic", F + "exposure")).toEqual(gauge(0.2, SCALES.ev));
		expect(gaugeOf(e, "basic", F + "highlights")).toEqual(gauge(-7, SCALES.bipolar));
		expect(gaugeOf(e, "detail", F + "sharpening_amount")).toEqual(gauge(40, SCALES.sharpening));
		expect(gaugeOf(e, "detail", F + "sharpening_radius")).toEqual(gauge(1, SCALES.radius));
	});

	it("colours white balance and saturation as Lightroom does", () => {
		const e = edit({ temperature: 6000, tint: 13, vibrance: 12, saturation: -8 });

		expect(gaugeOf(e, "basic", F + "temperature")).toEqual(gauge(6000, SCALES.kelvin, TEMPERATURE_TRACK));
		expect(gaugeOf(e, "basic", F + "tint")).toEqual(gauge(13, SCALES.tint, TINT_TRACK));
		expect(gaugeOf(e, "basic", F + "vibrance")?.track).toBe(COLOURFUL_TRACK);
		expect(gaugeOf(e, "basic", F + "saturation")?.track).toBe(COLOURFUL_TRACK);
	});

	it("clusters the rows as Lightroom does, one section per cluster (owner 2026-12-13)", () => {
		const labels = (e: Edit, key: string) => group(e, key)?.sections.map((section) => section.rows.map((row) => row.label.replace(F, "")));
		const basic = edit({
			white_balance: "As Shot",
			temperature: 6000,
			tint: 13,
			exposure: 0.2,
			contrast: 5,
			highlights: -7,
			shadows: 21,
			whites: -11,
			blacks: 5,
			texture: 3,
			clarity: 10,
			dehaze: -4,
			vibrance: 8,
			saturation: -6,
		});
		const curve = edit({
			tone_curve_name: "Custom",
			parametric_curve: { highlights: -18, lights: 11, darks: -11, shadows: -4, shadow_split: 22, midtone_split: 43, highlight_split: 83 },
		});

		expect(labels(basic, "basic")).toEqual([
			["white_balance", "temperature", "tint"],
			["exposure", "contrast"],
			["highlights", "shadows", "whites", "blacks"],
			["texture", "clarity", "dehaze"],
			["vibrance", "saturation"],
		]);
		expect(labels(curve, "tone_curve")).toEqual([
			["tone_curve_name"],
			["parametric_curve_highlights", "parametric_curve_lights", "parametric_curve_darks", "parametric_curve_shadows"],
			["parametric_curve_shadow_split", "parametric_curve_midtone_split", "parametric_curve_highlight_split"],
		]);
	});

	it("keeps the crop with the crop angle in Geometry", () => {
		const e = edit({ transform: { vertical: 5 }, crop: { top: 0.02, left: 0.02, bottom: 0.98, right: 0.98, angle: 1 } });

		expect(group(e, "geometry")?.sections.map((section) => section.rows.map((row) => row.label.replace(F, "")))).toEqual([
			["transform_vertical"],
			["crop_angle", "crop"],
		]);
	});

	it("splits HSL into Hue, Saturation and Luminance, one row per adjusted colour", () => {
		const hsl = {
			red: { hue: 10, saturation: -21, luminance: 0 },
			orange: null,
			yellow: { hue: 0, saturation: 0, luminance: 5 },
		};
		const colour = group(edit({ hsl, gray_mixer: { red: -10 } }), "colour");

		expect(colour?.sections.map((s) => s.title)).toEqual([F + "hue", F + "saturation", F + "luminance", null]);
		expect(colour?.sections[0].rows).toEqual([{ label: F + "hsl_red", value: "+10", gauge: gauge(10, SCALES.bipolar, hueTrack(0)) }]);
		expect(colour?.sections[1].rows).toEqual([{ label: F + "hsl_red", value: "−21", gauge: gauge(-21, SCALES.bipolar, saturationTrack(0)) }]);
		expect(colour?.sections[2].rows).toEqual([{ label: F + "hsl_yellow", value: "+5", gauge: gauge(5, SCALES.bipolar, luminanceTrack(60)) }]);
		expect(colour?.sections[3].rows).toEqual([
			{ label: F + "gray_mixer_red", value: "−10", gauge: gauge(-10, SCALES.bipolar, luminanceTrack(0)) },
		]);
	});

	it("colours the calibration sliders by their primary", () => {
		const e = edit({ calibration: { shadow_tint: 3, red_hue: -1, green_saturation: 4, blue_hue: 2 } });

		expect(gaugeOf(e, "calibration", F + "calibration_shadow_tint")?.track).toBe(TINT_TRACK);
		expect(gaugeOf(e, "calibration", F + "calibration_red_hue")).toEqual(gauge(-1, SCALES.bipolar, hueTrack(0)));
		expect(gaugeOf(e, "calibration", F + "calibration_green_saturation")?.track).toBe(saturationTrack(120));
		expect(gaugeOf(e, "calibration", F + "calibration_blue_hue")?.track).toBe(hueTrack(240));
	});

	it("shows colour grading as three wheels on one line, dark to light, then Blending and Balance", () => {
		const color_grading = {
			shadow_hue: 283,
			shadow_saturation: 7,
			shadow_luminance: 3,
			highlight_hue: 47,
			highlight_saturation: 12,
			midtone_hue: 0,
			midtone_saturation: 0,
			global_hue: 0,
			global_saturation: 0,
			blending: 50,
			balance: 0,
		};
		const grading = group(edit({ color_grading }), "colour_grading");

		expect(grading?.wheels?.map((w) => w.key)).toEqual(["shadow", "midtone", "highlight"]);
		expect(grading?.wheels?.[0]).toEqual({
			key: "shadow",
			label: F + "shadows",
			dot: wheelDot(283, 7),
			direction: wheelDot(283, 100),
			value: "283° · 7",
			luminance: { value: "+3", gauge: gauge(3, SCALES.bipolar, NEUTRAL_LUMINANCE_TRACK) },
			aria: `${F}shadows: ${F}hue 283°, ${F}saturation 7, ${F}luminance +3`,
		});
		expect(grading?.wheels?.[1].luminance.value).toBe("0");
		expect(grading?.wheels?.[1].direction).toBeNull();
		expect(texts(edit({ color_grading }), "colour_grading")).toEqual([{ label: F + "color_grading_blending", value: "50" }]);
	});

	it("adds the Global wheel only when it is set", () => {
		const grading = group(edit({ color_grading: { global_saturation: 10, global_hue: 200 } }), "colour_grading");

		expect(grading?.wheels?.map((w) => w.key)).toEqual(["shadow", "midtone", "highlight", "global"]);
		expect(grading?.wheels?.[3].label).toBe(F + "global");
		expect(group(edit({ color_grading: { blending: 50 } }), "colour_grading")?.wheels).toBeUndefined();
	});

	it("lists the zero values too when asked for all (owner 2026-12-13), never the missing ones", () => {
		const e = edit({ exposure: 0, contrast: 51, highlights: null, vignette: { amount: 0, midpoint: 50 } });
		const all = (key: string) =>
			lightroomGroups(e, (k) => k, { all: true })
				.find((g) => g.key === key)
				?.sections.flatMap((s) => s.rows) ?? [];

		expect(all("basic")).toEqual([
			{ label: F + "exposure", value: "0.00", gauge: gauge(0, SCALES.ev) },
			{ label: F + "contrast", value: "+51", gauge: gauge(51, SCALES.bipolar) },
		]);
		expect(all("effects").map((r) => r.value)).toEqual(["0", "50"]);
		expect(rows(e, "effects").map((r) => r.value)).toEqual(["50"]);
	});

	it("shows every wheel when asked for all, even at 0", () => {
		const e = edit({ color_grading: { shadow_hue: 0, shadow_saturation: 0, blending: 50 } });

		expect(group(e, "colour_grading")?.wheels).toBeUndefined();
		expect(
			lightroomGroups(e, (k) => k, { all: true })
				.find((g) => g.key === "colour_grading")
				?.wheels?.map((w) => w.key),
		).toEqual(["shadow", "midtone", "highlight", "global"]);
	});

	it("summarises masks and counts spots", () => {
		const local_adjustments = {
			mask_groups: [{ name: "Darken Background", exposure: -0.125, contrast: 0, clarity: 10, masks: [{ type: "Mask/Image" }] }],
			brushes: [],
			linear_gradients: [],
			radial_gradients: [],
			spots: [{ type: "heal" }, { type: "clone" }],
		};
		expect(texts(edit({ local_adjustments, has_local_adjustments: true }), "masks")).toEqual([
			{ label: "Darken Background", value: "gallery.lightroom.fields.exposure −0.13 · gallery.lightroom.fields.clarity +10" },
			{ label: "gallery.lightroom.fields.spots", value: "2" },
		]);
	});
});

describe("regionValue (histogram hover)", () => {
	it("gives the edit's value for a histogram region, as the Basic panel shows it", () => {
		const e = edit({ exposure: 0.2, shadows: 21, whites: -11, blacks: 0 });

		expect(regionValue(e, "exposure")).toBe("+0.20");
		expect(regionValue(e, "shadows")).toBe("+21");
		expect(regionValue(e, "whites")).toBe("−11");
		expect(regionValue(e, "blacks")).toBe("0");
		expect(regionValue(e, "highlights")).toBeNull();
	});
});

describe("lightroomControls (S-131-24)", () => {
	const base = {
		canSeeLightroom: true,
		isSePreview: false,
		isSmartAlbum: false,
		visibility: "owner" as App.Enum.LightroomAccess,
		isAdmin: false,
		photoOwnerId: 2,
		albumOwnerId: undefined,
		userId: 1,
		hasEdit: true,
	};

	it("shows the button only for a photo with an edit; the key works whenever the right holds", () => {
		expect(lightroomControls(base)).toEqual({ canToggle: true, showButton: true, preview: false });
		expect(lightroomControls({ ...base, hasEdit: false })).toEqual({ canToggle: true, showButton: false, preview: false });
	});

	it("offers nothing without the right", () => {
		expect(lightroomControls({ ...base, canSeeLightroom: false })).toEqual({ canToggle: false, showButton: false, preview: false });
	});

	it("needs the photo owner in a smart album at level owner", () => {
		expect(lightroomControls({ ...base, isSmartAlbum: true })).toEqual({ canToggle: false, showButton: false, preview: false });
		expect(lightroomControls({ ...base, isSmartAlbum: true, userId: 2 })).toEqual({ canToggle: true, showButton: true, preview: false });
	});

	describe("per photo in a smart album, as the server decides (Q-131-18 A)", () => {
		const smart = { ...base, isSmartAlbum: true };

		it("lets admins see every photo's edit", () => {
			expect(lightroomControls({ ...smart, isAdmin: true }).canToggle).toBe(true);
			expect(lightroomControls({ ...smart, visibility: "admin", isAdmin: true }).canToggle).toBe(true);
			expect(lightroomControls({ ...smart, visibility: "admin", userId: 2 }).canToggle).toBe(false);
		});

		it("lets anyone through at level guest, logged-in users at level authenticated", () => {
			expect(lightroomControls({ ...smart, visibility: "guest", userId: null }).canToggle).toBe(true);
			expect(lightroomControls({ ...smart, visibility: "authenticated" }).canToggle).toBe(true);
			expect(lightroomControls({ ...smart, visibility: "authenticated", userId: null }).canToggle).toBe(false);
		});

		it("still needs the album right", () => {
			expect(lightroomControls({ ...smart, visibility: "guest", canSeeLightroom: false }).canToggle).toBe(false);
		});
	});
});

describe("lightroomControls in the SE preview (FR-131-19, Q-131-15 A)", () => {
	const preview = {
		canSeeLightroom: false,
		isSePreview: true,
		isSmartAlbum: false,
		visibility: "owner" as App.Enum.LightroomAccess,
		isAdmin: false,
		photoOwnerId: 1,
		albumOwnerId: undefined,
		userId: 1,
		hasEdit: false,
	};

	it("offers the key and the button on every photo of the logged-in user, as a preview", () => {
		expect(lightroomControls(preview)).toEqual({ canToggle: true, showButton: true, preview: true });
		expect(lightroomControls({ ...preview, isSmartAlbum: true })).toEqual({ canToggle: true, showButton: true, preview: true });
	});

	it("takes the album's owner when the photo's is not sent (v2 loader, regular album, Q-131-19 C)", () => {
		expect(lightroomControls({ ...preview, photoOwnerId: undefined, albumOwnerId: 1 })).toEqual({
			canToggle: true,
			showButton: true,
			preview: true,
		});
		expect(lightroomControls({ ...preview, photoOwnerId: undefined, albumOwnerId: 2 })).toEqual({
			canToggle: false,
			showButton: false,
			preview: false,
		});
	});

	it("offers nothing on someone else's photo or to a guest", () => {
		expect(lightroomControls({ ...preview, photoOwnerId: 2 })).toEqual({ canToggle: false, showButton: false, preview: false });
		expect(lightroomControls({ ...preview, userId: null })).toEqual({ canToggle: false, showButton: false, preview: false });
		expect(lightroomControls({ ...preview, userId: null, photoOwnerId: null })).toEqual({ canToggle: false, showButton: false, preview: false });
		expect(lightroomControls({ ...preview, userId: null, photoOwnerId: undefined, albumOwnerId: null })).toEqual({
			canToggle: false,
			showButton: false,
			preview: false,
		});
	});

	it("offers nothing without the SE preview", () => {
		expect(lightroomControls({ ...preview, isSePreview: false })).toEqual({ canToggle: false, showButton: false, preview: false });
	});
});
