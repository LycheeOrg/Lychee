/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/** Feature 133, D12: one delete call takes at most 500 comments. */
export const MAX_SELECTION = 500;

export type RangeSelection = {
	/** Selected ids, in list order. */
	selected: number[];
	/** The last clicked id, where a Shift-click range starts. */
	anchor: number | null;
};

export const EMPTY_SELECTION: RangeSelection = { selected: [], anchor: null };

/**
 * Feature 133 (FR-133-12, R8): a click toggles one id; a Shift-click adds
 * every id between the anchor and the clicked one, nearest to the anchor
 * first, until `max` ids are selected. The clicked id becomes the anchor.
 */
export function clickSelect(
	order: readonly number[],
	state: RangeSelection,
	id: number,
	shift: boolean,
	max: number = MAX_SELECTION,
): RangeSelection {
	const from = state.anchor === null ? -1 : order.indexOf(state.anchor);
	const to = order.indexOf(id);
	if (!shift || from === -1 || to === -1) {
		return { selected: toggle(order, state.selected, id, max), anchor: id };
	}

	const step = to >= from ? 1 : -1;
	const range: number[] = [];
	for (let i = from; i !== to + step; i += step) {
		range.push(order[i]);
	}
	return { selected: addUpTo(order, state.selected, range, max), anchor: id };
}

function toggle(order: readonly number[], selected: number[], id: number, max: number): number[] {
	if (selected.includes(id)) {
		return selected.filter((s) => s !== id);
	}
	return addUpTo(order, selected, [id], max);
}

function addUpTo(order: readonly number[], selected: number[], ids: number[], max: number): number[] {
	const result = new Set(selected);
	for (const id of ids) {
		if (result.size >= max) {
			break;
		}
		result.add(id);
	}
	return order.filter((id) => result.has(id));
}

/** Keeps the selected ids still listed, in list order; the anchor goes with its comment. */
export function keepListed(state: RangeSelection, order: readonly number[]): RangeSelection {
	const listed = new Set(order);
	return {
		selected: state.selected.filter((id) => listed.has(id)),
		anchor: state.anchor !== null && listed.has(state.anchor) ? state.anchor : null,
	};
}
