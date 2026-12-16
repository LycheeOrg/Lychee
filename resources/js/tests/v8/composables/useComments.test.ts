/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises } from "@vue/test-utils";
import { reactive } from "vue";
import CommentService from "@/services/comment-service";
import { useComments, type CommentScopeState } from "@/v8/composables/comments/useComments";

vi.mock("@/services/comment-service", () => ({
	default: { list: vi.fn(), store: vi.fn(), update: vi.fn(), delete: vi.fn(), moderationList: vi.fn() },
}));

function comment(id: number, photo_id: string | null = null): App.Http.Resources.Comment.CommentResource {
	return {
		id,
		album_id: "album",
		photo_id,
		author_name: "Alice",
		is_guest: false,
		content: "c" + id,
		created_at: "2026-12-15T10:00:00+00:00",
		edited_at: null,
		can_edit: true,
		can_delete: true,
	};
}

function page(ids: number[], next_cursor: number | null = null) {
	return Promise.resolve({ data: { comments: ids.map((id) => comment(id)), next_cursor } });
}

/** Feature 133, FR-133-07, FR-133-09, D5, D17. */
describe("useComments", () => {
	let scope: CommentScopeState;

	beforeEach(() => {
		vi.mocked(CommentService.list).mockReset();
		vi.mocked(CommentService.store).mockReset();
		vi.mocked(CommentService.update).mockReset();
		vi.mocked(CommentService.delete).mockReset();
		scope = reactive({ albumId: "album", photoId: undefined, hasPhoto: false, active: true });
	});

	it("loads the album's comments, then the older page through the cursor", async () => {
		vi.mocked(CommentService.list)
			.mockReturnValueOnce(page([3, 4], 3) as never)
			.mockReturnValueOnce(page([1, 2]) as never);
		const c = useComments(() => scope);
		await flushPromises();
		expect(CommentService.list).toHaveBeenCalledWith("album", { photo_id: undefined, has_photo: false });
		expect(c.comments.value.map((x) => x.id)).toEqual([3, 4]);
		expect(c.nextCursor.value).toBe(3);

		await c.loadOlder();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, has_photo: false, cursor: 3 });
		expect(c.comments.value.map((x) => x.id)).toEqual([1, 2, 3, 4]);
		expect(c.nextCursor.value).toBeNull();
	});

	it("follows the open photo (R7) and the photo toggle (D17)", async () => {
		vi.mocked(CommentService.list).mockImplementation(() => page([1]) as never);
		useComments(() => scope);
		await flushPromises();

		scope.photoId = "p1";
		await flushPromises();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: "p1", has_photo: false });

		scope.photoId = undefined;
		scope.hasPhoto = true;
		await flushPromises();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, has_photo: true });
	});

	it("ignores the reply for a photo the user has left", async () => {
		let resolveFirst: (v: unknown) => void = () => {};
		vi.mocked(CommentService.list)
			.mockReturnValueOnce(new Promise((r) => (resolveFirst = r)) as never)
			.mockReturnValueOnce(page([9]) as never);
		scope.photoId = "p1";
		const c = useComments(() => scope);
		scope.photoId = "p2";
		await flushPromises();
		resolveFirst({ data: { comments: [comment(1)], next_cursor: null } });
		await flushPromises();
		expect(c.comments.value.map((x) => x.id)).toEqual([9]);
	});

	it("loads nothing while inactive", async () => {
		scope.active = false;
		useComments(() => scope);
		await flushPromises();
		expect(CommentService.list).not.toHaveBeenCalled();
	});

	it("appends a sent comment with the photo of the view or of the reply", async () => {
		vi.mocked(CommentService.list).mockReturnValue(page([1]) as never);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(2, "p1") }) as never);
		const c = useComments(() => scope);
		await flushPromises();

		expect(await c.send("hello", null, "p1")).toBe(true);
		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "hello", photo_id: "p1" });
		expect(c.comments.value.map((x) => x.id)).toEqual([1, 2]);
	});

	it("sends the guest name for guests", async () => {
		vi.mocked(CommentService.list).mockReturnValue(page([]) as never);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(2) }) as never);
		const c = useComments(() => scope);
		await flushPromises();

		await c.send("hello", "Eve", null);
		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "hello", photo_id: null, guest_name: "Eve" });
	});

	it("reports a failed send and keeps the list", async () => {
		vi.mocked(CommentService.list).mockReturnValue(page([1]) as never);
		vi.mocked(CommentService.store).mockReturnValue(Promise.reject(new Error("no")) as never);
		const c = useComments(() => scope);
		await flushPromises();

		expect(await c.send("hello", null, null)).toBe(false);
		expect(c.comments.value.map((x) => x.id)).toEqual([1]);
	});

	it("replaces an edited comment and drops deleted ones", async () => {
		vi.mocked(CommentService.list).mockReturnValue(page([1, 2]) as never);
		vi.mocked(CommentService.update).mockReturnValue(Promise.resolve({ data: { ...comment(1), content: "new" } }) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const c = useComments(() => scope);
		await flushPromises();

		expect(await c.edit(1, "new")).toBe(true);
		expect(c.comments.value[0].content).toBe("new");
		expect(await c.remove([2])).toBe(true);
		expect(CommentService.delete).toHaveBeenCalledWith([2]);
		expect(c.comments.value.map((x) => x.id)).toEqual([1]);
	});
});
