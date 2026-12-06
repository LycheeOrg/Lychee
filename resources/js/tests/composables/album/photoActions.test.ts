/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { ref } from "vue";
import PhotoService from "@/services/photo-service";
import AlbumService from "@/services/album-service";
import { usePhotoActions } from "@/composables/album/photoActions";
import { usePhotoStore } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";

vi.mock("@/services/photo-service", () => ({ default: { setAsCover: vi.fn(), highlight: vi.fn(() => Promise.resolve({})) } }));
vi.mock("@/services/album-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

/** Resolves the pending cover request on demand. */
let answer: () => void = () => {};

function headAlbum(id: string, cover_id: string | null) {
	return { id, cover_id, editable: { cover_id } } as unknown as App.Http.Resources.Models.HeadAlbumResource;
}

function setAlbumCover(albumId: string) {
	const toast = { add: vi.fn() };
	const { setAlbumCover } = usePhotoActions(usePhotoStore(), ref(albumId), toast, useLycheeStateStore());
	setAlbumCover();
	return toast;
}

describe("usePhotoActions setAlbumCover", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.clearAllMocks();
		vi.mocked(PhotoService.setAsCover).mockImplementation(
			() =>
				new Promise((resolve) => {
					answer = () => resolve({} as never);
				}),
		);
		usePhotoStore().photo = { id: "p1" } as App.Http.Resources.Models.PhotoResource;
	});

	it("sets the open photo as cover of its album", async () => {
		useAlbumStore().modelAlbum = headAlbum("a1", "other");
		const toast = setAlbumCover("a1");

		answer();
		await vi.waitFor(() => expect(toast.add).toHaveBeenCalled());

		expect(PhotoService.setAsCover).toHaveBeenCalledWith("p1", "a1");
		expect(useAlbumStore().modelAlbum?.cover_id).toBe("p1");
		expect(useAlbumStore().modelAlbum?.editable?.cover_id).toBe("p1");
		expect(AlbumService.clearCache).toHaveBeenCalledWith("a1");
	});

	it("removes the cover the photo already is", async () => {
		useAlbumStore().modelAlbum = headAlbum("a1", "p1");
		const toast = setAlbumCover("a1");

		answer();
		await vi.waitFor(() => expect(toast.add).toHaveBeenCalled());

		expect(useAlbumStore().modelAlbum?.cover_id).toBeNull();
	});

	it("sets the cover of a tag album", async () => {
		useAlbumStore().tagAlbum = headAlbum("t1", null) as unknown as App.Http.Resources.Models.HeadTagAlbumResource;
		const toast = setAlbumCover("t1");

		answer();
		await vi.waitFor(() => expect(toast.add).toHaveBeenCalled());

		expect(useAlbumStore().tagAlbum?.cover_id).toBe("p1");
	});

	it("leaves another album opened meanwhile alone, and still clears the requested one's cache", async () => {
		useAlbumStore().modelAlbum = headAlbum("a1", null);
		const toast = setAlbumCover("a1");

		useAlbumStore().modelAlbum = headAlbum("b1", "b-cover");
		answer();
		await vi.waitFor(() => expect(toast.add).toHaveBeenCalled());

		expect(useAlbumStore().modelAlbum?.cover_id).toBe("b-cover");
		expect(useAlbumStore().modelAlbum?.editable?.cover_id).toBe("b-cover");
		expect(AlbumService.clearCache).toHaveBeenCalledWith("a1");
	});
});

describe("usePhotoActions toggleHighlight (Feature 129, FR-129-01, FR-129-19)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.clearAllMocks();
	});

	it("highlights the open photo in its album, as v7 and v8 both do", async () => {
		const photo = { id: "p1", is_highlighted: false } as App.Http.Resources.Models.PhotoResource;
		usePhotoStore().photo = photo;
		const { toggleHighlight } = usePhotoActions(usePhotoStore(), ref("a1"), { add: vi.fn() }, useLycheeStateStore());

		toggleHighlight();
		await vi.waitFor(() => expect(usePhotoStore().photo?.is_highlighted).toBe(true));

		expect(PhotoService.highlight).toHaveBeenCalledWith("a1", ["p1"], true);
		expect(AlbumService.clearCache).toHaveBeenCalledWith("a1");
	});

	it("does nothing outside a regular album", () => {
		usePhotoStore().photo = { id: "p1", is_highlighted: false } as App.Http.Resources.Models.PhotoResource;
		const { toggleHighlight } = usePhotoActions(usePhotoStore(), ref(undefined), { add: vi.fn() }, useLycheeStateStore());

		toggleHighlight();

		expect(PhotoService.highlight).not.toHaveBeenCalled();
	});
});
