/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 132, FR-132-13 (UI-132-01): turns a Lightroom edit into the panels
 * of the v8 drawer, in Lightroom's panel order. Only the values the edit
 * has are listed: null, zero, false and empty values are left out, and a
 * panel without value is left out too. Every slider with a known range
 * carries a gauge (owner 2026-12-13), coloured as Lightroom colours it.
 */

import {
	COLOURFUL_TRACK,
	HSL_HUES,
	NEUTRAL_LUMINANCE_TRACK,
	SCALES,
	TEMPERATURE_TRACK,
	TINT_TRACK,
	gauge,
	hueTrack,
	luminanceTrack,
	saturationTrack,
	wheelDot,
	type Gauge,
	type Scale,
} from "@/v8/utils/lightroomScales";

import type { HistogramRegion } from "@/v8/utils/histogram";

type Edit = App.Http.Resources.Lightroom.LightroomEditResource;
type Translate = (key: string) => string;

export type LightroomRow = { label: string; value: string; gauge?: Gauge };
/** Rows under an optional title (HSL: Hue, Saturation, Luminance). */
export type LightroomSection = { title: string | null; rows: LightroomRow[] };
export type CurvePoint = { input: number; output: number };
export type LightroomCurves = Partial<Record<"master" | "red" | "green" | "blue", CurvePoint[]>>;
export type ColourWheel = {
	key: "midtone" | "global" | "shadow" | "highlight";
	label: string;
	/** The dot, in percent of the disk. */
	dot: { x: number; y: number };
	/** Where the dashed line toward the hue meets the rim, or `null` at 0° and 0 (owner 2026-12-13). */
	direction: { x: number; y: number } | null;
	/** Hue and saturation as shown: `283° · 7`. */
	value: string;
	luminance: { value: string; gauge: Gauge };
	aria: string;
};
export type LightroomGroup = { key: string; sections: LightroomSection[]; curves?: LightroomCurves; wheels?: ColourWheel[] };
/** `all`: list the values at 0 too, and every wheel ("Show all", owner 2026-12-13). */
export type LightroomOptions = { all?: boolean };

type Format = "text" | "kelvin" | "signed" | "ev" | "decimal" | "degrees" | "bool";
/** A field: its path in the edit (dots for nested values), how it is shown, its range and track, its label when not its path. */
type Field = { path: string; format: Format; scale?: Scale; track?: string; label?: string };

const MINUS = "−";
const FIELD_KEY = "gallery.lightroom.fields.";
const COLOURS = ["red", "orange", "yellow", "green", "aqua", "blue", "purple", "magenta"];
const PRIMARIES: Record<string, number> = { red: 0, green: 120, blue: 240 };
/** Adjustments of a local correction (mask, brush, gradient) worth summing up. */
const LOCAL_FIELDS = [
	"exposure",
	"contrast",
	"highlights",
	"shadows",
	"whites",
	"blacks",
	"clarity",
	"dehaze",
	"texture",
	"saturation",
	"temperature",
	"tint",
	"hue",
	"sharpness",
	"noise",
];

const text = (path: string): Field => ({ path, format: "text" });
const bool = (path: string): Field => ({ path, format: "bool" });
const signed = (path: string, track?: string): Field => ({ path, format: "signed", scale: SCALES.bipolar, track });
const amount = (path: string, scale: Scale = SCALES.percent): Field => ({ path, format: "decimal", scale });

/** One HSL (or B&W mix) channel: a row per colour, labelled by the colour. */
function perColour(prefix: string, channel: string | null, track: (hue: number) => string): Field[] {
	return COLOURS.map((colour) => ({
		...signed(channel === null ? `${prefix}.${colour}` : `${prefix}.${colour}.${channel}`, track(HSL_HUES[colour])),
		label: `${prefix}_${colour}`,
	}));
}

/** Untitled sections, one per cluster of rows (Lightroom's grouping, owner 2026-12-13). */
const clusters = (...groups: Field[][]) => groups.map((fields) => ({ title: null, fields }));

