/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { trans } from "laravel-vue-i18n";

/** Translation key of each NSFW action value (block, sensitive album and no-album actions). */
const LABEL_KEYS: Record<string, string> = {
	block: "admin-dashboard.nsfw_config.block",
	moderate: "admin-dashboard.nsfw_config.matrix_moderate",
	approve: "admin-dashboard.nsfw_config.matrix_approve",
	mark_album: "admin-dashboard.nsfw_config.matrix_mark_album",
	nothing: "admin-dashboard.nsfw_config.matrix_nothing",
	skip: "admin-dashboard.nsfw_config.action_skip",
};

/** Select options for an NSFW action setting, from its `a|b|c` value range. */
export function nsfwActionOptions(type_range: string): { label: string; value: string }[] {
	return type_range.split("|").map((value) => ({ value, label: LABEL_KEYS[value] !== undefined ? trans(LABEL_KEYS[value]) : value }));
}
