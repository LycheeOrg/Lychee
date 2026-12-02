/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import type { PhotoPlaceholdersScope } from "@/services/photo-children-v3-service";

/** Photos covered by one `Photos/placeholders` request at most (FR-124-06, NFR-124-03). */
export const PLACEHOLDER_WINDOW_SIZE = 1000;

/** Bucket ids one request may carry, as the server accepts (FR-124-01). */
export const PLACEHOLDER_WINDOW_MAX_BUCKETS = 300;

/**
 * One `Photos/placeholders` request of a walk (Feature 124, FR-124-06): a run
 * of whole buckets, a slice of one large bucket, or a slice of an album
 * without buckets (`bucketIds` null). `start`/`size` place it in the album's
 * display order, which is how the walk orders windows around the viewport.
 */
export type PlaceholderWindow = {
	/** Stable across walks of the same buckets: completed windows are remembered by key. */
	key: string;
	bucketIds: string[] | null;
	offset: number;
	limit: number | null;
	/** Display index of the window's first photo. */
	start: number;
	/** Photos the window covers. */
	size: number;
};

function slicesOf(bucketIds: string[] | null, count: number, start: number, size: number): PlaceholderWindow[] {
	const prefix = bucketIds === null ? "all" : bucketIds.join(",");
	const slices: PlaceholderWindow[] = [];
	for (let offset = 0; offset < count; offset += size) {
		slices.push({ key: `${prefix}@${offset}`, bucketIds, offset, limit: size, start: start + offset, size: Math.min(size, count - offset) });
	}
	return slices;
}

function groupOf(bucketIds: string[], start: number, size: number): PlaceholderWindow {
	return { key: bucketIds.join(","), bucketIds, offset: 0, limit: null, start, size };
}

/**
 * Windows of a bucketable album or of the timeline, from the `bucket_ids`
 * and `counts` of `Photos/buckets`: consecutive buckets grouped up to `size`
 * photos and `maxBuckets` ids; a bucket larger than `size` is cut into
 * `offset`/`limit` slices of its own (Q-124-12).
 */
export function buildBucketWindows(
	bucketIds: string[],
	counts: number[],
	size: number = PLACEHOLDER_WINDOW_SIZE,
	maxBuckets: number = PLACEHOLDER_WINDOW_MAX_BUCKETS,
): PlaceholderWindow[] {
	const windows: PlaceholderWindow[] = [];
	let group: string[] = [];
	let groupStart = 0;
	let groupSize = 0;
	let position = 0;

	const flush = () => {
		if (group.length > 0) {
			windows.push(groupOf(group, groupStart, groupSize));
		}
		group = [];
		groupSize = 0;
	};

	bucketIds.forEach((bucketId, i) => {
		const count = counts[i] ?? 0;
		if (count === 0) {
			return;
		}
		if (count > size) {
			flush();
			windows.push(...slicesOf([bucketId], count, position, size));
		} else {
			if (groupSize + count > size || group.length >= maxBuckets) {
				flush();
			}
			if (group.length === 0) {
				groupStart = position;
			}
			group.push(bucketId);
			groupSize += count;
		}
		position += count;
	});
	flush();

	return windows;
}

/**
 * Windows of a `Photos/buckets` answer, or `null` when the source has no
 * buckets: it is sliced once the ratios give its photo count
 * ({@link buildWholeAlbumWindows}, FR-124-06).
 */
export function bucketWindowsOf(buckets: App.Http.Resources.V3.PhotoBucketResource): PlaceholderWindow[] | null {
	return buckets.bucketable ? buildBucketWindows(buckets.bucket_ids, buckets.counts) : null;
}

/** Windows of an album without buckets: `offset`/`limit` slices of its `total` photos (S-124-16). */
export function buildWholeAlbumWindows(total: number, size: number = PLACEHOLDER_WINDOW_SIZE): PlaceholderWindow[] {
	return slicesOf(null, total, 0, size);
}

function endOf(window: PlaceholderWindow): number {
	return window.start + window.size - 1;
}

/**
 * Walk order (Q-124-10): the windows overlapping the display range
 * `[first, last]` first, then outward from it, alternating the next window
 * below and the next one above, below first. Returns a new array.
 */
export function orderWindows(windows: PlaceholderWindow[], first: number, last: number): PlaceholderWindow[] {
	const byStart = [...windows].sort((a, b) => a.start - b.start);
	const visible = byStart.filter((w) => w.start <= last && endOf(w) >= first);
	const below = byStart.filter((w) => w.start > last);
	const above = byStart.filter((w) => endOf(w) < first).reverse();

	const outward: PlaceholderWindow[] = [];
	for (let i = 0; i < Math.max(below.length, above.length); i++) {
		outward.push(...below.slice(i, i + 1), ...above.slice(i, i + 1));
	}

	return [...visible, ...outward];
}

/** Request scope of a window, as `PhotoChildrenV3Service.getPlaceholders()` takes it. */
export function windowScope(window: PlaceholderWindow): PhotoPlaceholdersScope {
	const scope: PhotoPlaceholdersScope = {};
	if (window.bucketIds !== null) {
		scope.bucketIds = window.bucketIds;
	}
	if (window.limit !== null) {
		scope.offset = window.offset;
		scope.limit = window.limit;
	}
	return scope;
}
