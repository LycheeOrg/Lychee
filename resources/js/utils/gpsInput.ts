/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 131: the GPS row of the v7 and v8 photo edit forms, without any
 * framework or map code (NFR-131-03). The forms keep the three fields as
 * text; these helpers read them, keep the map and the fields in step
 * (FR-131-11, FR-131-12) and build the `PATCH /Photo` fields (FR-131-03).
 */

export type GpsFields = { latitude: string; longitude: string; altitude: string };

export type Position = { latitude: number; longitude: number };

export type ParsedCoordinate = { kind: "empty" } | { kind: "valid"; value: number } | { kind: "invalid" };

export type GpsFieldsState = {
	is_valid: boolean;
	is_latitude_invalid: boolean;
	is_longitude_invalid: boolean;
	is_altitude_invalid: boolean;
};

export type GpsPayload = {
	is_gps_modified?: boolean;
	latitude?: number | null;
	longitude?: number | null;
	altitude?: number | null;
};

// Same limits as `EditPhotoRequest` (altitude: `Extractor::ABSOLUTE_ALTITUDE_BOUNDS`).
const LATITUDE_BOUND = 90;
const LONGITUDE_BOUND = 180;
const ALTITUDE_BOUND = 999999.9999;

// A map pick is precise to about 0.1 m; the server keeps up to 8 decimals of typed values.
const PICKED_DECIMALS = 6;
const STORED_DECIMALS = 8;

// Plain decimals only, with a dot or a comma: no exponent, no leading "+", no bare ".5".
const DECIMAL = /^-?\d+(?:[.,]\d+)?$/;

function parseBounded(text: string, bound: number): ParsedCoordinate {
	const trimmed = text.trim();
	if (trimmed === "") {
		return { kind: "empty" };
	}
	if (!DECIMAL.test(trimmed)) {
		return { kind: "invalid" };
	}
	const value = Number(trimmed.replace(",", "."));
	return Math.abs(value) <= bound ? { kind: "valid", value } : { kind: "invalid" };
}

export function parseLatitude(text: string): ParsedCoordinate {
	return parseBounded(text, LATITUDE_BOUND);
}

export function parseLongitude(text: string): ParsedCoordinate {
	return parseBounded(text, LONGITUDE_BOUND);
}

export function parseAltitude(text: string): ParsedCoordinate {
	return parseBounded(text, ALTITUDE_BOUND);
}

function valueOf(parsed: ParsedCoordinate): number | null {
	return parsed.kind === "valid" ? parsed.value : null;
}

/**
 * The position the fields describe, or null while either coordinate is
 * empty or invalid: the marker then stays where it was (FR-131-12).
 */
export function positionOf(fields: GpsFields): Position | null {
	const latitude = valueOf(parseLatitude(fields.latitude));
	const longitude = valueOf(parseLongitude(fields.longitude));
	return latitude !== null && longitude !== null ? { latitude, longitude } : null;
}

function round(value: number, decimals: number): number {
	const factor = 10 ** decimals;
	return Math.round(value * factor) / factor;
}

// Leaflet reports longitudes beyond ±180 on the repeated copies of the world.
function wrapLongitude(longitude: number): number {
	if (Math.abs(longitude) <= LONGITUDE_BOUND) {
		return longitude;
	}
	return ((((longitude + LONGITUDE_BOUND) % 360) + 360) % 360) - LONGITUDE_BOUND;
}

/**
 * A point clicked or dragged to on the map, as the fields show it (FR-131-11).
 */
export function pickedPosition(latitude: number, longitude: number): Position {
	return { latitude: round(latitude, PICKED_DECIMALS), longitude: round(wrapLongitude(longitude), PICKED_DECIMALS) };
}

/**
 * A saved value as the fields show it: plain decimals, as `String()` would
 * write `1e-7` for values below 0.000001, which the fields reject (FR-131-10).
 * Fixed to the stored precision, then trailing zeros dropped.
 */
export function formatCoordinate(value: number | null): string {
	return value === null ? "" : value.toFixed(STORED_DECIMALS).replace(/\.?0+$/, "");
}

/**
 * The three fields of a photo's current position.
 */
export function gpsFieldsOf(photo: App.Http.Resources.Models.PhotoResource): GpsFields {
	return {
		latitude: formatCoordinate(photo.precomputed.latitude ?? null),
		longitude: formatCoordinate(photo.precomputed.longitude ?? null),
		altitude: formatCoordinate(photo.precomputed.altitude ?? null),
	};
}

/**
 * Gives the open photo the position the server saved, so the details drawer
 * shows it, and its star (FR-131-13), without a reload. The place name is
 * re-decoded later.
 */
export function copySavedPosition(open: App.Http.Resources.Models.PhotoResource, saved: App.Http.Resources.Models.PhotoResource): void {
	open.precomputed.latitude = saved.precomputed.latitude;
	open.precomputed.longitude = saved.precomputed.longitude;
	open.precomputed.altitude = saved.precomputed.altitude;
	open.precomputed.has_location = saved.precomputed.has_location;
	open.precomputed.is_gps_modified = saved.precomputed.is_gps_modified;
	open.preformatted.latitude = saved.preformatted.latitude;
	open.preformatted.longitude = saved.preformatted.longitude;
	open.preformatted.altitude = saved.preformatted.altitude;
	open.preformatted.location = saved.preformatted.location;
}

/**
 * Which fields to mark invalid: a coordinate that does not parse or is out
 * of range, one coordinate without the other, or an altitude without a
 * position. Empty fields everywhere are valid (no position).
 */
export function gpsFieldsState(fields: GpsFields): GpsFieldsState {
	const latitude = parseLatitude(fields.latitude);
	const longitude = parseLongitude(fields.longitude);
	const altitude = parseAltitude(fields.altitude);

	const is_latitude_invalid = latitude.kind === "invalid" || (latitude.kind === "empty" && longitude.kind !== "empty");
	const is_longitude_invalid = longitude.kind === "invalid" || (longitude.kind === "empty" && latitude.kind !== "empty");
	const is_altitude_invalid = altitude.kind === "invalid" || (altitude.kind === "valid" && latitude.kind === "empty" && longitude.kind === "empty");

	return {
		is_valid: !is_latitude_invalid && !is_longitude_invalid && !is_altitude_invalid,
		is_latitude_invalid,
		is_longitude_invalid,
		is_altitude_invalid,
	};
}

/**
 * The GPS fields of `PATCH /Photo`: nothing while the row is hidden (the
 * position stays untouched), a reset while "modify" is unticked, the values
 * otherwise. Null when the values are invalid: the form must not save.
 */
export function buildGpsPayload(options: { is_shown: boolean; is_modified: boolean; fields: GpsFields }): GpsPayload | null {
	if (!options.is_shown) {
		return {};
	}
	if (!options.is_modified) {
		return { is_gps_modified: false };
	}
	if (!gpsFieldsState(options.fields).is_valid) {
		return null;
	}
	return {
		is_gps_modified: true,
		latitude: valueOf(parseLatitude(options.fields.latitude)),
		longitude: valueOf(parseLongitude(options.fields.longitude)),
		altitude: valueOf(parseAltitude(options.fields.altitude)),
	};
}
