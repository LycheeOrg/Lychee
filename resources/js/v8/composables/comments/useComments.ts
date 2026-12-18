/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { ref, watch } from "vue";
import { tryOnScopeDispose } from "@vueuse/core";
import CommentService, { type NewComment } from "@/services/comment-service";
import { applyChange, type Comment, type CommentChange, type CommentScope, prependOlder, received } from "@/v8/utils/comments";

type WireComment = App.Http.Resources.Comment.CommentResource;

/** D23: what the server sent, with the author's time left turned into a deadline now (Q-133-15 A). */
function arrived(list: WireComment[]): Comment[] {
	const now = Date.now();
	return list.map((comment) => received(comment, now));
}

/** Which comments the panel shows (FR-133-07): the album's, or one photo's; nothing while hidden. */
export type CommentScopeState = CommentScope;

/** D21: every live panel. The album column stays mounted under the photo view, so a write in one must reach the others. */
const panels = new Set<(change: CommentChange) => void>();

/**
 * Feature 133: the comments of an album or photo, reloaded whenever the scope
 * changes. A reply for a scope the user has left is ignored. Writes return
 * whether they succeeded; the caller tells the user. A successful write is
 * also applied to the other panels of the album (D21), each keeping what its
 * scope lists. A page that arrives after a write gets the write applied again:
 * it may have been read before it.
 */
export function useComments(scope: () => CommentScopeState) {
	const comments = ref<Comment[]>([]);
	const nextCursor = ref<number | null>(null);
	const loading = ref(false);
	const loadingOlder = ref(false);
	const failed = ref(false);
	let generation = 0;
	/** The writes since the list was loaded, this panel's and the shared ones. */
	let changes: CommentChange[] = [];

	function receive(change: CommentChange): void {
		changes.push(change);
		comments.value = applyChange(comments.value, change, scope());
	}

	function withChanges(list: Comment[]): Comment[] {
		return changes.reduce((current, change) => applyChange(current, change, scope()), list);
	}

	function share(change: CommentChange): void {
		for (const panel of panels) {
			if (panel !== receive) {
				panel(change);
			}
		}
	}

	panels.add(receive);
	tryOnScopeDispose(() => panels.delete(receive));

	function listScope() {
		const s = scope();
		return { photo_id: s.photoId, without_photo: s.photoId === undefined && s.withoutPhoto };
	}

	async function load(): Promise<void> {
		const current = ++generation;
		const s = scope();
		comments.value = [];
		changes = [];
		nextCursor.value = null;
		failed.value = false;
		loading.value = false;
		loadingOlder.value = false;
		if (!s.active || s.albumId === undefined) {
			return;
		}

		loading.value = true;
		try {
			const response = await CommentService.list(s.albumId, listScope());
			if (current !== generation) {
				return;
			}
			comments.value = withChanges(arrived(response.data.comments));
			nextCursor.value = response.data.next_cursor;
		} catch {
			if (current === generation) {
				failed.value = true;
			}
		} finally {
			if (current === generation) {
				loading.value = false;
			}
		}
	}

	/** One older page at a time: two requests for one cursor would list its comments twice. */
	async function loadOlder(): Promise<void> {
		const albumId = scope().albumId;
		const cursor = nextCursor.value;
		if (albumId === undefined || cursor === null || loadingOlder.value) {
			return;
		}

		const current = generation;
		loadingOlder.value = true;
		try {
			const response = await CommentService.list(albumId, { ...listScope(), cursor });
			if (current !== generation) {
				return;
			}
			comments.value = withChanges(prependOlder(comments.value, arrived(response.data.comments)));
			nextCursor.value = response.data.next_cursor;
		} finally {
			if (current === generation) {
				loadingOlder.value = false;
			}
		}
	}

	/** This panel's write: applied as a shared one would be, then shared. */
	function write(change: CommentChange): void {
		receive(change);
		share(change);
	}

	/** `guestName` is `null` for a logged-in writer; `photoId` is the view's photo or the reply's. */
	async function send(content: string, guestName: string | null, photoId: string | null): Promise<boolean> {
		const albumId = scope().albumId;
		if (albumId === undefined) {
			return false;
		}

		const comment: NewComment = { album_id: albumId, content, photo_id: photoId };
		if (guestName !== null) {
			comment.guest_name = guestName;
		}
		try {
			const response = await CommentService.store(comment);
			write({ kind: "added", comment: received(response.data, Date.now()) });
			return true;
		} catch {
			return false;
		}
	}

	async function edit(id: number, content: string): Promise<boolean> {
		try {
			const response = await CommentService.update(id, content);
			write({ kind: "edited", comment: received(response.data, Date.now()) });
			return true;
		} catch {
			return false;
		}
	}

	async function remove(ids: number[]): Promise<boolean> {
		try {
			await CommentService.delete(ids);
			write({ kind: "removed", ids });
			return true;
		} catch {
			return false;
		}
	}

	watch(
		() => {
			const s = scope();
			return `${s.active}|${s.albumId ?? ""}|${s.photoId ?? ""}|${s.withoutPhoto}`;
		},
		() => void load(),
		{ immediate: true },
	);

	return { comments, nextCursor, loading, loadingOlder, failed, load, loadOlder, send, edit, remove };
}
