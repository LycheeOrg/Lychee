/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoHeader from "@/v8/components/headers/PhotoHeader.vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/**
 * The photo header shares the photo with a button just before the QR
 * button, under the album share gate.
 */
vi.mock("@/composables/useGlobalRights", async () => {
	const { ref } = await import("vue");
	return { useGlobalRights: () => ({ rights: ref(undefined) }) };
});
vi.mock("@/v8/icons", () => ({ FILL_OVERRIDE_CLASS: "" }));

const header = { template: '<div><slot name="left" /><slot name="right" /></div>' };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const button = { props: ["icon"], template: '<button :data-icon="icon"><slot /></button>' };
const dialog = {
	props: ["open", "title", "license"],
	template: '<div :data-dialog="$options.name" :data-open="String(open)" :data-title="title" :data-license="license" />',
};

function setup(canShare: boolean | undefined, isShareCardEnabled: boolean = true) {
	usePhotoStore().photo = {
		id: "p1",
		title: "Photo 1",
		is_highlighted: false,
		precomputed: { is_video: false, is_raw: false, is_livephoto: false, is_360: false },
		size_variants: { medium: null, original: null },
		preformatted: { license: "CC BY 4.0" },
	} as unknown as App.Http.Resources.Models.PhotoResource;
	if (canShare !== undefined) {
		useAlbumStore().modelAlbum = { id: "a1", rights: { can_share: canShare } } as App.Http.Resources.Models.HeadAlbumResource;
	}
	useLycheeStateStore().is_photo_share_card_enabled = isShareCardEnabled;
}

function mountHeader() {
	return mount(PhotoHeader, {
		props: { canDelete: false },
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve as `Header`, `Tooltip` and `Button`, so both names are stubbed.
			stubs: {
				Header: header,
				UHeader: header,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Button: button,
				UButton: button,
				GoBack: true,
				DownloadPhoto: true,
				ShareDialog: { ...dialog, name: "ShareDialog" },
				ShareCard: { ...dialog, name: "ShareCard" },
			},
		},
	});
}

function icons(wrapper: ReturnType<typeof mountHeader>): (string | undefined)[] {
	return wrapper.findAll("button").map((b) => b.attributes("data-icon"));
}

describe("PhotoHeader share button", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("shows the share button just before the QR button and opens the share dialog for the photo", async () => {
		setup(true);
		const wrapper = mountHeader();

		const all = icons(wrapper);
		expect(all.indexOf("lucide:share-2")).toBeGreaterThan(-1);
		expect(all.indexOf("lucide:qr-code")).toBe(all.indexOf("lucide:share-2") + 1);
		expect(wrapper.find('[data-tooltip="gallery.photo.actions.share"]').exists()).toBe(true);

		const shareDialog = wrapper.find('[data-dialog="ShareDialog"]');
		expect(shareDialog.attributes("data-title")).toBe("Photo 1");
		expect(shareDialog.attributes("data-open")).toBe("false");

		await wrapper.find('[data-icon="lucide:share-2"]').trigger("click");

		expect(wrapper.find('[data-dialog="ShareDialog"]').attributes("data-open")).toBe("true");
		expect(wrapper.find('[data-dialog="ShareCard"]').attributes("data-open")).toBe("false");
	});

	it("hides the share button when the album cannot be shared", () => {
		setup(false);
		const wrapper = mountHeader();

		expect(icons(wrapper)).not.toContain("lucide:share-2");
		expect(icons(wrapper)).toContain("lucide:qr-code");
	});

	it("hides the share button when no album rights are loaded", () => {
		setup(undefined);
		const wrapper = mountHeader();

		expect(icons(wrapper)).not.toContain("lucide:share-2");
	});

	it("keeps the QR button behind its own setting", () => {
		setup(true, false);
		const wrapper = mountHeader();

		expect(icons(wrapper)).toContain("lucide:share-2");
		expect(icons(wrapper)).not.toContain("lucide:qr-code");
	});

	it("gives the share card the photo title and license", () => {
		setup(true);
		const wrapper = mountHeader();

		const card = wrapper.find('[data-dialog="ShareCard"]');
		expect(card.attributes("data-title")).toBe("Photo 1");
		expect(card.attributes("data-license")).toBe("CC BY 4.0");
	});
});
