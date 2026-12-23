/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import {
	c2paActionKey,
	c2paIsShown,
	c2paLevelAllows,
	c2paNotices,
	c2paSourceKey,
	c2paStateKey,
	c2paTone,
	type C2paVisibilityInput,
} from "@/v8/utils/c2pa";

/** Feature 138 (S-138-20): what the v8 photo view shows of a photo's Content Credentials. */

type Verdict = App.Http.Resources.C2pa.C2paResource;

function verdict(overrides: Partial<Verdict> = {}): Verdict {
	return {
		state: "trusted",
		trust_list: "official",
		is_upload_check: true,
		is_file_modified: false,
		checked_at: "2026-12-22T10:00:00+00:00",
		signer: "Example Camera Co.",
		issuer: "Example CA",
		signed_at: null,
		generator: "Example X1 2.0",
		source_type: "digitalCapture",
		is_ai_generated: false,
		actions: ["c2pa.created"],
		ingredients_count: 0,
		failure_codes: [],
		...overrides,
	};
}

function visibility(overrides: Partial<C2paVisibilityInput> = {}): C2paVisibilityInput {
	return {
		canSeeC2pa: true,
		isOwnerlessAlbum: false,
		visibility: "owner",
		isAdmin: false,
		photoOwnerId: 7,
		albumOwnerId: 7,
		userId: 7,
		hasC2pa: true,
		...overrides,
	};
}

describe("c2paLevelAllows", () => {
	// Mirrors `App\Enum\C2paAccess::allows()` (FR-138-09).
	it.each([
		["guest", false, false, false, true],
		["authenticated", false, false, false, false],
		["authenticated", true, false, false, true],
		["owner", true, false, false, false],
		["owner", true, true, false, true],
		["owner", true, false, true, true],
		["admin", true, true, false, false],
		["admin", true, false, true, true],
	] as const)("level %s, logged in %s, owner %s, admin %s", (level, isLoggedIn, isOwner, isAdmin, expected) => {
		expect(c2paLevelAllows(level, isLoggedIn, isOwner, isAdmin)).toBe(expected);
	});
});

describe("c2paIsShown", () => {
	it("needs the album right and a photo that carries credentials", () => {
		expect(c2paIsShown(visibility())).toBe(true);
		expect(c2paIsShown(visibility({ canSeeC2pa: false }))).toBe(false);
		expect(c2paIsShown(visibility({ hasC2pa: false }))).toBe(false);
	});

	it("trusts the album right in an album that has an owner", () => {
		// The server already applied the level to the album.
		expect(c2paIsShown(visibility({ photoOwnerId: 9, albumOwnerId: 9 }))).toBe(true);
	});

	it("applies the level to each photo of an album without owner", () => {
		const smart = { isOwnerlessAlbum: true, albumOwnerId: undefined };
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 7 }))).toBe(true);
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 9 }))).toBe(false);
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 9, isAdmin: true }))).toBe(true);
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 9, visibility: "authenticated" }))).toBe(true);
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 9, visibility: "guest", userId: undefined }))).toBe(true);
		expect(c2paIsShown(visibility({ ...smart, photoOwnerId: 9, visibility: "authenticated", userId: undefined }))).toBe(false);
	});

	it("never takes a guest for the owner of a photo without owner", () => {
		expect(c2paIsShown(visibility({ isOwnerlessAlbum: true, photoOwnerId: undefined, albumOwnerId: undefined, userId: undefined }))).toBe(false);
	});
});

describe("c2paStateKey and c2paTone", () => {
	it.each([
		[verdict(), "trusted", "trusted"],
		[verdict({ trust_list: "legacy" }), "trusted_legacy", "legacy"],
		[verdict({ state: "valid", trust_list: null }), "valid", "valid"],
		[verdict({ state: "invalid", trust_list: null }), "invalid", "invalid"],
		[verdict({ state: "none", trust_list: null }), "none", "neutral"],
		[verdict({ state: "remote", trust_list: null }), "remote", "neutral"],
	] as const)("%#", (v, key, tone) => {
		expect(c2paStateKey(v)).toBe(key);
		expect(c2paTone(v)).toBe(tone);
	});

	it("is neutral while nothing is known", () => {
		expect(c2paTone(null)).toBe("neutral");
		expect(c2paTone(undefined)).toBe("neutral");
	});
});

describe("c2paNotices", () => {
	// FR-138-15: the panel is truthful about what was checked.
	it("says nothing about an untouched upload", () => {
		expect(c2paNotices(verdict())).toEqual([]);
	});

	it("tells when Lychee rewrote a file whose credentials held", () => {
		expect(c2paNotices(verdict({ is_file_modified: true }))).toEqual(["modified"]);
		expect(c2paNotices(verdict({ state: "valid", trust_list: null, is_file_modified: true }))).toEqual(["modified"]);
	});

	it("tells when the stored file was checked, not the upload", () => {
		expect(c2paNotices(verdict({ is_upload_check: false }))).toEqual(["stored_check"]);
	});

	it("does not blame the uploader for a stored file that no longer matches", () => {
		expect(c2paNotices(verdict({ state: "invalid", trust_list: null, is_upload_check: false, is_file_modified: true }))).toEqual([
			"stored_check",
			"stored_invalid",
		]);
	});

	it("leaves an invalid upload as it is", () => {
		expect(c2paNotices(verdict({ state: "invalid", trust_list: null }))).toEqual([]);
	});
});

describe("c2paActionKey and c2paSourceKey", () => {
	it("names the actions Lychee knows", () => {
		expect(c2paActionKey("c2pa.created")).toBe("gallery.c2pa.actions.created");
		expect(c2paActionKey("c2pa.color_adjustments")).toBe("gallery.c2pa.actions.color_adjustments");
	});

	it("leaves the others as their label", () => {
		expect(c2paActionKey("com.example.sharpened")).toBeNull();
		expect(c2paActionKey("c2pa.something_new")).toBeNull();
		expect(c2paActionKey("c2pa.constructor")).toBeNull();
	});

	it("names the source types Lychee knows", () => {
		expect(c2paSourceKey("digitalCapture")).toBe("gallery.c2pa.sources.digitalCapture");
		expect(c2paSourceKey("trainedAlgorithmicMedia")).toBe("gallery.c2pa.sources.trainedAlgorithmicMedia");
		expect(c2paSourceKey("somethingElse")).toBeNull();
		expect(c2paSourceKey("toString")).toBeNull();
		expect(c2paSourceKey(null)).toBeNull();
	});
});
