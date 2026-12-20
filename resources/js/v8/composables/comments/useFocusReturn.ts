/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { nextTick, watch, type WatchSource } from "vue";

/**
 * Feature 133, NFR-133-04: when the panel opens, focus moves into it (the
 * element `container` returns, which needs `tabindex="-1"`); when it closes,
 * focus goes back to whatever had it before, usually the button that opened it.
 */
export function useFocusReturn(shown: WatchSource<boolean>, container: () => HTMLElement | null): void {
	let opener: HTMLElement | null = null;

	watch(shown, async (isShown) => {
		if (isShown) {
			opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
			await nextTick();
			container()?.focus();
			return;
		}
		const previous = opener;
		opener = null;
		await nextTick();
		previous?.focus();
	});
}
