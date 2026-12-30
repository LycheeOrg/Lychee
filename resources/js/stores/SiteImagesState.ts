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

	/**
	 * The thumbnail of a site image key in All settings (FR-146-07): the saved image (its fresh URL first, a private S3 link
	 * expires), an upload, or a URL or path such as `dist/cat.webp`, resolved by the page's `<base>`; a photo ID has no `/`.
	 */
	function preview(value: string, config: App.Http.Resources.Models.ConfigResource): string | null {
		return (
			(value === config.value ? config.preview_url : null) ?? urls.value[value] ?? (!isSiteImage(value) && value.includes("/") ? value : null)
		);
	}

	return { urls, rememberConfigs, preview };
});
