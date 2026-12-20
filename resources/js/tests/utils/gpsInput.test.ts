/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import {
	buildGpsPayload,
	formatCoordinate,
	gpsFieldsState,
	parseAltitude,
	parseLatitude,
	parseLongitude,
	pickedPosition,
	positionOf,
	type GpsFields,
} from "@/utils/gpsInput";

function fields(latitude: string, longitude: string, altitude = ""): GpsFields {
	return { latitude, longitude, altitude };
}

describe("parseLatitude / parseLongitude / parseAltitude", () => {
	it("reads decimal text", () => {
		expect(parseLatitude("46.898392")).toEqual({ kind: "valid", value: 46.898392 });
		expect(parseLongitude(" -102.5 ")).toEqual({ kind: "valid", value: -102.5 });
		expect(parseAltitude("1633")).toEqual({ kind: "valid", value: 1633 });
	});

	it("accepts a decimal comma", () => {
		expect(parseLatitude("46,5")).toEqual({ kind: "valid", value: 46.5 });
	});

	it("treats blank text as empty", () => {
		expect(parseLatitude("")).toEqual({ kind: "empty" });
		expect(parseLongitude("   ")).toEqual({ kind: "empty" });
	});

	it("rejects text that is not a number", () => {
		expect(parseLatitude("north")).toEqual({ kind: "invalid" });
		expect(parseLatitude("46.5.1")).toEqual({ kind: "invalid" });
		expect(parseLatitude("46,5,1")).toEqual({ kind: "invalid" });
		expect(parseLatitude("12abc")).toEqual({ kind: "invalid" });
		expect(parseLatitude("1e3")).toEqual({ kind: "invalid" });
		expect(parseLatitude("-")).toEqual({ kind: "invalid" });
	});

	it("accepts the limits and rejects values beyond them", () => {
		expect(parseLatitude("90")).toEqual({ kind: "valid", value: 90 });
		expect(parseLatitude("-90")).toEqual({ kind: "valid", value: -90 });
		expect(parseLatitude("90.0001")).toEqual({ kind: "invalid" });
		expect(parseLongitude("-180")).toEqual({ kind: "valid", value: -180 });
		expect(parseLongitude("180.5")).toEqual({ kind: "invalid" });
		expect(parseAltitude("-999999.9999")).toEqual({ kind: "valid", value: -999999.9999 });
		expect(parseAltitude("1000000")).toEqual({ kind: "invalid" });
	});
});

describe("positionOf", () => {
	it("is the position when both coordinates are valid (FR-131-12)", () => {
		expect(positionOf(fields("46.5", "102.5"))).toEqual({ latitude: 46.5, longitude: 102.5 });
	});

	it("is null while either coordinate is empty or invalid", () => {
		expect(positionOf(fields("46.5", ""))).toBeNull();
		expect(positionOf(fields("", "102.5"))).toBeNull();
		expect(positionOf(fields("95", "102.5"))).toBeNull();
		expect(positionOf(fields("46.", "x"))).toBeNull();
	});
});

describe("pickedPosition", () => {
	it("rounds a map pick to 6 decimals (FR-131-11)", () => {
		expect(pickedPosition(46.123456789, 102.987654321)).toEqual({ latitude: 46.123457, longitude: 102.987654 });
	});

	it("wraps a longitude picked on a repeated world copy", () => {
		expect(pickedPosition(10, 190)).toEqual({ latitude: 10, longitude: -170 });
		expect(pickedPosition(10, -200)).toEqual({ latitude: 10, longitude: 160 });
		expect(pickedPosition(10, 180)).toEqual({ latitude: 10, longitude: 180 });
	});
});

