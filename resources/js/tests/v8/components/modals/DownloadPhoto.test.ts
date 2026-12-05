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

/**
 * A viewer without full-photo access receives `is_livephoto = false`, so the
 * download modal offers no live video entry (Feature 121, FR-121-03, S-121-09).
 */
vi.mock("vue-router", () => ({ useRouter: () => ({ currentRoute: { value: { params: {} } } }) }));
vi.mock("@/services/photo-service", () => ({ default: { download: vi.fn(), getChunkCount: vi.fn(), downloadChunk: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));

const modal = { props: ["open"], template: '<div><slot name="body" /><slot name="footer" /></div>' };
const button = { template: "<button><slot /></button>" };

function mountFor(isLivephoto: boolean) {
	usePhotoStore().photo = {
		id: "p1",
		size_variants: {},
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
});
