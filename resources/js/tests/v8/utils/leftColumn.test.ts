/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { areCommentsShown, closeComments, openComments, openNav, type LeftColumn } from "@/v8/utils/leftColumn";

/** Feature 133, D16: the left column shows the album tree or the comments, never both. */
const closed: LeftColumn = { isNavOpen: false, isCommentsOpen: false, navOpenBeforeComments: false };
const tree: LeftColumn = { isNavOpen: true, isCommentsOpen: false, navOpenBeforeComments: false };

describe("left column", () => {
	it("opening comments replaces an open tree and remembers it", () => {
		expect(openComments(tree)).toEqual({ isNavOpen: false, isCommentsOpen: true, navOpenBeforeComments: true });
	});

	it("closing comments shows the tree again if it was open before", () => {
		expect(closeComments(openComments(tree))).toEqual(tree);
	});

	it("closing comments leaves the column closed if the tree was closed", () => {
		expect(closeComments(openComments(closed))).toEqual(closed);
	});

	it("opening comments twice keeps what was there before the first time", () => {
		expect(closeComments(openComments(openComments(tree)))).toEqual(tree);
	});

	it("opening the tree closes comments without restoring anything later", () => {
		const state = openNav(openComments(closed));
		expect(state).toEqual(tree);
		expect(closeComments(state)).toEqual(tree);
	});

	it("closing comments that are not open changes nothing", () => {
		expect(closeComments(tree)).toEqual(tree);
		expect(closeComments(closed)).toEqual(closed);
	});
});

/** An album whose comments the reader may not read keeps the tree's opener, comments open or not. */
describe("areCommentsShown", () => {
	it("is true only with comments open in an album whose comments the reader may read", () => {
		expect(areCommentsShown(true, { can_read_comments: true })).toBe(true);
		expect(areCommentsShown(true, { can_read_comments: false })).toBe(false);
		expect(areCommentsShown(true, undefined)).toBe(false);
		expect(areCommentsShown(false, { can_read_comments: true })).toBe(false);
	});
});
