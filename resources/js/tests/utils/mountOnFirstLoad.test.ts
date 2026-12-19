/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { mountOnFirstLoad } from "@/utils/mountOnFirstLoad";

describe("mountOnFirstLoad", () => {
	it("does not mount before the first language is loaded", () => {
		const mount = vi.fn();
		mountOnFirstLoad(mount);
		expect(mount).not.toHaveBeenCalled();
	});

	it("mounts once, on the first load only", () => {
		const mount = vi.fn();
		const on_load = mountOnFirstLoad(mount);
		on_load();
		on_load();
		expect(mount).toHaveBeenCalledTimes(1);
	});
});