const GROUPS: { key: string; sections: { title: string | null; fields: Field[] }[] }[] = [
	{
		key: "basic",
		sections: clusters(
			[
				text("white_balance"),
				{ path: "temperature", format: "kelvin", scale: SCALES.kelvin, track: TEMPERATURE_TRACK },
				{ path: "tint", format: "signed", scale: SCALES.tint, track: TINT_TRACK },
				signed("incremental_temperature", TEMPERATURE_TRACK),
				signed("incremental_tint", TINT_TRACK),
			],
			[{ path: "exposure", format: "ev", scale: SCALES.ev }, signed("contrast")],
			["highlights", "shadows", "whites", "blacks"].map((path) => signed(path)),
			["texture", "clarity", "dehaze"].map((path) => signed(path)),
			[signed("vibrance", COLOURFUL_TRACK), signed("saturation", COLOURFUL_TRACK)],
		),
	},
	{
		key: "tone_curve",
		sections: clusters(
			[text("tone_curve_name")],
			["highlights", "lights", "darks", "shadows"].map((region) => signed(`parametric_curve.${region}`)),
			["shadow_split", "midtone_split", "highlight_split"].map((split) => amount(`parametric_curve.${split}`)),
		),
	},
	{
		key: "colour",
		sections: [
			{ title: "hue", fields: perColour("hsl", "hue", hueTrack) },
			{ title: "saturation", fields: perColour("hsl", "saturation", saturationTrack) },
			{ title: "luminance", fields: perColour("hsl", "luminance", luminanceTrack) },
			{ title: null, fields: perColour("gray_mixer", null, luminanceTrack) },
		],
	},
	{
		key: "colour_grading",
		sections: clusters([amount("color_grading.blending"), signed("color_grading.balance")]),
	},
	{
		key: "detail",
		sections: clusters(
			[
				amount("sharpening.amount", SCALES.sharpening),
				amount("sharpening.radius", SCALES.radius),
				amount("sharpening.detail"),
				amount("sharpening.masking"),
			],
			["luminance", "luminance_detail", "luminance_contrast"].map((field) => amount(`noise_reduction.${field}`)),
			["color", "color_detail", "color_smoothness"].map((field) => amount(`noise_reduction.${field}`)),
		),
	},
	{
		key: "optics",
		sections: clusters(
			[bool("lens_corrections.profile_enabled"), text("lens_corrections.profile_name")],
			[bool("lens_corrections.remove_chromatic_aberration")],
			[signed("lens_corrections.distortion"), signed("lens_corrections.vignetting")],
			[amount("lens_corrections.defringe_purple_amount", SCALES.fringe), amount("lens_corrections.defringe_green_amount", SCALES.fringe)],
		),
	},
	{
		key: "geometry",
		sections: clusters(
			[{ path: "transform.upright", format: "decimal" }],
			[
				signed("transform.vertical"),
				signed("transform.horizontal"),
				{ path: "transform.rotate", format: "signed", scale: SCALES.rotate },
				signed("transform.aspect"),
				amount("transform.scale", SCALES.scale),
				signed("transform.offset_x"),
				signed("transform.offset_y"),
			],
			// The crop rectangle joins this cluster (lightroomGroups).
			[{ path: "crop.angle", format: "signed", scale: SCALES.angle }],
		),
	},
	{
		key: "effects",
		sections: clusters(
			[
				signed("vignette.amount"),
				amount("vignette.midpoint"),
				amount("vignette.feather"),
				signed("vignette.roundness"),
				amount("vignette.highlight_contrast"),
			],
			[amount("grain.amount"), amount("grain.size"), amount("grain.frequency")],
		),
	},
	{
		key: "calibration",
		sections: clusters(
			[signed("calibration.shadow_tint", TINT_TRACK)],
			...Object.entries(PRIMARIES).map(([primary, hue]) => [
				signed(`calibration.${primary}_hue`, hueTrack(hue)),
				signed(`calibration.${primary}_saturation`, saturationTrack(hue)),
			]),
		),
	},
];

function at(edit: Edit, path: string): unknown {
	return path
		.split(".")
		.reduce<unknown>((value, key) => (value !== null && typeof value === "object" ? (value as Record<string, unknown>)[key] : undefined), edit);
}

function number(value: number, decimals: number): string {
	return Number.isInteger(value) ? String(Math.abs(value)) : Math.abs(value).toFixed(decimals);
}

function sign(value: number, decimals = 2): string {
	return (value < 0 ? MINUS : "+") + number(value, decimals);
}

/** The value of a field as shown, or `null` when it is left out: zero unless `all`, and always what the edit does not hold. */
function format(value: unknown, kind: Format, t: Translate, all: boolean): string | null {
	if (value === 0 && all) {
		return kind === "ev" ? "0.00" : "0";
	}
	if (value === null || value === undefined || value === "" || value === false || value === 0) {
		return null;
	}
	if (kind === "bool") {
		return t("gallery.lightroom.yes");
	}
	if (typeof value !== "number") {
		return String(value);
	}

	switch (kind) {
		case "kelvin":
			return `${value} K`;
		case "ev":
			return (value < 0 ? MINUS : "+") + Math.abs(value).toFixed(2);
		case "signed":
			return sign(value);
		case "degrees":
			return `${number(value, 0)}°`;
		default:
			return (value < 0 ? MINUS : "") + number(value, 2);
	}
}

