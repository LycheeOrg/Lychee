/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * `onLoad` callback for the `i18nVue` plugin that mounts the app once the first
 * language bundle is in, and never again on later language switches.
 *
 * Components translate option lists, tabs and table headers once, during setup.
 * Mounted before the bundle arrives, a page opened directly by its URL would keep
 * the raw keys (for example `landing_config.cta_position_options.top`).
 * The plugin calls `onLoad` even when a bundle fails to load (it falls back to the
 * fallback language), so the app is always mounted.
 */
export function mountOnFirstLoad(mount: () => void): () => void {
	let is_mounted = false;

	return () => {
		if (is_mounted) {
			return;
		}
		is_mounted = true;
		mount();
	};
}
