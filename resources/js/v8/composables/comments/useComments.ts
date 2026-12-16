/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { ref, watch } from "vue";
import CommentService, { type NewComment } from "@/services/comment-service";
import { appendComment, prependOlder, removeComments, replaceComment } from "@/v8/utils/comments";

type Comment = App.Http.Resources.Comment.CommentResource;

/** Which comments the panel shows (FR-133-07): the album's, or one photo's; nothing while hidden. */
export type CommentScopeState = {
	albumId: string | undefined;
	photoId: string | undefined;
	hasPhoto: boolean;
	active: boolean;
};

/**
 * Feature 133: the comments of an album or photo, reloaded whenever the scope
 * changes. A reply for a scope the user has left is ignored. Writes return
 * whether they succeeded; the caller tells the user.
 */
export function useComments(scope: () => CommentScopeState) {
	const comments = ref<Comment[]>([]);
	const nextCursor = ref<number | null>(null);
	const loading = ref(false);
	const failed = ref(false);
	let generation = 0;

	function listScope() {
		const s = scope();
		return { photo_id: s.photoId, has_photo: s.photoId === undefined && s.hasPhoto };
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
			return true;
		} catch {
			return false;
		}
	}

	async function edit(id: number, content: string): Promise<boolean> {
		try {
			const response = await CommentService.update(id, content);
			comments.value = replaceComment(comments.value, response.data);
			return true;
		} catch {
			return false;
		}
	}

	async function remove(ids: number[]): Promise<boolean> {
		try {
			await CommentService.delete(ids);
			comments.value = removeComments(comments.value, ids);
			return true;
		} catch {
			return false;
		}
	}

	watch(
		() => {
			const s = scope();
			return `${s.active}|${s.albumId ?? ""}|${s.photoId ?? ""}|${s.hasPhoto}`;
		},
		() => void load(),
		{ immediate: true },
	);

	return { comments, nextCursor, loading, failed, load, loadOlder, send, edit, remove };
}
