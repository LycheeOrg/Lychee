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
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";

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

/** Text of the tooltip wrapping the button drawn with the given icon. */
function tooltipOf(wrapper: ReturnType<typeof mountHeader>, iconName: string) {
	const control = wrapper.find(`[data-icon="${iconName}"]`);
	expect(control.exists(), `${iconName} is rendered`).toBe(true);
	return control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip");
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

describe("PhotoHeader tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("gives every action button a tooltip", () => {
		setup(true);
		const photoStore = usePhotoStore();
		photoStore.photo!.size_variants.original = { url: "https://example.com/original.jpg" } as App.Http.Resources.Models.SizeVariantResource;
		useAlbumStore().modelAlbum = {
			id: "a1",
			rights: { can_share: true, can_edit: true, can_download: true, can_access_original: true, can_read_comments: true },
		} as App.Http.Resources.Models.HeadAlbumResource;
		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_slideshow_enabled = true;
		lycheeStore.is_exif_disabled = false;
		const wrapper = mountHeader();

		expect(tooltipOf(wrapper, "lucide:play")).toBe("gallery.album.hero.slideshow");
		expect(tooltipOf(wrapper, "lucide:app-window")).toBe("gallery.photo.actions.open_original");
		expect(tooltipOf(wrapper, "lucide:cloud-download")).toBe("gallery.menus.download");
		expect(tooltipOf(wrapper, "lucide:pencil")).toBe("gallery.photo.edit.edit_title");
		expect(tooltipOf(wrapper, "lucide:message-square")).toBe("comments.title_photo");
		expect(tooltipOf(wrapper, "lucide:info")).toBe("dialogs.keybindings.show_hide_meta");
		expect(tooltipOf(wrapper, "lucide:share-2")).toBe("gallery.photo.actions.share");
		expect(tooltipOf(wrapper, "lucide:qr-code")).toBe("gallery.photo.actions.share_card");
	});
});

describe("PhotoHeader comments button (Feature 133)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	function setupReader(canReadComments: boolean) {
		setup(true);
		useAlbumStore().modelAlbum = {
			id: "a1",
			rights: { can_share: true, can_read_comments: canReadComments },
		} as App.Http.Resources.Models.HeadAlbumResource;
		useLycheeStateStore().is_exif_disabled = false;
	}

	it("shows the comments button to a comment reader, just before the details button", () => {
		setupReader(true);
		const all = icons(mountHeader());

		expect(all).toContain("lucide:message-square");
		expect(all.indexOf("lucide:info")).toBe(all.indexOf("lucide:message-square") + 1);
	});

	it("opens and closes the comments, and shows when they are open", async () => {
		setupReader(true);
		const wrapper = mountHeader();
		const togglableStore = useTogglablesStateStore();
		const button = () => wrapper.find('[data-icon="lucide:message-square"]');

		expect(button().attributes("aria-pressed")).toBe("false");
		expect(button().classes()).not.toContain("text-primary");

		await button().trigger("click");

		expect(togglableStore.isCommentsOpen).toBe(true);
		expect(button().attributes("aria-pressed")).toBe("true");
		expect(button().classes()).toContain("text-primary");

		await button().trigger("click");

		expect(togglableStore.isCommentsOpen).toBe(false);
	});

	it("hides the comments button from a viewer who may not read them", () => {
		setupReader(false);

		expect(icons(mountHeader())).not.toContain("lucide:message-square");
	});
});

describe("PhotoHeader versions button (Feature 134, FR-134-18, UI-134-06)", () => {
	type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

	function version(number: number): PhotoVersion {
		return {
			size_variant_id: 100 + number,
			version: number,
			is_current: number === 0,
			width: 1,
			height: 1,
			filesize: 1,
			has_raw: false,
			thumb_url: null,
			compare_variant: "original",
		};
	}

	beforeEach(() => {
		setActivePinia(createPinia());
		setup(false);
	});

	it("is not shown while the photo has a single version, or none was read", () => {
		expect(icons(mountHeader())).not.toContain("lucide:columns-2");

		usePhotoVersionsStore().setVersions("p1", [version(0)]);
		expect(icons(mountHeader())).not.toContain("lucide:columns-2");
	});

	it("is shown for a single version when the reader may upload a version (Q-134-19 A), and opens the drawer alone", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0)], true);
		const wrapper = mountHeader();
		expect(icons(wrapper)).toContain("lucide:columns-2");

		await wrapper.find('[data-icon="lucide:columns-2"]').trigger("click");

		expect(store.is_open).toBe(true);
		expect(store.compared).toBeUndefined();
	});

	it("is not shown for the versions of another photo", () => {
		usePhotoVersionsStore().setVersions("p2", [version(0), version(1)]);

		expect(icons(mountHeader())).not.toContain("lucide:columns-2");
	});

	it("opens the versions drawer with the comparison, shows pressed, and closes both when pressed again", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0), version(1)]);
		const wrapper = mountHeader();
		expect(tooltipOf(wrapper, "lucide:columns-2")).toBe("gallery.photo.versions.title");
		const control = () => wrapper.find('[data-icon="lucide:columns-2"]');
		expect(control().attributes("aria-pressed")).toBe("false");

		await control().trigger("click");
		expect(store.is_open).toBe(true);
		expect(store.compared).toEqual({ left: 1, right: 0 });
		expect(control().attributes("aria-pressed")).toBe("true");

		await control().trigger("click");
		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();
	});
});
