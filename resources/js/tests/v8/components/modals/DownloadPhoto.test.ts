/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import DownloadPhoto from "@/v8/components/modals/DownloadPhoto.vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/**
 * A viewer without full-photo access receives `is_livephoto = false`, so the
 * download modal offers no live video entry (Feature 121, FR-121-03, S-121-09).
 */
vi.mock("vue-router", () => ({ useRouter: () => ({ currentRoute: { value: { params: {} } } }) }));
vi.mock("@/services/photo-service", () => ({ default: { download: vi.fn(), getChunkCount: vi.fn(), downloadChunk: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));

const modal = { props: ["open"], template: '<div><slot name="body" /><slot name="footer" /></div>' };
const button = { template: "<button><slot /></button>" };

/** The `live` entry of `size_variants`, as a viewer with full-photo access receives it (Feature 137, FR-137-10). */
const LIVE_VARIANT = { type: 9, locale: "Live video", url: "live.mov", width: 4032, height: 3024, filesize: "2 MB" };

function mountFor(isLivephoto: boolean, sizeVariants: Record<string, unknown> = {}) {
	usePhotoStore().photo = {
		id: "p1",
		size_variants: sizeVariants,
		precomputed: { is_video: false, is_raw: false, is_livephoto: isLivephoto, is_360: false },
		preformatted: { resolution: "4032 x 3024" },
	} as unknown as App.Http.Resources.Models.PhotoResource;

	return mount(DownloadPhoto, {
		props: { open: true },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { UModal: modal, Modal: modal, UButton: button, Button: button, UIcon: true, Icon: true },
		},
	});
}

describe("DownloadPhoto: live video entry", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("offers the live video to a viewer who receives it", () => {
		expect(mountFor(true).text()).toContain("gallery.live_video");
	});

	it("offers no live video to a viewer without full-photo access", () => {
		expect(mountFor(false).text()).not.toContain("gallery.live_video");
	});

	it("offers it once: its size variant is not listed among the sizes (Feature 137, UI-137-01, S-137-20)", () => {
		const entries = mountFor(true, { live: LIVE_VARIANT })
			.findAll("button")
			.filter((entry) => /live.video/i.test(entry.text()));

		expect(entries).toHaveLength(1);
		expect(entries[0].text()).toContain("gallery.live_video");
	});
});

/**
 * With `download_follows_full_photo_access` on, the original of a downgraded photo comes without url:
 * the modal hides it, and keeps one Download button when no smaller size is left.
 */
function mountCapped(isFollowingFullPhotoAccess: boolean, isMediumDownloadEnabled: boolean) {
	const lychee_state = useLycheeStateStore();
	lychee_state.is_download_following_full_photo_access = isFollowingFullPhotoAccess;
	lychee_state.is_raw_download_enabled = false;
	lychee_state.is_medium2x_download_enabled = false;
	lychee_state.is_medium_download_enabled = isMediumDownloadEnabled;
	lychee_state.is_small2x_download_enabled = false;
	lychee_state.is_small_download_enabled = false;
	lychee_state.is_thum2x_download_enabled = false;
	lychee_state.is_thumb_download_enabled = false;

	usePhotoStore().photo = {
		id: "p1",
		size_variants: {
			original: { type: 1, locale: "Original", url: null, width: 4032, height: 3024, filesize: "4 MB" },
			medium: { type: 3, locale: "Medium", url: "medium.jpg", width: 1440, height: 1080, filesize: "300 KB" },
		},
		precomputed: { is_video: false, is_raw: false, is_livephoto: false, is_360: false },
		preformatted: { resolution: "4032 x 3024" },
	} as unknown as App.Http.Resources.Models.PhotoResource;

	return mount(DownloadPhoto, {
		props: { open: true },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { UModal: modal, Modal: modal, UButton: button, Button: button, UIcon: true, Icon: true },
		},
	});
}

describe("DownloadPhoto: downloads following the full photo access", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("offers the original when downloads serve originals", () => {
		const text = mountCapped(false, false).text();
		expect(text).toContain("Original");
		expect(text).not.toContain("gallery.menus.download");
	});

	it("hides the original and offers the medium size", () => {
		const text = mountCapped(true, true).text();
		expect(text).not.toContain("Original");
		expect(text).toContain("Medium");
		expect(text).not.toContain("gallery.menus.download");
	});

	it("keeps one Download button when every smaller size is turned off", () => {
		const text = mountCapped(true, false).text();
		expect(text).not.toContain("Original");
		expect(text).toContain("gallery.menus.download");
	});
});
