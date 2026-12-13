/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { ref } from "vue";
import PhotoRatingOverlay from "@/v8/components/gallery/photoModule/PhotoRatingOverlay.vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

/**
 * Feature 129, Q-129-40, UI-129-10: the colour buttons of the photo view sit
 * right of the star rating, alone and centred without stars, never on videos.
 */
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({}) }));
vi.mock("@/composables/photo/useRating", () => ({ useRating: () => ({ loading: ref(false), handleRatingClick: vi.fn() }) }));

type Photo = App.Http.Resources.Models.PhotoResource;

const slot = { template: "<div><slot /></div>" };

let wrapper: VueWrapper | undefined;

function openPhoto(values: Record<string, unknown> = {}, isVideo = false) {
	usePhotoStore().photo = {
		id: "p1",
		colour_label: null,
		rating: { rating_user: 3, rating_avg: 3, rating_count: 1 },
		precomputed: { is_video: isVideo, is_raw: false, is_livephoto: false, is_360: false },
		size_variants: { medium: null, original: null },
		...values,
	} as unknown as Photo;
}

function mountOverlay(canCull = true) {
	wrapper = mount(PhotoRatingOverlay, {
		props: { canCull },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { UTooltip: slot, Tooltip: slot, Rating: true, StarRow: true },
		},
	});
	return wrapper;
}

function colours(overlay: VueWrapper) {
	return overlay.find('[data-testid="colour-labels"]');
}

function colourButton(overlay: VueWrapper, colour: App.Enum.ColourLabel) {
	return overlay.find(`button[aria-label="gallery.menus.label_${colour}"]`);
}

describe("PhotoRatingOverlay colour buttons (Feature 129, UI-129-10)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().rating_photo_view_mode = "always";
		useUserStore().user = { id: 1 } as unknown as App.Http.Resources.Models.UserResource;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	// Feature 132, FR-132-17: five colours with purple.
	it("puts the five colours right of the stars", () => {
		openPhoto();
		const overlay = mountOverlay();

		expect(overlay.findComponent({ name: "Rating" }).exists()).toBe(true);
		expect(colours(overlay).findAll("button")).toHaveLength(5);
		expect(colours(overlay).classes()).toEqual(expect.arrayContaining(["absolute", "left-full"]));
	});

	it("shows the colours alone, centred, when the photo has no rating", () => {
		openPhoto({ rating: null });
		const overlay = mountOverlay();

		expect(overlay.findComponent({ name: "Rating" }).exists()).toBe(false);
		expect(colours(overlay).findAll("button")).toHaveLength(5);
		expect(colours(overlay).classes()).not.toContain("left-full");
	});

	it("shows the colours alone when the photo view never shows ratings", () => {
		openPhoto();
		useLycheeStateStore().rating_photo_view_mode = "never";
		const overlay = mountOverlay();

		expect(overlay.findComponent({ name: "Rating" }).exists()).toBe(false);
		expect(colours(overlay).exists()).toBe(true);
	});

	it("offers no colour on a video", () => {
		openPhoto({ rating: null }, true);

		expect(colours(mountOverlay()).exists()).toBe(false);
	});

	it("offers no colour without the cull right", () => {
		openPhoto();
		const overlay = mountOverlay(false);

		expect(colours(overlay).exists()).toBe(false);
		expect(overlay.findComponent({ name: "Rating" }).exists()).toBe(true);
	});

	it("sets a colour, and clears the active one", async () => {
		openPhoto({ colour_label: "red" });
		const overlay = mountOverlay();

		expect(colourButton(overlay, "red").attributes("aria-pressed")).toBe("true");
		await colourButton(overlay, "blue").trigger("click");
		await colourButton(overlay, "red").trigger("click");

		expect(overlay.emitted("setColourLabel")).toEqual([["blue"], [null]]);
	});
});
