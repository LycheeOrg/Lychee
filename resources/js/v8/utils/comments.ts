/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

type WireComment = App.Http.Resources.Comment.CommentResource;

/**
 * A comment as v8 keeps it. D23 (Q-133-15 A): the server sends the seconds
 * left of the author's 10 minutes; they become a deadline on this browser's
 * clock when the comment arrives ({@link received}), so an error in that
 * clock does not count, and a write replayed later in another panel (D21)
 * keeps the deadline it got on arrival.
 */
export type Comment = Omit<WireComment, "changeable_seconds"> & {
	/** Milliseconds since the epoch, on this browser's clock; `null` on comments that are not the reader's. */
	changeable_until: number | null;
};

/** A comment just received from the server, at `now` on this browser's clock. */
export function received(comment: WireComment, now: number): Comment {
	const { changeable_seconds, ...rest } = comment;
	return { ...rest, changeable_until: changeable_seconds === null ? null : now + changeable_seconds * 1000 };
}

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

/** What a panel lists (FR-133-07): one photo's comments, or the album's, maybe only those without a photo (D17); nothing while hidden. */
export type CommentScope = {
	albumId: string | undefined;
	photoId: string | undefined;
	withoutPhoto: boolean;
	active: boolean;
};

/** D21: a write made in one panel, applied to the other panels of the album. */
export type CommentChange = { kind: "added" | "edited"; comment: Comment } | { kind: "removed"; ids: number[] };

export function isListed(comment: Comment, scope: CommentScope): boolean {
	const inAlbum = scope.active && comment.album_id === scope.albumId;
	const onPhoto = scope.photoId === undefined ? !scope.withoutPhoto || comment.photo_id === null : comment.photo_id === scope.photoId;
	return inAlbum && onPhoto;
}

/** An edit never moves a comment to another photo (D14), so only additions check the scope. */
export function applyChange(current: Comment[], change: CommentChange, scope: CommentScope): Comment[] {
	if (change.kind === "removed") {
		return removeComments(current, change.ids);
	}
	if (change.kind === "edited") {
		return replaceComment(current, change.comment);
	}
	const isNew = isListed(change.comment, scope) && current.every((c) => c.id !== change.comment.id);
	return isNew ? appendComment(current, change.comment) : current;
}

/**
 * Escape in a comment box leaves it, and stops there: the page would
 * otherwise see the key as its own Escape (back, close the slide-over).
 * An Escape that ends an input method composition stays with the box.
 */
export function blurOnEscape(event: KeyboardEvent): void {
	if (event.isComposing) {
		return;
	}
	event.stopPropagation();
	(event.target as HTMLElement | null)?.blur();
}
