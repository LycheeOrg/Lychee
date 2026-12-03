/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/** Shown in the configuration until the user creates or resets a token. */
export const MCP_TOKEN_PLACEHOLDER = "<API token>";

/**
 * MCP client configuration for the Lychee server (Feature 125, FR-125-12):
 * the `mcpServers` JSON read by Claude Code (`.mcp.json`), Claude Desktop,
 * Cursor and VS Code, with the token in the `Authorization` header.
 */
export function mcpClientConfig(url: string, token: string | undefined): string {
	const config = {
		mcpServers: {
			lychee: {
				type: "http",
				url: url,
				headers: {
					Authorization: `Bearer ${token ?? MCP_TOKEN_PLACEHOLDER}`,
				},
			},
		},
	};

	return JSON.stringify(config, null, 2);
}
