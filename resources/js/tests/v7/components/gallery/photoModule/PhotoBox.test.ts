/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoBox from "@/v7/components/gallery/photoModule/PhotoBox.vue";
import PhotoFacesService from "@/services/photo-faces-service";
import PhotoNsfwDetectionsService from "@/services/photo-nsfw-detections-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { usePhotoStore } from "@/stores/PhotoState";

/**
 * The v7 photo view draws no face or NSFW overlay: with both classifiers on and
 * a photo that has faces, nothing is fetched for an overlay and none is shown.
 */
vi.mock("livephotoskit", () => ({ augmentElementAsPlayer: vi.fn() }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/photo-faces-service", () => ({
	default: {
		getPhotoFaces: vi.fn(() =>
			Promise.resolve({
				data: {
					faces: [{ id: "f1", x: 0.1, y: 0.1, width: 0.2, height: 0.2, is_dismissed: false, person_id: null, person_name: null }],
					hidden_face_count: 0,
				},
			}),
		),
	},
}));
vi.mock("@/services/photo-nsfw-detections-service", () => ({
	default: {
		getPhotoNsfwDetections: vi.fn(() => Promise.resolve({ data: { detections: [], image_width: 100, image_height: 100 } })),
	},
}));

let wrapper: VueWrapper | undefined;

describe("v7 PhotoBox overlays", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.clearAllMocks();

		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_face_recognition_enabled = true;
		lycheeStore.is_nsfw_classifier_enabled = true;
		lycheeStore.nsfw_overlay_mode = "all";

		usePhotoStore().photo = {
			id: "p1",
			title: "Photo 1",
			face_count: 1,
			precomputed: { is_video: false, is_raw: false, is_livephoto: false, is_360: false },
			size_variants: {
				medium: { url: "/medium.jpg", width: 100, height: 100 },
				medium2x: null,
				original: { url: "/original.jpg", width: 200, height: 200 },
			},
		} as unknown as App.Http.Resources.Models.PhotoResource;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	it("fetches no faces or NSFW detections for an overlay", async () => {
		wrapper = mount(PhotoBox, { global: { mocks: { $t: (key: string) => key } } });
		await flushPromises();

		expect(PhotoFacesService.getPhotoFaces).not.toHaveBeenCalled();
		expect(PhotoNsfwDetectionsService.getPhotoNsfwDetections).not.toHaveBeenCalled();
	});

	it("renders neither overlay", async () => {
		wrapper = mount(PhotoBox, { global: { mocks: { $t: (key: string) => key } } });
		await flushPromises();

		expect(wrapper.findComponent({ name: "FaceOverlay" }).exists()).toBe(false);
		expect(wrapper.findComponent({ name: "NsfwDetectionOverlay" }).exists()).toBe(false);
	});
});
