/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { defineStore } from "pinia";
import { ref } from "vue";

/** A value that names a site image file (Feature 146, FR-146-03), not a photo ID or a URL. */
export function isSiteImage(value: string): boolean {
	return value.startsWith("site:");
}

/**
 * The URL of every site image marker the page knows (Feature 146, FR-146-08, FR-146-09): from an upload,
 * and from the `preview_url` of the settings the page loads, so a marker copied from another setting resolves too.
 */
export const useSiteImagesStore = defineStore("site-images-store", () => {
	const urls = ref<Record<string, string>>({});

	function rememberConfigs(categories: App.Http.Resources.Models.ConfigCategoryResource[]): void {
		for (const config of categories.flatMap((c) => c.configs)) {
			if (config.preview_url) {
				urls.value[config.value] = config.preview_url;
			}
		}
	}

	return { urls, rememberConfigs };
});
