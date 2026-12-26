/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { useSettingsStore } from "@/stores/SettingsState";

/**
 * The value a settings field shows for a config, at mount and when the configs reload: the pending
 * edit of its key, which only the Settings page keeps, else the saved value (FR-139-10).
 */
export function useConfigStartValue(): (config: { key: string; value: string }) => string {
	const settingsStore = useSettingsStore();

	return function startValue(config: { key: string; value: string }): string {
		return settingsStore.pendingValue(config.key) ?? config.value;
	};
}