function fieldRows(edit: Edit, fields: Field[], t: Translate, all: boolean): LightroomRow[] {
	return fields.flatMap((field) => {
		const raw = at(edit, field.path);
		const value = format(raw, field.format, t, all);
		if (value === null) {
			return [];
		}
		const row: LightroomRow = { label: t(FIELD_KEY + (field.label ?? field.path.replace(".", "_"))), value };
		if (field.scale !== undefined && typeof raw === "number") {
			row.gauge = gauge(raw, field.scale, field.track ?? null);
		}
		return [row];
	});
}

/** Rows of the masks panel: each local correction with its adjustments, then the spot count. */
function maskRows(edit: Edit, t: Translate): LightroomRow[] {
	const local = edit.local_adjustments as Record<string, Record<string, unknown>[] | undefined> | null;
	if (local === null) {
		return [];
	}

	const corrections = [
		...(local.mask_groups ?? []),
		...(local.brushes ?? []),
		...(local.linear_gradients ?? []),
		...(local.radial_gradients ?? []),
	];
	const rows = corrections.map((correction) => {
		const summary = LOCAL_FIELDS.filter((field) => typeof correction[field] === "number" && correction[field] !== 0).map(
			(field) => `${t(FIELD_KEY + field)} ${sign(correction[field] as number)}`,
		);
		const name = typeof correction.name === "string" && correction.name !== "" ? correction.name : t(FIELD_KEY + "mask_unnamed");
		return { label: name, value: summary.length === 0 ? "—" : summary.join(" · ") };
	});

	const spots = local.spots?.length ?? 0;
	return spots === 0 ? rows : [...rows, { label: t(FIELD_KEY + "spots"), value: String(spots) }];
}

/** The tone curves that are not a straight line. */
function curves(edit: Edit): LightroomCurves | undefined {
	const all = edit.tone_curves as Record<string, CurvePoint[] | null> | null;
	if (all === null) {
		return undefined;
	}

	const bent = Object.entries(all).filter(
		(entry): entry is [string, CurvePoint[]] => Array.isArray(entry[1]) && entry[1].some((p) => p.input !== p.output),
	);
	return bent.length === 0 ? undefined : (Object.fromEntries(bent) as LightroomCurves);
}

/** The wheels on one line, dark to light, then Global (owner 2026-12-13); each with its label key. */
const WHEELS: [ColourWheel["key"], string][] = [
	["shadow", "shadows"],
	["midtone", "midtones"],
	["highlight", "highlights"],
	["global", "global"],
];

/**
 * The colour grading wheels (owner 2026-12-13): Shadows, Midtones and
 * Highlights whenever the edit grades a range, Global only when it is set;
 * all four with `all`.
 */
function wheels(edit: Edit, t: Translate, all: boolean): ColourWheel[] | undefined {
	const grading = edit.color_grading;
	if (grading === null) {
		return undefined;
	}

	const value = (key: string): number => grading[key] ?? 0;
	const isSet = (range: string) => ["hue", "saturation", "luminance"].some((part) => value(`${range}_${part}`) !== 0);
	if (!all && !WHEELS.some(([range]) => isSet(range))) {
		return undefined;
	}

	return WHEELS.filter(([range]) => all || range !== "global" || isSet(range)).map(([range, labelKey]) => {
		const hue = value(`${range}_hue`);
		const saturation = value(`${range}_saturation`);
		const luminance = value(`${range}_luminance`);
		const label = t(FIELD_KEY + labelKey);
		const lum = luminance === 0 ? "0" : sign(luminance);
		const [h, s] = [`${number(hue, 0)}°`, number(saturation, 0)];

		return {
			key: range,
			label,
			dot: wheelDot(hue, saturation),
			direction: hue === 0 && saturation === 0 ? null : wheelDot(hue, 100),
			value: `${h} · ${s}`,
			luminance: { value: lum, gauge: gauge(luminance, SCALES.bipolar, NEUTRAL_LUMINANCE_TRACK) },
			aria: `${label}: ${t(FIELD_KEY + "hue")} ${h}, ${t(FIELD_KEY + "saturation")} ${s}, ${t(FIELD_KEY + "luminance")} ${lum}`,
		};
	});
}

