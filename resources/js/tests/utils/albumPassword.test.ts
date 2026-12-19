/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { protectionPasswordPayload } from "@/utils/albumPassword";

describe("protectionPasswordPayload", () => {
	it("sends null when the switch is off, so the stored password is removed", () => {
		expect(protectionPasswordPayload(false, "")).toBeNull();
		expect(protectionPasswordPayload(false, "secret")).toBeNull();
	});

	it("sends the typed password when the switch is on", () => {
		expect(protectionPasswordPayload(true, "secret")).toBe("secret");
	});

	it("sends nothing when the switch is on and the field is empty, so the stored password is kept", () => {
		expect(protectionPasswordPayload(true, "")).toBeUndefined();
	});
});
