/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 133, D16: the album page's left column shows the album tree or the
 * comments, never both. Opening comments replaces the tree and remembers it,
 * closing them shows it again; opening the tree closes comments for good.
 */
export type LeftColumn = {
	isNavOpen: boolean;
	isCommentsOpen: boolean;
	navOpenBeforeComments: boolean;
};

export function openComments(column: LeftColumn): LeftColumn {
	return {
		isNavOpen: false,
		isCommentsOpen: true,
		navOpenBeforeComments: column.isCommentsOpen ? column.navOpenBeforeComments : column.isNavOpen,
	};
}

export function closeComments(column: LeftColumn): LeftColumn {
	return {
		isNavOpen: column.isCommentsOpen ? column.navOpenBeforeComments : column.isNavOpen,
		isCommentsOpen: false,
		navOpenBeforeComments: false,
	};
}

export function openNav(_column: LeftColumn): LeftColumn {
	return { isNavOpen: true, isCommentsOpen: false, navOpenBeforeComments: false };
}