export function lightroomGroups(edit: Edit, t: Translate = (key) => key, options: LightroomOptions = {}): LightroomGroup[] {
	const all = options.all === true;
	const groups: LightroomGroup[] = GROUPS.map((group) => ({
		key: group.key,
		sections: group.sections.map((section) => ({
			title: section.title === null ? null : t(FIELD_KEY + section.title),
			rows: fieldRows(edit, section.fields, t, all),
		})),
	}));
	const find = (key: string) => groups.find((group) => group.key === key);

	const toneCurve = find("tone_curve");
	if (toneCurve !== undefined) {
		toneCurve.curves = curves(edit);
	}
	const grading = find("colour_grading");
	if (grading !== undefined) {
		grading.wheels = wheels(edit, t, all);
	}
	const crop = edit.crop as Record<string, number> | null;
	if (crop !== null) {
		find("geometry")
			?.sections.at(-1)
			?.rows.push({
				label: t(FIELD_KEY + "crop"),
				value: ["left", "top", "right", "bottom"].map((side) => (crop[side] ?? 0).toFixed(2)).join(" · "),
			});
	}
	groups.push({ key: "masks", sections: [{ title: null, rows: maskRows(edit, t) }] });

	return groups
		.map((group) => ({ ...group, sections: group.sections.filter((section) => section.rows.length > 0) }))
		.filter((group) => group.sections.length > 0 || group.curves !== undefined || group.wheels !== undefined);
}

/**
 * The edit's value for a histogram region (the Basic slider of the same
 * name), as the Basic panel shows it, `0` included; `null` when the edit
 * does not hold it (owner 2026-12-13).
 */
export function regionValue(edit: Edit, region: HistogramRegion): string | null {
	return format(edit[region], region === "exposure" ? "ev" : "signed", (key) => key, true);
}

export type LightroomControlsInput = {
	/** `rights.can_see_lightroom` of the open album */
	canSeeLightroom: boolean;
	/** `is_se_preview_enabled`: not SE, the SE preview on (FR-132-19). */
	isSePreview: boolean;
	/** The open album is a smart album (no owner): the level is applied per photo (Q-132-05 A, Q-132-18 A). */
	isSmartAlbum: boolean;
	/** `lightroom_visibility`, from the init config (Q-132-18 A). */
	visibility: App.Enum.LightroomAccess;
	/** The user may administrate. */
	isAdmin: boolean;
	/** `photo.owner_id`: sent for every photo by the v3 tiers, for smart albums only by v2. */
	photoOwnerId: number | null | undefined;
	/** The open album's owner, whose photos a regular album holds (Q-132-19 C); `undefined` outside regular albums. */
	albumOwnerId: number | null | undefined;
	userId: number | null | undefined;
	/** `photo.has_lightroom_edit`, from the details tier */
	hasEdit: boolean;
};

/**
 * `App\Enum\LightroomAccess::allows()` (FR-132-07): whether a user passes
 * a level. Admins pass every level but `none`.
 */
export function lightroomLevelAllows(level: App.Enum.LightroomAccess, isLoggedIn: boolean, isOwner: boolean, isAdmin: boolean): boolean {
	const rules: Record<App.Enum.LightroomAccess, boolean> = {
		guest: true,
		authenticated: isLoggedIn,
		owner: isOwner || isAdmin,
		admin: isAdmin,
		none: false,
	};
	return rules[level];
}

/**
 * Whether `d` may toggle the drawer, and whether the dock shows its button
 * (Q-132-09 A + B): the key whenever the user may see edits, the button
 * only on photos that have one. A smart album has no owner: there the
 * visibility level is applied to each photo, as the server does (Q-132-18 A).
 * In the SE preview (FR-132-19, Q-132-15 A) both on every photo of the
 * logged-in user, the drawer then a `preview`; without the photo's owner
 * (v2 listing of a regular album) the album's is used (Q-132-19 C).
 */
export function lightroomControls(input: LightroomControlsInput): { canToggle: boolean; showButton: boolean; preview: boolean } {
	const isLoggedIn = input.userId !== null && input.userId !== undefined;
	const ownerId = input.photoOwnerId ?? input.albumOwnerId;
	const isOwner = isLoggedIn && ownerId === input.userId;
	if (input.isSePreview) {
		return { canToggle: isOwner, showButton: isOwner, preview: isOwner };
	}

	const photoAllowed = !input.isSmartAlbum || lightroomLevelAllows(input.visibility, isLoggedIn, isOwner, input.isAdmin);
	const canToggle = input.canSeeLightroom && photoAllowed;
	return { canToggle, showButton: canToggle && input.hasEdit, preview: false };
}
