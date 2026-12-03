/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { MCP_TOKEN_PLACEHOLDER, mcpClientConfig } from "@/v8/composables/profile/mcpClientConfig";

describe("mcpClientConfig", () => {
	it("points the lychee server at the URL with the token as bearer", () => {
		const config = JSON.parse(mcpClientConfig("https://photos.example.com/mcp", "secret"));

		expect(config.mcpServers.lychee).toEqual({
			type: "http",
			url: "https://photos.example.com/mcp",
			headers: { Authorization: "Bearer secret" },
		});
	});

	it("uses a placeholder while no token is shown", () => {
		const config = JSON.parse(mcpClientConfig("https://photos.example.com/mcp", undefined));

		expect(config.mcpServers.lychee.headers.Authorization).toBe(`Bearer ${MCP_TOKEN_PLACEHOLDER}`);
	});
});
