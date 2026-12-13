/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/** Drawers beside the photo whose content scrolls with the wheel. */
const SCROLLING_DRAWERS = "#lychee_lightroom_container";

/**
 * Whether a wheel event starts inside a drawer whose content scrolls: there
 * the wheel scrolls the drawer and never changes photo (Feature 131).
 */
export function isInScrollingDrawer(target: EventTarget | null): boolean {
	return target instanceof Element && target.closest(SCROLLING_DRAWERS) !== null;
}
