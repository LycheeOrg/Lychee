/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 131, FR-131-13 (UI-131-01): turns a Lightroom edit into the groups
 * of the v8 drawer, in Lightroom's panel order. Only the values the edit
 * has are listed: null, zero, false and empty values are left out, and a
 * group without value is left out too.
 */

type Edit = App.Http.Resources.Lightroom.LightroomEditResource;
type Translate = (key: string) => string;

export type LightroomRow = { label: string; value: string };
export type CurvePoint = { input: number; output: number };
export type LightroomCurves = Partial<Record<"master" | "red" | "green" | "blue", CurvePoint[]>>;
export type LightroomGroup = { key: string; rows: LightroomRow[]; curves?: LightroomCurves };

type Format = "text" | "kelvin" | "signed" | "ev" | "decimal" | "degrees" | "bool" | "hsl";
/** A field: its path in the edit (`group.field` for nested values) and how it is shown. */
type Field = [path: string, format: Format];

const MINUS = "−";
const FIELD_KEY = "gallery.lightroom.fields.";
const COLOURS = ["red", "orange", "yellow", "green", "aqua", "blue", "purple", "magenta"];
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

const GROUPS: { key: string; fields: Field[] }[] = [
	{
		key: "basic",
		fields: [
			["white_balance", "text"],
			["temperature", "kelvin"],
			["tint", "signed"],
			["incremental_temperature", "signed"],
			["incremental_tint", "signed"],
			["exposure", "ev"],
			["contrast", "signed"],
			["highlights", "signed"],
			["shadows", "signed"],
			["whites", "signed"],
			["blacks", "signed"],
			["texture", "signed"],
			["clarity", "signed"],
			["dehaze", "signed"],
			["vibrance", "signed"],
			["saturation", "signed"],
		],
	},
	{
		key: "tone_curve",
		fields: [
			["tone_curve_name", "text"],
			["parametric_curve.highlights", "signed"],
			["parametric_curve.lights", "signed"],
			["parametric_curve.darks", "signed"],
			["parametric_curve.shadows", "signed"],
			["parametric_curve.shadow_split", "decimal"],
			["parametric_curve.midtone_split", "decimal"],
			["parametric_curve.highlight_split", "decimal"],
		],
	},
	{
		key: "colour",
		fields: [...COLOURS.map((c): Field => [`hsl.${c}`, "hsl"]), ...COLOURS.map((c): Field => [`gray_mixer.${c}`, "signed"])],
	},
	{
		key: "colour_grading",
		fields: ["shadow", "midtone", "highlight", "global"]
			.flatMap((range): Field[] => [
				[`color_grading.${range}_hue`, "degrees"],
				[`color_grading.${range}_saturation`, "signed"],
				[`color_grading.${range}_luminance`, "signed"],
			])
			.concat([
				["color_grading.blending", "decimal"],
				["color_grading.balance", "signed"],
			]),
	},
	{
		key: "detail",
		fields: [
			["sharpening.amount", "decimal"],
			["sharpening.radius", "decimal"],
			["sharpening.detail", "decimal"],
			["sharpening.masking", "decimal"],
			["noise_reduction.luminance", "decimal"],
			["noise_reduction.luminance_detail", "decimal"],
			["noise_reduction.luminance_contrast", "decimal"],
			["noise_reduction.color", "decimal"],
			["noise_reduction.color_detail", "decimal"],
			["noise_reduction.color_smoothness", "decimal"],
		],
	},
	{
		key: "optics",
		fields: [
			["lens_corrections.profile_enabled", "bool"],
			["lens_corrections.profile_name", "text"],
			["lens_corrections.remove_chromatic_aberration", "bool"],
			["lens_corrections.distortion", "signed"],
			["lens_corrections.vignetting", "signed"],
			["lens_corrections.defringe_purple_amount", "decimal"],
			["lens_corrections.defringe_green_amount", "decimal"],
		],
	},
	{
		key: "geometry",
		fields: [
			["transform.upright", "decimal"],
			["transform.vertical", "signed"],
			["transform.horizontal", "signed"],
			["transform.rotate", "signed"],
			["transform.aspect", "signed"],
			["transform.scale", "decimal"],
			["transform.offset_x", "signed"],
			["transform.offset_y", "signed"],
			["crop.angle", "signed"],
		],
	},
	{
		key: "effects",
		fields: [
			["vignette.amount", "signed"],
			["vignette.midpoint", "decimal"],
			["vignette.feather", "decimal"],
			["vignette.roundness", "signed"],
			["vignette.highlight_contrast", "decimal"],
			["grain.amount", "decimal"],
			["grain.size", "decimal"],
			["grain.frequency", "decimal"],
		],
	},
	{
		key: "calibration",
		fields: [
			["calibration.shadow_tint", "signed"],
			["calibration.red_hue", "signed"],
			["calibration.red_saturation", "signed"],
			["calibration.green_hue", "signed"],
			["calibration.green_saturation", "signed"],
			["calibration.blue_hue", "signed"],
			["calibration.blue_saturation", "signed"],
		],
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

function signed(value: number, decimals = 2): string {
	return (value < 0 ? MINUS : "+") + number(value, decimals);
}

/** The value of a field as shown, or `null` when it is left out. */
function format(value: unknown, kind: Format, t: Translate): string | null {
	if (value === null || value === undefined || value === "" || value === false || value === 0) {
		return null;
	}
	if (kind === "hsl") {
		return hsl(value as Record<string, number | null>);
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
			return signed(value);
		case "degrees":
			return `${number(value, 0)}°`;
		default:
			return (value < 0 ? MINUS : "") + number(value, 2);
	}
}

/** One HSL colour, its non-zero parts: `H +10 · S −21`. */
function hsl(adjustment: Record<string, number | null>): string | null {
	const parts = [
		["H", adjustment.hue],
		["S", adjustment.saturation],
		["L", adjustment.luminance],
	]
		.filter((part): part is [string, number] => typeof part[1] === "number" && part[1] !== 0)
		.map(([letter, value]) => `${letter} ${signed(value)}`);

	return parts.length === 0 ? null : parts.join(" · ");
}

function fieldRows(edit: Edit, fields: Field[], t: Translate): LightroomRow[] {
	return fields.flatMap(([path, kind]) => {
		const value = format(at(edit, path), kind, t);
		return value === null ? [] : [{ label: t(FIELD_KEY + path.replace(".", "_")), value }];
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
			(field) => `${t(FIELD_KEY + field)} ${signed(correction[field] as number)}`,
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

export function lightroomGroups(edit: Edit, t: Translate = (key) => key): LightroomGroup[] {
	const groups: LightroomGroup[] = GROUPS.map((group) => ({ key: group.key, rows: fieldRows(edit, group.fields, t) }));

	const toneCurve = groups.find((group) => group.key === "tone_curve");
	if (toneCurve !== undefined) {
		toneCurve.curves = curves(edit);
	}
	const crop = edit.crop as Record<string, number> | null;
	if (crop !== null) {
		groups
			.find((group) => group.key === "geometry")
			?.rows.push({
				label: t(FIELD_KEY + "crop"),
				value: ["left", "top", "right", "bottom"].map((side) => (crop[side] ?? 0).toFixed(2)).join(" · "),
			});
	}
	groups.push({ key: "masks", rows: maskRows(edit, t) });

	return groups.filter((group) => group.rows.length > 0 || group.curves !== undefined);
}

export type LightroomControlsInput = {
	/** `rights.can_see_lightroom` of the open album */
	canSeeLightroom: boolean;
	/** The open album is a smart album (no owner): the photo owner is checked (Q-131-05 A). */
	isSmartAlbum: boolean;
	photoOwnerId: number | null | undefined;
	userId: number | null | undefined;
	/** `photo.has_lightroom_edit`, from the details tier */
	hasEdit: boolean;
};

/**
 * Whether `d` may toggle the drawer, and whether the dock shows its button
 * (Q-131-09 A + B): the key whenever the user may see edits, the button
 * only on photos that have one.
 */
export function lightroomControls(input: LightroomControlsInput): { canToggle: boolean; showButton: boolean } {
	const ownerOk = !input.isSmartAlbum || (input.userId !== null && input.userId !== undefined && input.photoOwnerId === input.userId);
	const canToggle = input.canSeeLightroom && ownerOk;

	return { canToggle, showButton: canToggle && input.hasEdit };
}
