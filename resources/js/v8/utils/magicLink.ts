/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import type { LocationQuery, RouteRecordNameGeneric } from "vue-router";

/** Added by the server when a sign-in link was refused (Feature 130, FR-130-11). */
export const MAGIC_LINK_STATUS_PARAMETER = "magic_link_status";

/** Pages whose `albumId` the sign-in link should open again (FR-130-03). */
const ALBUM_ROUTES: RouteRecordNameGeneric[] = ["album", "flow-album"];

/**
 * Whether the login form offers to mail a sign-in link: the feature is active
 * and the username field holds an email address (FR-130-03).
 */
export function shouldOfferMagicLink(isEnabled: boolean, identifier: string): boolean {
	return isEnabled && identifier.includes("@");
}

/**
 * The album the sign-in link should open: the current album page's id or slug, else none.
 */
export function magicLinkAlbumId(routeName: RouteRecordNameGeneric | null | undefined, albumId: unknown): string | null {
	if (routeName === null || routeName === undefined || !ALBUM_ROUTES.includes(routeName)) {
		return null;
	}

	return typeof albumId === "string" && albumId !== "" ? albumId : null;
}

/**
 * The query without the sign-in link status.
 */
export function withoutMagicLinkStatus(query: LocationQuery): LocationQuery {
	const { [MAGIC_LINK_STATUS_PARAMETER]: _status, ...rest } = query;
	return rest;
}
