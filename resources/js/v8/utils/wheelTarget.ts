/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Marks the mobile overlay of such a drawer: below `lg` Nuxt UI's sidebar
 * shows its content in an overlay that does not get the root's id.
 */
export const SCROLLING_DRAWER_CLASS = "lychee-scrolling-drawer";

/** Drawers beside the photo whose content scrolls with the wheel (Lightroom, comments), on wide and narrow screens. */
const SCROLLING_DRAWERS = `#lychee_lightroom_container, #lychee_comments_container, .${SCROLLING_DRAWER_CLASS}`;

/**
 * Whether a wheel event starts inside a drawer whose content scrolls: there
 * the wheel scrolls the drawer and never changes photo (Features 132, 133).
 */
export function isInScrollingDrawer(target: EventTarget | null): boolean {
	return target instanceof Element && target.closest(SCROLLING_DRAWERS) !== null;
}
