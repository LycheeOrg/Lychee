/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { defineStore } from "pinia";
import { ref } from "vue";
import SettingsService from "@/services/settings-service";
import { isSiteImage } from "@/stores/SiteImagesState";

type ConfigCategory = App.Http.Resources.Models.ConfigCategoryResource;

/** A config value as a write sends it. */
export type ConfigValue = { key: string; value: string };

// Laravel's Str::trim, which the server's TrimStrings applies: whitespace and the invisible characters Laravel lists.
const TRIMMED =
	"\\s\\0\\u0085\\u00AD\\u034F\\u061C\\u115F\\u1160\\u17B4\\u17B5\\u180E\\u200B-\\u200F\\u2060-\\u2065\\u206A-\\u206F\\u2800\\u3164\\uFFA0\\u{1D159}\\u{1D173}-\\u{1D17A}\\u{E0020}";
const STORED_TRIM = new RegExp(`^[${TRIMMED}]+|[${TRIMMED}]+$`, "gu");

/** A text as the server stores it from a request (FR-139-17). */
function trimAsStored(value: string): string {
	return value.replace(STORED_TRIM, "");
}

/**
 * The configs of the Settings page and its pending edits (Feature 139, DO-139-04, DO-139-05).
 *
 * Every settings field starts from the pending edit of its key in `modified`, else from the saved value
 * (FR-139-10), and every config write of the page, Save and General's, runs through `write`, one at a time
 * (FR-139-18). The Settings page resets the store when it is entered and left, so on any other page
 * `modified` is empty and a field shows the saved value.
 */
export const useSettingsStore = defineStore("settings-store", () => {
	const configs = ref<ConfigCategory[] | undefined>(undefined);
	/** Changed by every load or write, so General reads its configs again. */
	const hash = ref("");
	const modified = ref<App.Http.Resources.Editable.EditableConfigResource[]>([]);
	/** A write and the reload after it run: the page takes no input. */
	const is_busy = ref(false);
	/** Number of the newest load, also bumped by `reset()`: a load that a newer load or a reset has superseded is ignored. */
	let latest_load = 0;

	/** The pending edit of a key, `undefined` when there is none. */
	function pendingValue(key: string): string | undefined {
		return modified.value.find((c) => c.key === key)?.value ?? undefined;
	}

	/** The value a settings field shows for a config, at mount and when the configs reload: the pending edit, else the saved value. */
	function startValue(config: { key: string; value: string }): string {
		return pendingValue(config.key) ?? config.value;
	}

	// Configs as stored: from `getAll`, or as a `setConfigs` write returns them (FR-139-17).
	function applyConfigs(stored: ConfigCategory[]) {
		configs.value = stored;
		hash.value = Math.random().toString(16).substring(2, 12);
		// A stored value is no longer pending; a password's stored value never reaches the page, so its edits stay, and so does
		// the source beside a pending site image marker, which an upload set and Save sends with it (FR-146-07).
		const values = new Map(
			stored.flatMap((c) => c.configs.filter((config) => config.type !== "password").map((config) => [config.key, config.value])),
		);
		const unsaved = modified.value.filter((e) => values.get(e.key) !== e.value);
		const sources = new Set(unsaved.filter((e) => isSiteImage(e.value ?? "")).map((e) => `${e.key}_mode`));
		modified.value = modified.value.filter((e) => unsaved.includes(e) || sources.has(e.key));
	}

	function load(): Promise<void> {
		const mine = ++latest_load;
		return SettingsService.getAll().then(
			(response) => {
				if (mine === latest_load) {
					applyConfigs(response.data);
				}
			},
			(e) => {
				if (mine !== latest_load) {
					return;
				}
				// Only a failed first load leaves the page without configs; later the configs on screen stay (FR-139-16).
				configs.value ??= [];
				throw e;
			},
		);
	}

	function update(configKey: string, value: string) {
		const config = modified.value.find((c) => c.key === configKey);
		if (config) {
			config.value = value;
		} else {
			const configData = {
				key: configKey,
				value: value,
			};
			modified.value.push(configData);
		}
	}

	/** Back to the saved value: the key is no longer pending. */
	function revert(configKey: string) {
		const index = modified.value.findIndex((c) => c.key === configKey);
		if (index !== -1) {
			modified.value.splice(index, 1);
		}
	}

	// The loaded configs with the written values, as stored: Register returns no configs (FR-139-17).
	function withWritten(values: ConfigValue[]): ConfigCategory[] {
		return (configs.value ?? []).map((c) => ({
			...c,
			configs: c.configs.map((config) => {
				const written = values.find((v) => v.key === config.key);
				return written === undefined ? config : { ...config, value: trimAsStored(written.value) };
			}),
		}));
	}

	/**
	 * One config write at a time (FR-139-18): while it and the reload after it run, the page is busy and its content
	 * takes no input. A change that still arrives (the colour picker's late change) becomes a pending edit.
	 * Resolves true once written and the reload has settled, false when the values were kept pending; rejects when `send` fails.
	 */
	async function write(values: ConfigValue[], send: () => Promise<ConfigCategory[] | void>): Promise<boolean> {
		if (is_busy.value) {
			values.forEach((v) => update(v.key, v.value));
			return false;
		}
		is_busy.value = true;
		// A pending edit of a written key takes the written value: success removes it, failure leaves it for Save.
		values.forEach((v) => {
			const pending = modified.value.find((e) => e.key === v.key);
			if (pending !== undefined) {
				pending.value = v.value;
			}
		});
		try {
			const stored = await send();
			modified.value = modified.value.filter((e) => !values.some((v) => v.key === e.key && v.value === e.value));
			applyConfigs(stored ?? withWritten(values));
		} finally {
			// Also after a failure: the server may have stored the values anyway (S-139-36). A failed reload does not fail
			// the write: the configs on screen stay and the error overlay reports an answered request (FR-139-16).
			await load().catch(console.error);
			is_busy.value = false;
		}
		return true;
	}

	// `is_busy` stays: a write still open when the page is left frees the page itself when it settles.
	function reset() {
		latest_load++;
		configs.value = undefined;
		hash.value = "";
		modified.value = [];
	}

	return {
		configs,
		hash,
		modified,
		is_busy,
		pendingValue,
		startValue,
		load,
		update,
		revert,
		write,
		reset,
	};
});
