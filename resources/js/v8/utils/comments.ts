/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

type Comment = App.Http.Resources.Comment.CommentResource;

/** Feature 133, D2: the server's limits (`StoreCommentRequest`). */
export const MAX_COMMENT_LENGTH = 2000;
export const MAX_GUEST_NAME_LENGTH = 50;
/** The writing box shows its counter from here on. */
export const COUNTER_FROM = 1800;

/** Characters after trimming, as the server counts them (code points). */
export function commentLength(text: string): number {
	return Array.from(text.trim()).length;
}

/** `guestName` is `null` for a logged-in writer. */
export function canSend(content: string, guestName: string | null): boolean {
	const length = commentLength(content);
	const nameLength = guestName === null ? 1 : commentLength(guestName);
	return length >= 1 && length <= MAX_COMMENT_LENGTH && nameLength >= 1 && nameLength <= MAX_GUEST_NAME_LENGTH;
}

export function showCounter(content: string): boolean {
	return commentLength(content) >= COUNTER_FROM;
}

/** D5: older pages go above. */
export function prependOlder(current: Comment[], older: Comment[]): Comment[] {
	return [...older, ...current];
}

export function appendComment(current: Comment[], comment: Comment): Comment[] {
	return [...current, comment];
}

export function replaceComment(current: Comment[], comment: Comment): Comment[] {
	return current.map((c) => (c.id === comment.id ? comment : c));
}

export function removeComments(current: Comment[], ids: number[]): Comment[] {
	const gone = new Set(ids);
	return current.filter((c) => !gone.has(c.id));
}
