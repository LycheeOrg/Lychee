/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { lightroomGroups } from "@/v8/utils/lightroomEdit";
import { previewEdit } from "@/v8/utils/lightroomPreview";

/** Feature 132, FR-132-19 (Q-132-16 A): the random edit of the SE preview. */

const IDS = Array.from({ length: 40 }, (_, i) => `photo-${i}-${"x".repeat(i % 7)}`);

describe("previewEdit", () => {
	it("gives a photo the same edit every time, and other photos other edits", () => {
		expect(previewEdit("abc")).toEqual(previewEdit("abc"));
		expect(previewEdit("abc")).not.toEqual(previewEdit("abd"));
	});

	it("fills every panel of the drawer", () => {
		for (const id of IDS.slice(0, 10)) {
			expect(lightroomGroups(previewEdit(id)).map((g) => g.key)).toEqual([
				"basic",
				"tone_curve",
				"colour",
				"colour_grading",
				"detail",
				"optics",
				"geometry",
				"effects",
				"calibration",
				"masks",
			]);
		}
	});

	it("stays within plausible values", () => {
		for (const id of IDS) {
			const edit = previewEdit(id);
			expect(edit.is_monochrome).toBe(false);
			expect(Math.abs(edit.exposure ?? 0)).toBeLessThanOrEqual(1);
			expect(edit.temperature).toBeGreaterThanOrEqual(4500);
			expect(edit.temperature).toBeLessThanOrEqual(7500);
			for (const key of ["contrast", "highlights", "shadows", "whites", "blacks"] as const) {
				expect(Math.abs(edit[key] ?? 0)).toBeLessThanOrEqual(50);
			}
			const master = edit.tone_curves?.master ?? [];
			expect(master.length).toBeGreaterThanOrEqual(3);
			master.slice(1).forEach((point, i) => {
				expect(point.input).toBeGreaterThan(master[i].input);
				expect(point.output).toBeGreaterThanOrEqual(master[i].output);
			});
			for (const range of ["shadow", "midtone", "highlight"]) {
				expect(edit.color_grading?.[`${range}_saturation`]).toBeLessThanOrEqual(30);
			}
		}
	});
});
