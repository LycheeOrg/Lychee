/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import {
	appendComment,
	canSend,
	commentLength,
	MAX_COMMENT_LENGTH,
	prependOlder,
	received,
	removeComments,
	replaceComment,
	showCounter,
	type Comment,
} from "@/v8/utils/comments";

function fields(id: number, content = "c" + id) {
	return {
		id,
		album_id: "a",
		photo_id: null,
		author_name: "Alice",
		is_guest: false,
		is_own: false,
		content,
		created_at: "2026-12-15T10:00:00+00:00",
		edited_at: null,
		can_edit: true,
		can_delete: true,
	};
}

function comment(id: number, content = "c" + id): Comment {
	return { ...fields(id, content), changeable_until: null };
}

/** As the server sends it. */
function wire(id: number, changeable_seconds: number | null): App.Http.Resources.Comment.CommentResource {
	return { ...fields(id), changeable_seconds };
}

/** Feature 133, D2, D5, Q-133-09 A. */
describe("comment helpers", () => {
	// D23, Q-133-15 A: the browser's clock does not count, only the time since the comment arrived.
	it("turns the seconds left into a deadline on this browser's clock when a comment arrives", () => {
		expect(received(wire(1, 600), 1_000_000)).toEqual({ ...comment(1), changeable_until: 1_600_000 });
		expect(received(wire(1, null), 1_000_000)).toEqual(comment(1));
	});

	it("counts characters after trimming, an emoji as one", () => {
		expect(commentLength("  hé 🙂  ")).toBe(4);
	});

	it("sends 1 … 2000 characters", () => {
		expect(canSend("   ", null)).toBe(false);
		expect(canSend("x", null)).toBe(true);
		expect(canSend("é".repeat(MAX_COMMENT_LENGTH), null)).toBe(true);
		expect(canSend("é".repeat(MAX_COMMENT_LENGTH + 1), null)).toBe(false);
	});

	it("needs a guest name of 1 … 50 characters from guests", () => {
		expect(canSend("x", "")).toBe(false);
		expect(canSend("x", "  ")).toBe(false);
		expect(canSend("x", "Eve")).toBe(true);
		expect(canSend("x", "n".repeat(51))).toBe(false);
	});

	it("shows the counter near the limit only", () => {
		expect(showCounter("x".repeat(100))).toBe(false);
		expect(showCounter("x".repeat(1900))).toBe(true);
	});

	it("puts older comments before, new ones after", () => {
		expect(prependOlder([comment(3)], [comment(1), comment(2)]).map((c) => c.id)).toEqual([1, 2, 3]);
		expect(appendComment([comment(1)], comment(2)).map((c) => c.id)).toEqual([1, 2]);
	});

	it("replaces an edited comment in place and drops deleted ones", () => {
		const list = [comment(1), comment(2), comment(3)];
		expect(replaceComment(list, comment(2, "new")).map((c) => c.content)).toEqual(["c1", "new", "c3"]);
		expect(removeComments(list, [1, 3]).map((c) => c.id)).toEqual([2]);
	});
});
