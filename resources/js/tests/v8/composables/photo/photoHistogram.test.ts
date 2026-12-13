/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { ref } from "vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotoHistogram } from "@/v8/composables/photo/photoHistogram";
import { readPixels } from "@/v8/utils/imagePixels";

vi.mock("@/v8/utils/imagePixels", () => ({ readPixels: vi.fn() }));

/** Feature 132, UI-132-01 (Q-132-12 A): the histogram of the open photo, read from the image shown. */

type Photo = App.Http.Resources.Models.PhotoResource;

function photo(id: string, medium: string | null, small: string | null = null, isVideo = false): Photo {
	return {
		id,
		size_variants: { medium: medium === null ? null : { url: medium }, small: small === null ? null : { url: small } },
		precomputed: { is_video: isVideo },
	} as unknown as Photo;
}

const RED = new Uint8ClampedArray([200, 0, 0, 255]);

describe("usePhotoHistogram", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(readPixels).mockReset();
		vi.mocked(readPixels).mockResolvedValue(RED);
	});

	it("reads the medium image of the open photo, at most 512 px, while enabled", async () => {
		usePhotoStore().photo = photo("a", "/m.jpg", "/s.jpg");
		const histogram = usePhotoHistogram(ref(true));
		await flushPromises();

		expect(readPixels).toHaveBeenCalledWith("/m.jpg", 512);
		expect(histogram.value?.red[200]).toBe(1);
	});

	it("falls back to the small image, and reads nothing while disabled", async () => {
		const enabled = ref(false);
		usePhotoStore().photo = photo("a", null, "/s.jpg");
		const histogram = usePhotoHistogram(enabled);
		await flushPromises();
		expect(readPixels).not.toHaveBeenCalled();

		enabled.value = true;
		await flushPromises();
		expect(readPixels).toHaveBeenCalledWith("/s.jpg", 512);
		expect(histogram.value).not.toBeNull();
	});

	it("reads the image once the photo's details bring its URL, the photo unchanged", async () => {
		usePhotoStore().photo = photo("a", null, null);
		const histogram = usePhotoHistogram(ref(true));
		await flushPromises();
		expect(readPixels).not.toHaveBeenCalled();
		expect(histogram.value).toBeNull();

		// The v3 details tier fills the size variants of the same photo in place.
		(usePhotoStore().photo!.size_variants as { medium: { url: string } | null }).medium = { url: "/m.jpg" };
		await flushPromises();

		expect(readPixels).toHaveBeenCalledWith("/m.jpg", 512);
		expect(histogram.value?.red[200]).toBe(1);
	});

	it("has none for a video or an unreadable image", async () => {
		usePhotoStore().photo = photo("v", "/v.jpg", null, true);
		const histogram = usePhotoHistogram(ref(true));
		await flushPromises();
		expect(readPixels).not.toHaveBeenCalled();
		expect(histogram.value).toBeNull();

		vi.mocked(readPixels).mockResolvedValue(null);
		usePhotoStore().photo = photo("b", "/b.jpg");
		await flushPromises();
		expect(histogram.value).toBeNull();
	});

	it("reads each photo once, and drops a result that arrives after moving on", async () => {
		let release: (pixels: Uint8ClampedArray) => void = () => {};
		vi.mocked(readPixels).mockImplementationOnce(() => new Promise((resolve) => (release = resolve)));
		usePhotoStore().photo = photo("a", "/a.jpg");
		const histogram = usePhotoHistogram(ref(true));
		usePhotoStore().photo = photo("b", "/b.jpg");
		await flushPromises();
		release(new Uint8ClampedArray([0, 0, 9, 255]));
		await flushPromises();

		expect(histogram.value?.red[200]).toBe(1);

		usePhotoStore().photo = photo("a", "/a.jpg");
		await flushPromises();
		usePhotoStore().photo = photo("b", "/b.jpg");
		await flushPromises();
		expect(vi.mocked(readPixels).mock.calls.map(([url]) => url)).toEqual(["/a.jpg", "/b.jpg", "/a.jpg"]);
	});
});
