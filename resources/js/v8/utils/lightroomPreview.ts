/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 132, FR-132-19 (Q-132-16 A): the edit shown by the SE preview of the
 * Lightroom drawer. Generated in the browser, never asked from the server, and
 * seeded by the photo id: a photo keeps its values while the user browses,
 * other photos get others. Every panel is populated with plausible values.
 */

type Edit = App.Http.Resources.Lightroom.LightroomEditResource;

const COLOURS = ["red", "orange", "yellow", "green", "aqua", "blue", "purple", "magenta"];

/** FNV-1a: a 32-bit seed from the photo id. */
function seedOf(id: string): number {
	let hash = 0x811c9dc5;
	for (let i = 0; i < id.length; i++) {
		hash ^= id.charCodeAt(i);
		hash = Math.imul(hash, 0x01000193);
	}
	return hash >>> 0;
}

/** Mulberry32: a small seeded generator of numbers in [0, 1). */
function generator(seed: number): () => number {
	let state = seed;
	return () => {
		state = (state + 0x6d2b79f5) >>> 0;
		let t = state;
		t = Math.imul(t ^ (t >>> 15), t | 1);
		t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
		return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
	};
}

export function previewEdit(photoId: string): Edit {
	const random = generator(seedOf(photoId));
	/** An integer in [min, max]. */
	const int = (min: number, max: number) => min + Math.floor(random() * (max - min + 1));
	/** A number in [min, max] with `decimals` decimals. */
	const real = (min: number, max: number, decimals: number) => Number((min + random() * (max - min)).toFixed(decimals));
	/** Zero about one time in `odds`, else an integer in [min, max]: not every slider moves. */
	const some = (min: number, max: number, odds = 3) => (int(1, odds) === 1 ? 0 : int(min, max));

	const curve = (spread: number) => [
		{ input: 0, output: int(0, spread) },
		{ input: 64, output: 64 - int(0, spread) },
		{ input: 128, output: 128 + int(-spread, spread) },
		{ input: 192, output: 192 + int(0, spread) },
		{ input: 255, output: 255 - int(0, spread) },
	];

	return {
		camera_raw_version: "16.0",
		process_version: "15.4",
		camera_profile: "Adobe Standard",
		is_monochrome: false,
		white_balance: "Custom",
		temperature: int(90, 150) * 50,
		tint: int(-20, 20),
		incremental_temperature: null,
		incremental_tint: null,
		exposure: real(-1, 1, 2),
		contrast: int(-30, 40),
		highlights: int(-50, 0),
		shadows: int(0, 50),
		whites: int(-30, 30),
		blacks: int(-30, 20),
		texture: some(-10, 25),
		clarity: int(-10, 30),
		dehaze: some(-10, 20),
		vibrance: int(-10, 25),
		saturation: int(-20, 15),
		tone_curve_name: "Custom",
		has_local_adjustments: true,
		look: { name: "Adobe Color", amount: 1 },
		tone_curves: {
			master: curve(16),
			red: int(1, 2) === 1 ? curve(10) : null,
			green: int(1, 3) === 1 ? curve(8) : null,
			blue: int(1, 2) === 1 ? curve(10) : null,
		},
		parametric_curve: {
			highlights: some(-20, 20),
			lights: some(-20, 20),
			darks: some(-20, 20),
			shadows: some(-20, 20),
			shadow_split: 25,
			midtone_split: 50,
			highlight_split: 75,
		},
		hsl: Object.fromEntries(
			COLOURS.map((colour) => [colour, { hue: some(-15, 15, 2), saturation: some(-30, 20, 2), luminance: some(-20, 20, 2) }]),
		),
		gray_mixer: null,
		color_grading: {
			shadow_hue: int(180, 240),
			shadow_saturation: int(5, 25),
			shadow_luminance: some(-10, 10),
			midtone_hue: int(0, 359),
			midtone_saturation: int(0, 10),
			midtone_luminance: 0,
			highlight_hue: int(30, 60),
			highlight_saturation: int(5, 25),
			highlight_luminance: some(-10, 10),
			global_hue: 0,
			global_saturation: 0,
			global_luminance: 0,
			blending: 50,
			balance: int(-20, 20),
		},
		sharpening: { amount: int(30, 60), radius: real(0.8, 1.4, 1), detail: 25, masking: int(0, 40) },
		noise_reduction: {
			luminance: int(0, 30),
			luminance_detail: 50,
			luminance_contrast: 0,
			color: 25,
			color_detail: 50,
			color_smoothness: 50,
		},
		vignette: { amount: int(-30, -5), midpoint: 50, feather: 50, roundness: 0, highlight_contrast: 0 },
		grain: { amount: some(5, 30), size: 25, frequency: 50 },
		lens_corrections: {
			profile_enabled: true,
			profile_name: "Adobe (Canon EF 85mm f/1.4L IS USM)",
			remove_chromatic_aberration: true,
			distortion: 0,
			vignetting: 0,
			defringe_purple_amount: 0,
			defringe_green_amount: 0,
		},
		transform: { upright: 0, vertical: some(-10, 10), horizontal: 0, rotate: real(-2, 2, 1), aspect: 0, scale: 100, offset_x: 0, offset_y: 0 },
		calibration: {
			shadow_tint: some(-5, 5),
			red_hue: some(-10, 10),
			red_saturation: some(-10, 15),
			green_hue: some(-10, 10),
			green_saturation: some(-10, 15),
			blue_hue: some(-10, 10),
			blue_saturation: some(-10, 15),
		},
		crop: { top: 0.02, left: 0.02, bottom: 0.98, right: 0.98, angle: real(-2, 2, 2) },
		local_adjustments: {
			mask_groups: [
				{ name: "", exposure: real(0.1, 0.6, 2), clarity: int(5, 20) },
				{ name: "", exposure: real(-0.6, -0.1, 2), dehaze: int(5, 20) },
			],
			brushes: [],
			linear_gradients: [],
			radial_gradients: [],
			spots: Array.from({ length: int(0, 4) }, () => ({ type: "heal" })),
		},
	};
}
