/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import type { PhotoPlaceholdersScope } from "@/services/photo-children-v3-service";

/** Photos covered by one `Photos/placeholders` request at most (FR-124-06, NFR-124-03). */
export const PLACEHOLDER_WINDOW_SIZE = 1000;

/**
 * One `Photos/placeholders` request of a walk (Feature 124, FR-124-06): an
 * `offset`/`limit` slice of the source's photos in display order. The walk
 * asks the slices top-to-bottom, one in flight at a time.
 */
export type PlaceholderWindow = {
	/** Stable across walks of the same source: completed windows are remembered by key. */
	key: string;
	offset: number;
	limit: number;
};

/**
 * Windows of a source: `offset`/`limit` slices of its `total` photos
 * (FR-124-06). The source's total comes from the ratios tier (an album) or the
 * sum of the bucket counts (the timeline); buckets play no part in the slicing.
 */
export function buildWholeAlbumWindows(total: number, size: number = PLACEHOLDER_WINDOW_SIZE): PlaceholderWindow[] {
	const windows: PlaceholderWindow[] = [];
	for (let offset = 0; offset < total; offset += size) {
		windows.push({ key: `@${offset}`, offset, limit: size });
	}
	return windows;
}

/** Request scope of a window, as `PhotoChildrenV3Service.getPlaceholders()` takes it. */
export function windowScope(window: PlaceholderWindow): PhotoPlaceholdersScope {
	return { offset: window.offset, limit: window.limit };
}
