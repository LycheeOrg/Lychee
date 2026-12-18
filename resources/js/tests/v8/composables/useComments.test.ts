/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises } from "@vue/test-utils";
import { effectScope, reactive } from "vue";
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
		is_own: false,
		content: "c" + id,
		created_at: "2026-12-15T10:00:00+00:00",
		edited_at: null,
		can_edit: true,
		can_delete: true,
		changeable_seconds: null,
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
		scope = reactive({ albumId: "album", photoId: undefined, withoutPhoto: false, active: true });
	});

	it("loads the album's comments, then the older page through the cursor", async () => {
		vi.mocked(CommentService.list)
			.mockReturnValueOnce(page([3, 4], 3) as never)
			.mockReturnValueOnce(page([1, 2]) as never);
		const c = useComments(() => scope);
		await flushPromises();
		expect(CommentService.list).toHaveBeenCalledWith("album", { photo_id: undefined, without_photo: false });
		expect(c.comments.value.map((x) => x.id)).toEqual([3, 4]);
		expect(c.nextCursor.value).toBe(3);

		await c.loadOlder();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, without_photo: false, cursor: 3 });
		expect(c.comments.value.map((x) => x.id)).toEqual([1, 2, 3, 4]);
		expect(c.nextCursor.value).toBeNull();
	});

	it("follows the open photo (R7) and the without-photo toggle (D17)", async () => {
		vi.mocked(CommentService.list).mockImplementation(() => page([1]) as never);
		useComments(() => scope);
		await flushPromises();

		scope.photoId = "p1";
		await flushPromises();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: "p1", without_photo: false });

		scope.photoId = undefined;
		scope.withoutPhoto = true;
		await flushPromises();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, without_photo: true });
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
		vi.mocked(CommentService.store).mockRejectedValue(new Error("no"));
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

	it("keeps a comment sent from a photo out of the next photo's list", async () => {
		let stored: (v: unknown) => void = () => {};
		vi.mocked(CommentService.list).mockImplementation(() => page([9]) as never);
		vi.mocked(CommentService.store).mockReturnValueOnce(new Promise((r) => (stored = r)) as never);
		scope.photoId = "p1";
		const run = effectScope();
		const c = run.run(() => useComments(() => scope))!;
		await flushPromises();

		const sent = c.send("about p1", null, "p1");
		scope.photoId = "p2";
		await flushPromises();
		stored({ data: comment(2, "p1") });

		expect(await sent).toBe(true);
		expect(c.comments.value.map((x) => x.id)).toEqual([9]);
		run.stop();
	});

	it("asks for an older page once while it is on its way", async () => {
		let older: (v: unknown) => void = () => {};
		vi.mocked(CommentService.list)
			.mockReturnValueOnce(page([3, 4], 3) as never)
			.mockReturnValueOnce(new Promise((r) => (older = r)) as never);
		const run = effectScope();
		const c = run.run(() => useComments(() => scope))!;
		await flushPromises();

		const first = c.loadOlder();
		const second = c.loadOlder();
		expect(c.loadingOlder.value).toBe(true);
		older({ data: { comments: [comment(1), comment(2)], next_cursor: null } });
		await Promise.all([first, second]);

		expect(CommentService.list).toHaveBeenCalledTimes(2);
		expect(c.comments.value.map((x) => x.id)).toEqual([1, 2, 3, 4]);
		expect(c.loadingOlder.value).toBe(false);
		run.stop();
	});

	/** D21: a page read before another panel's write must not bring the old state back. */
	it("keeps the changes shared while a page is on its way", async () => {
		let first: (v: unknown) => void = () => {};
		let older: (v: unknown) => void = () => {};
		const run = effectScope();
		vi.mocked(CommentService.list).mockReturnValueOnce(page([5, 6]) as never);
		const writer = run.run(() => useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: false, active: true })))!;
		await flushPromises();
		vi.mocked(CommentService.list)
			.mockReturnValueOnce(new Promise((r) => (first = r)) as never)
			.mockReturnValueOnce(new Promise((r) => (older = r)) as never);
		const reader = run.run(() => useComments(() => scope))!;

		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		vi.mocked(CommentService.update).mockReturnValueOnce(Promise.resolve({ data: { ...comment(5), content: "new" } }) as never);
		await writer.remove([6]);
		await writer.edit(5, "new");
		first({ data: { comments: [comment(5), comment(6)], next_cursor: 5 } });
		await flushPromises();
		expect(reader.comments.value.map((x) => x.id)).toEqual([5]);
		expect(reader.comments.value[0].content).toBe("new");

		const loading = reader.loadOlder();
		await writer.remove([4]);
		older({ data: { comments: [comment(3), comment(4)], next_cursor: null } });
		await loading;
		expect(reader.comments.value.map((x) => x.id)).toEqual([3, 5]);
		run.stop();
	});

	/** D21, D23, Q-133-15 A: a write replayed over a late page keeps the deadline it got on arrival. */
	it("keeps the deadline a write got on arrival when a late page replays it", async () => {
		vi.useFakeTimers({ toFake: ["Date"], now: new Date("2026-12-15T10:00:00Z") });
		let late: (v: unknown) => void = () => {};
		const run = effectScope();
		vi.mocked(CommentService.list).mockReturnValueOnce(page([]) as never);
		const writer = run.run(() => useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: false, active: true })))!;
		await flushPromises();
		vi.mocked(CommentService.list).mockReturnValueOnce(new Promise((r) => (late = r)) as never);
		const reader = run.run(() => useComments(() => scope))!;

		vi.mocked(CommentService.store).mockReturnValueOnce(Promise.resolve({ data: { ...comment(7), changeable_seconds: 600 } }) as never);
		await writer.send("hello", null, null);
		vi.setSystemTime(new Date("2026-12-15T10:05:00Z"));
		late({ data: { comments: [], next_cursor: null } });
		await flushPromises();

		const end = Date.parse("2026-12-15T10:10:00Z");
		expect(writer.comments.value[0].changeable_until).toBe(end);
		expect(reader.comments.value.map((x) => x.changeable_until)).toEqual([end]);
		run.stop();
		vi.useRealTimers();
	});

	/** D21, S-133-32: the album column stays mounted under the photo view. */
	describe("shares writes between the panels of one album", () => {
		function panels() {
			const ids = (c: ReturnType<typeof useComments>) => c.comments.value.map((x) => x.id);
			const run = effectScope();
			const made = run.run(() => ({
				album: useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: false, active: true })),
				albumOnly: useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: true, active: true })),
				photo1: useComments(() => ({ albumId: "album", photoId: "p1", withoutPhoto: false, active: true })),
				photo2: useComments(() => ({ albumId: "album", photoId: "p2", withoutPhoto: false, active: true })),
				hidden: useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: false, active: false })),
				other: useComments(() => ({ albumId: "other", photoId: undefined, withoutPhoto: false, active: true })),
			}))!;
			return { ...made, ids, run };
		}

		beforeEach(() => {
			vi.mocked(CommentService.list).mockImplementation(() => page([]) as never);
		});

		it("adds a sent comment to every panel whose scope lists it", async () => {
			const p = panels();
			await flushPromises();

			vi.mocked(CommentService.store).mockReturnValueOnce(Promise.resolve({ data: comment(2, "p1") }) as never);
			await p.photo1.send("about p1", null, "p1");
			expect(p.ids(p.album)).toEqual([2]);
			expect(p.ids(p.albumOnly)).toEqual([]);
			expect(p.ids(p.photo1)).toEqual([2]);
			expect(p.ids(p.photo2)).toEqual([]);
			expect(p.ids(p.hidden)).toEqual([]);
			expect(p.ids(p.other)).toEqual([]);

			vi.mocked(CommentService.store).mockReturnValueOnce(Promise.resolve({ data: comment(3) }) as never);
			await p.album.send("about the album", null, null);
			expect(p.ids(p.album)).toEqual([2, 3]);
			expect(p.ids(p.albumOnly)).toEqual([3]);
			expect(p.ids(p.photo1)).toEqual([2]);
			p.run.stop();
		});

		it("applies edits and deletions to the other panels", async () => {
			vi.mocked(CommentService.list).mockImplementation(() => page([1, 2]) as never);
			const p = panels();
			await flushPromises();

			vi.mocked(CommentService.update).mockReturnValueOnce(Promise.resolve({ data: { ...comment(1), content: "new" } }) as never);
			await p.photo1.edit(1, "new");
			expect(p.album.comments.value[0].content).toBe("new");

			vi.mocked(CommentService.delete).mockReturnValueOnce(Promise.resolve({}) as never);
			await p.photo1.remove([2]);
			expect(p.ids(p.album)).toEqual([1]);
			p.run.stop();
		});

		it("stops sharing with a panel once it is gone", async () => {
			const p = panels();
			await flushPromises();
			p.run.stop();

			const writer = useComments(() => ({ albumId: "album", photoId: undefined, withoutPhoto: false, active: true }));
			await flushPromises();
			vi.mocked(CommentService.store).mockReturnValueOnce(Promise.resolve({ data: comment(4) }) as never);
			await writer.send("later", null, null);
			expect(p.ids(p.album)).toEqual([]);
		});
	});
});
