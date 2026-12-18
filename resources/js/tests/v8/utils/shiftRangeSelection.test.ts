/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { clickSelect, EMPTY_SELECTION, keepListed, MAX_SELECTION, type RangeSelection } from "@/v8/utils/shiftRangeSelection";

const order = [10, 20, 30, 40, 50, 60];

function pick(state: RangeSelection, id: number, shift = false, max = MAX_SELECTION): RangeSelection {
	return clickSelect(order, state, id, shift, max);
}

/** Feature 133, FR-133-12, R8: click toggles, Shift-click selects the range, at most 500. */
describe("clickSelect", () => {
	it("toggles one comment and makes it the anchor", () => {
		const one = pick(EMPTY_SELECTION, 30);
		expect(one).toEqual({ selected: [30], anchor: 30 });
		expect(pick(one, 30)).toEqual({ selected: [], anchor: 30 });
	});

	it("selects the range from the anchor, both directions, in list order", () => {
		expect(pick(pick(EMPTY_SELECTION, 20), 50, true)).toEqual({ selected: [20, 30, 40, 50], anchor: 50 });
		expect(pick(pick(EMPTY_SELECTION, 50), 20, true)).toEqual({ selected: [20, 30, 40, 50], anchor: 20 });
	});

	it("adds the range to what is already selected", () => {
		const state = pick(pick(EMPTY_SELECTION, 60), 10);
		expect(pick(state, 30, true).selected).toEqual([10, 20, 30, 60]);
	});

	it("acts as a plain click without an anchor, or with one no longer listed", () => {
		expect(pick(EMPTY_SELECTION, 40, true)).toEqual({ selected: [40], anchor: 40 });
		expect(pick({ selected: [], anchor: 99 }, 40, true)).toEqual({ selected: [40], anchor: 40 });
	});

	it("stops at the cap, nearest to the anchor first", () => {
		const state = pick(EMPTY_SELECTION, 20, false, 3);
		expect(pick(state, 60, true, 3).selected).toEqual([20, 30, 40]);
	});

	it("does not add past the cap but still removes", () => {
		const full: RangeSelection = { selected: [10, 20, 30], anchor: 30 };
		expect(pick(full, 40, false, 3).selected).toEqual([10, 20, 30]);
		expect(pick(full, 20, false, 3).selected).toEqual([10, 30]);
	});
});

/** D21: comments deleted elsewhere leave the selection. */
describe("keepListed", () => {
	it("keeps the ids still listed and the anchor while its comment stays", () => {
		const state: RangeSelection = { selected: [10, 20, 30], anchor: 30 };

		expect(keepListed(state, [20, 30, 40])).toEqual({ selected: [20, 30], anchor: 30 });
		expect(keepListed(state, [10, 20])).toEqual({ selected: [10, 20], anchor: null });
		expect(keepListed(EMPTY_SELECTION, order)).toEqual(EMPTY_SELECTION);
	});
});
