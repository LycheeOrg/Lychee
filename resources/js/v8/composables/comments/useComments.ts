/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { ref, watch } from "vue";
import { tryOnScopeDispose } from "@vueuse/core";
import CommentService, { type NewComment } from "@/services/comment-service";
import { appendComment, applyChange, type CommentChange, type CommentScope, prependOlder, removeComments, replaceComment } from "@/v8/utils/comments";

type Comment = App.Http.Resources.Comment.CommentResource;

/** Which comments the panel shows (FR-133-07): the album's, or one photo's; nothing while hidden. */
export type CommentScopeState = CommentScope;

/** D21: every live panel. The album column stays mounted under the photo view, so a write in one must reach the others. */
const panels = new Set<(change: CommentChange) => void>();

/**
 * Feature 133: the comments of an album or photo, reloaded whenever the scope
 * changes. A reply for a scope the user has left is ignored. Writes return
 * whether they succeeded; the caller tells the user. A successful write is
 * also applied to the other panels of the album (D21).
 */
export function useComments(scope: () => CommentScopeState) {
	const comments = ref<Comment[]>([]);
	const nextCursor = ref<number | null>(null);
	const loading = ref(false);
	const failed = ref(false);
	let generation = 0;

	function receive(change: CommentChange): void {
		comments.value = applyChange(comments.value, change, scope());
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
		nextCursor.value = null;
		failed.value = false;
		loading.value = false;
		if (!s.active || s.albumId === undefined) {
			return;
		}

		loading.value = true;
		try {
			const response = await CommentService.list(s.albumId, listScope());
			if (current !== generation) {
				return;
			}
			comments.value = response.data.comments;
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

	async function loadOlder(): Promise<void> {
		const albumId = scope().albumId;
		const cursor = nextCursor.value;
		if (albumId === undefined || cursor === null) {
			return;
		}

		const current = generation;
		const response = await CommentService.list(albumId, { ...listScope(), cursor });
		if (current !== generation) {
			return;
		}
		comments.value = prependOlder(comments.value, response.data.comments);
		nextCursor.value = response.data.next_cursor;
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
			comments.value = appendComment(comments.value, response.data);
			share({ kind: "added", comment: response.data });
			return true;
		} catch {
			return false;
		}
	}

	async function edit(id: number, content: string): Promise<boolean> {
		try {
			const response = await CommentService.update(id, content);
			comments.value = replaceComment(comments.value, response.data);
			share({ kind: "edited", comment: response.data });
			return true;
		} catch {
			return false;
		}
	}

	async function remove(ids: number[]): Promise<boolean> {
		try {
			await CommentService.delete(ids);
			comments.value = removeComments(comments.value, ids);
			share({ kind: "removed", ids });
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

	return { comments, nextCursor, loading, failed, load, loadOlder, send, edit, remove };
}
