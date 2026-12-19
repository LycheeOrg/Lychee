/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { nsfwActionOptions } from "@/utils/nsfwActionOptions";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => `t:${key}` }));

describe("nsfwActionOptions", () => {
	it("labels each value of a block action setting", () => {
		expect(nsfwActionOptions("block|moderate|approve")).toEqual([
			{ value: "block", label: "t:admin-dashboard.nsfw_config.block" },
			{ value: "moderate", label: "t:admin-dashboard.nsfw_config.matrix_moderate" },
			{ value: "approve", label: "t:admin-dashboard.nsfw_config.matrix_approve" },
		]);
	});

	it("labels the sensitive album actions", () => {
		expect(nsfwActionOptions("mark_album|nothing").map((o) => o.label)).toEqual([
			"t:admin-dashboard.nsfw_config.matrix_mark_album",
			"t:admin-dashboard.nsfw_config.matrix_nothing",
		]);
		expect(nsfwActionOptions("skip|moderate").map((o) => o.label)).toEqual([
			"t:admin-dashboard.nsfw_config.action_skip",
			"t:admin-dashboard.nsfw_config.matrix_moderate",
		]);
	});
});