describe("formatCoordinate", () => {
	it("writes numbers as plain decimals and null as empty", () => {
		expect(formatCoordinate(51.81738)).toBe("51.81738");
		expect(formatCoordinate(0)).toBe("0");
		expect(formatCoordinate(null)).toBe("");
	});

	it("never writes exponent notation, so a saved value passes the field check (PR #5116 review)", () => {
		expect(formatCoordinate(0.0000001)).toBe("0.0000001");
		expect(formatCoordinate(-0.00000012)).toBe("-0.00000012");
		expect(formatCoordinate(102.76863098)).toBe("102.76863098");
		expect(formatCoordinate(1633)).toBe("1633");
		expect(formatCoordinate(-999999.9999)).toBe("-999999.9999");
		expect(parseLatitude(formatCoordinate(0.0000001))).toEqual({ kind: "valid", value: 0.0000001 });
	});
});

describe("gpsFieldsState", () => {
	it("is valid with a full position, with a position without altitude, and with nothing", () => {
		expect(gpsFieldsState(fields("46.5", "102.5", "1633")).is_valid).toBe(true);
		expect(gpsFieldsState(fields("46.5", "102.5")).is_valid).toBe(true);
		expect(gpsFieldsState(fields("", "")).is_valid).toBe(true);
	});

	it("marks only the offending field", () => {
		expect(gpsFieldsState(fields("95", "102.5"))).toEqual({
			is_valid: false,
			is_latitude_invalid: true,
			is_longitude_invalid: false,
			is_altitude_invalid: false,
		});
		expect(gpsFieldsState(fields("46.5", "abc"))).toEqual({
			is_valid: false,
			is_latitude_invalid: false,
			is_longitude_invalid: true,
			is_altitude_invalid: false,
		});
		expect(gpsFieldsState(fields("46.5", "102.5", "high"))).toEqual({
			is_valid: false,
			is_latitude_invalid: false,
			is_longitude_invalid: false,
			is_altitude_invalid: true,
		});
	});

	it("requires both coordinates together", () => {
		expect(gpsFieldsState(fields("46.5", ""))).toEqual({
			is_valid: false,
			is_latitude_invalid: false,
			is_longitude_invalid: true,
			is_altitude_invalid: false,
		});
		expect(gpsFieldsState(fields("", "102.5"))).toEqual({
			is_valid: false,
			is_latitude_invalid: true,
			is_longitude_invalid: false,
			is_altitude_invalid: false,
		});
	});

	it("rejects an altitude without a position", () => {
		expect(gpsFieldsState(fields("", "", "12"))).toEqual({
			is_valid: false,
			is_latitude_invalid: false,
			is_longitude_invalid: false,
			is_altitude_invalid: true,
		});
	});
});

describe("buildGpsPayload", () => {
	it("sends nothing when the GPS row is hidden (FR-131-09)", () => {
		expect(buildGpsPayload({ is_shown: false, is_modified: true, fields: fields("95", "x") })).toEqual({});
	});

	it("resets to the file position when not modified, whatever the fields hold", () => {
		expect(buildGpsPayload({ is_shown: true, is_modified: false, fields: fields("95", "x") })).toEqual({ is_gps_modified: false });
	});

	it("sends the position when modified", () => {
		expect(buildGpsPayload({ is_shown: true, is_modified: true, fields: fields("46.5", "102.5", "1633") })).toEqual({
			is_gps_modified: true,
			latitude: 46.5,
			longitude: 102.5,
			altitude: 1633,
		});
		expect(buildGpsPayload({ is_shown: true, is_modified: true, fields: fields("46.5", "102.5") })).toEqual({
			is_gps_modified: true,
			latitude: 46.5,
			longitude: 102.5,
			altitude: null,
		});
	});

	it("sends a removal when modified with empty fields", () => {
		expect(buildGpsPayload({ is_shown: true, is_modified: true, fields: fields("", "") })).toEqual({
			is_gps_modified: true,
			latitude: null,
			longitude: null,
			altitude: null,
		});
	});

	it("is null when modified with invalid fields, so the form does not save", () => {
		expect(buildGpsPayload({ is_shown: true, is_modified: true, fields: fields("95", "102.5") })).toBeNull();
		expect(buildGpsPayload({ is_shown: true, is_modified: true, fields: fields("46.5", "") })).toBeNull();
	});
});
