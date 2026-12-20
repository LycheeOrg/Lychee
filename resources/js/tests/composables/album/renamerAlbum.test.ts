/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { nextTick, ref } from "vue";
import { useRenamerAlbum } from "@/composables/album/renamerAlbum";

function setup() {
	const isOpen = ref(false);
	const shown = ref("shown-album");
	const { renamerAlbumId, openForAlbum } = useRenamerAlbum(() => shown.value, isOpen);
	const open = () => (isOpen.value = true);
	return { isOpen, renamerAlbumId, openForAlbum, open };
}

describe("useRenamerAlbum", () => {
	it("works in the album shown when opened from the hero or the Spotlight", () => {
		const { renamerAlbumId, open } = setup();
		open();

		expect(renamerAlbumId.value).toBe("shown-album");
	});

	it("works in the right-clicked sub-album when opened from its context menu", () => {
		const { renamerAlbumId, openForAlbum, open } = setup();
		openForAlbum("sub-album", open);

		expect(renamerAlbumId.value).toBe("sub-album");
	});

	it("goes back to the album shown once closed", async () => {
		const { isOpen, renamerAlbumId, openForAlbum, open } = setup();
		openForAlbum("sub-album", open);
		await nextTick();

		isOpen.value = false;
		await nextTick();

		expect(renamerAlbumId.value).toBe("shown-album");
	});
});
