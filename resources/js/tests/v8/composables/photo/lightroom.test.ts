/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { useLightroomControls } from "@/v8/composables/photo/lightroom";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

type Photo = App.Http.Resources.Models.PhotoResource;

function photo(owner_id: number, has_lightroom_edit: boolean): Photo {
	return { id: `p${owner_id}`, owner_id, has_lightroom_edit } as unknown as Photo;
}

/** Feature 132, FR-132-13, S-132-38: the photos whose edit the open drawer may load ahead. */
describe("useLightroomControls().hasVisibleEdit", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useUserStore().user = { id: 1, may_administrate: false } as App.Http.Resources.Models.UserResource;
	});

	it("in a smart album at level owner, takes only the user's own photos that have an edit", () => {
		useAlbumStore().smartAlbum = { rights: { can_see_lightroom: true } } as unknown as App.Http.Resources.Models.HeadSmartAlbumResource;
		useLycheeStateStore().lightroom_visibility = "owner";
		const { hasVisibleEdit } = useLightroomControls();

		expect(hasVisibleEdit(photo(1, true))).toBe(true);
		expect(hasVisibleEdit(photo(2, true))).toBe(false);
		expect(hasVisibleEdit(photo(1, false))).toBe(false);
	});

	it("in a smart album at level authenticated, takes every photo that has an edit", () => {
		useAlbumStore().smartAlbum = { rights: { can_see_lightroom: true } } as unknown as App.Http.Resources.Models.HeadSmartAlbumResource;
		useLycheeStateStore().lightroom_visibility = "authenticated";
		const { hasVisibleEdit } = useLightroomControls();

		expect(hasVisibleEdit(photo(2, true))).toBe(true);
	});

	it("takes nothing without the album's right to see edits", () => {
		useAlbumStore().modelAlbum = { owner_id: 1, rights: { can_see_lightroom: false } } as unknown as App.Http.Resources.Models.HeadAlbumResource;
		const { hasVisibleEdit } = useLightroomControls();

		expect(hasVisibleEdit(photo(1, true))).toBe(false);
	});
});
