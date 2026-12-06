/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { magicLinkAlbumId, shouldOfferMagicLink, withoutMagicLinkStatus } from "@/v8/utils/magicLink";

// Feature 130, FR-130-03, FR-130-11, S-130-21.
describe("shouldOfferMagicLink", () => {
	it("offers the button for an address while the feature is active", () => {
		expect(shouldOfferMagicLink(true, "alice@example.com")).toBe(true);
	});

	it("needs an @ in the field", () => {
		expect(shouldOfferMagicLink(true, "alice")).toBe(false);
		expect(shouldOfferMagicLink(true, "")).toBe(false);
	});

	it("never offers it while the feature is inactive", () => {
		expect(shouldOfferMagicLink(false, "alice@example.com")).toBe(false);
	});
});

describe("magicLinkAlbumId", () => {
	it("sends the album of an album page", () => {
		expect(magicLinkAlbumId("album", "abcdefghijklmnopqrstuvwx")).toBe("abcdefghijklmnopqrstuvwx");
		expect(magicLinkAlbumId("flow-album", "my-slug")).toBe("my-slug");
	});

	it("sends nothing elsewhere", () => {
		expect(magicLinkAlbumId("gallery", undefined)).toBeNull();
		expect(magicLinkAlbumId("search", "abcdefghijklmnopqrstuvwx")).toBeNull();
		expect(magicLinkAlbumId(undefined, undefined)).toBeNull();
	});

	it("sends nothing without a single album id", () => {
		expect(magicLinkAlbumId("album", undefined)).toBeNull();
		expect(magicLinkAlbumId("album", "")).toBeNull();
		expect(magicLinkAlbumId("album", ["a", "b"])).toBeNull();
	});
});

describe("withoutMagicLinkStatus", () => {
	it("drops the status and keeps the rest", () => {
		expect(withoutMagicLinkStatus({ magic_link_status: "invalid", foo: "bar" })).toEqual({ foo: "bar" });
	});

	it("leaves a query without status alone", () => {
		expect(withoutMagicLinkStatus({ foo: "bar" })).toEqual({ foo: "bar" });
	});
});
