/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Values of `App.Enum.CullStatus` (Feature 129, FR-129-02, Q-129-23): an
 * integer, never null; `UNFLAGGED` clears a pick or a reject.
 */
export const CullStatus = {
	REJECTED: -1,
	UNFLAGGED: 0,
	PICKED: 1,
} as const satisfies Record<string, App.Enum.CullStatus>;
