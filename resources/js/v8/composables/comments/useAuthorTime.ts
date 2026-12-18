/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { onScopeDispose, readonly, ref, watch, type Ref } from "vue";

/** The longest delay `setTimeout` holds (about 24 days); a longer one fires at once. */
const MAX_DELAY = 2 ** 31 - 1;

/**
 * Feature 133, D23: true while the reader may still edit or delete their own
 * comment, false from `changeableUntil` on (milliseconds on this browser's
 * clock, Q-133-15 A), and on comments that are not the reader's (`null`). One
 * timer, set again when the end changes.
 */
export function useAuthorTime(changeableUntil: () => number | null): Readonly<Ref<boolean>> {
	const open = ref(false);
	let timer: ReturnType<typeof setTimeout> | undefined;

	// A timer that fires early, as one past MAX_DELAY does, checks again.
	function schedule(end: number | null): void {
		clearTimeout(timer);
		const left = end === null ? 0 : end - Date.now();
		open.value = left > 0;
		if (open.value) {
			timer = setTimeout(() => schedule(end), Math.min(left, MAX_DELAY));
		}
	}

	watch(changeableUntil, schedule, { immediate: true });
	onScopeDispose(() => clearTimeout(timer));

	return readonly(open);
}
