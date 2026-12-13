/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 131, UI-131-01 (owner 2026-12-13): the gauges, tracks, wheels and
 * curve tints of the Lightroom drawer, as Lightroom Classic draws its
 * Develop sliders. The colours here describe the photo's colours (a hue, a
 * white balance), not the app's chrome: they are the one place the drawer
 * spells colours out, and they stay the same in both themes.
 */

/** The range of a slider and the value its fill starts from. */
export type Scale = { min: number; max: number; origin: number; log?: true };

export const SCALES = {
	bipolar: { min: -100, max: 100, origin: 0 },
	percent: { min: 0, max: 100, origin: 0 },
	ev: { min: -5, max: 5, origin: 0 },
	kelvin: { min: 2000, max: 50000, origin: 2000, log: true },
	tint: { min: -150, max: 150, origin: 0 },
	sharpening: { min: 0, max: 150, origin: 0 },
	radius: { min: 0.5, max: 3, origin: 0.5 },
	fringe: { min: 0, max: 20, origin: 0 },
	rotate: { min: -10, max: 10, origin: 0 },
	scale: { min: 50, max: 150, origin: 100 },
	angle: { min: -45, max: 45, origin: 0 },
} as const satisfies Record<string, Scale>;

/**
 * A read-only slider: where the tick and the origin sit on the line (0 to 1,
 * left to right), and its coloured track (a CSS background) or `null` for a
 * plain line.
 */
export type Gauge = { position: number; origin: number; track: string | null };

function round(value: number, decimals: number): number {
	const factor = 10 ** decimals;
	return Math.round(value * factor) / factor;
}

function at(value: number, scale: Scale): number {
	const ratio = scale.log === true ? Math.log(value / scale.min) / Math.log(scale.max / scale.min) : (value - scale.min) / (scale.max - scale.min);
	return round(Math.min(1, Math.max(0, ratio)), 4);
}

export function gauge(value: number, scale: Scale, track: string | null = null): Gauge {
	return { position: at(value, scale), origin: at(scale.origin, scale), track };
}

/** A colour at Lightroom's track saturation. */
function hsl(hue: number, saturation = 70, lightness = 50): string {
	return `hsl(${((hue % 360) + 360) % 360} ${saturation}% ${lightness}%)`;
}

const horizontal = (...stops: string[]) => `linear-gradient(to right, ${stops.join(", ")})`;

/** Temperature: blue (cool) to yellow (warm). */
export const TEMPERATURE_TRACK = horizontal(hsl(215, 75, 55), hsl(50, 85, 55));
/** Tint and Shadows tint: green to magenta. */
export const TINT_TRACK = horizontal(hsl(120, 55, 45), hsl(300, 60, 55));
/** Saturation and Vibrance: grey to every colour. */
export const COLOURFUL_TRACK = `${horizontal(hsl(0, 0, 50), "transparent")}, ${horizontal(...[0, 60, 120, 180, 240, 300].map((h) => hsl(h)))}`;
/** Colour grading luminance: dark to light. */
export const NEUTRAL_LUMINANCE_TRACK = horizontal(hsl(0, 0, 12), hsl(0, 0, 88));

/** The saturation of the HSL and Calibration tracks: muted, as in Lightroom (owner 2026-12-13). */
const MUTED = 60;

/** Hue of a colour: its neighbours on each side. */
export function hueTrack(hue: number): string {
	return horizontal(hsl(hue - 30, MUTED, 55), hsl(hue, MUTED, 55), hsl(hue + 30, MUTED, 55));
}

/** Saturation of a colour: grey to the colour. */
export function saturationTrack(hue: number): string {
	return horizontal(hsl(hue, 0, 55), hsl(hue, MUTED, 55));
}

/** Luminance of a colour: dark to light. */
export function luminanceTrack(hue: number): string {
	return horizontal(hsl(hue, MUTED, 18), hsl(hue, MUTED, 50), hsl(hue, MUTED, 82));
}

/** The hue of each colour of Lightroom's HSL and B&W panels. */
export const HSL_HUES: Record<string, number> = { red: 0, orange: 30, yellow: 60, green: 120, aqua: 180, blue: 240, purple: 270, magenta: 300 };

/**
 * A colour grading wheel: red at 3 o'clock, hues counter-clockwise, grey in
 * the centre. A conic gradient turns clockwise from 3 o'clock (`from 90deg`),
 * so its stops run the hues backwards.
 */
export const HUE_WHEEL =
	"radial-gradient(closest-side, hsl(0 0% 55%), hsl(0 0% 55% / 0)), " +
	`conic-gradient(from 90deg, ${Array.from({ length: 13 }, (_, i) => `${hsl(360 - i * 30, 75, 52)} ${i * 30}deg`).join(", ")})`;

/** Where the dot of a wheel sits, in percent of the disk: the hue as angle, the saturation (0–100) as radius. */
export function wheelDot(hue: number, saturation: number): { x: number; y: number } {
	const radius = Math.min(100, Math.max(0, saturation)) / 2;
	const angle = (hue * Math.PI) / 180;
	return { x: round(50 + radius * Math.cos(angle), 2) + 0, y: round(50 - radius * Math.sin(angle), 2) + 0 };
}

export type CurveChannel = "all" | "red" | "green" | "blue";

const CHANNEL_HUES: Record<Exclude<CurveChannel, "all">, number> = { red: 0, green: 120, blue: 240 };

/**
 * The background of the tone curve of one colour: the colour above the
 * diagonal (raising the curve adds it), its complement below.
 */
export function curveTint(channel: CurveChannel): string | null {
	if (channel === "all") {
		return null;
	}
	const hue = CHANNEL_HUES[channel];
	return `linear-gradient(to bottom right, ${hsl(hue, 75, 50).replace(")", " / 0.4)")}, transparent 50%, ${hsl(hue + 180, 75, 50).replace(")", " / 0.4)")})`;
}
