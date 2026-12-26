/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumHero from "@/v8/components/gallery/albumModule/AlbumHero.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useAlbumsStore } from "@/stores/AlbumsState";

/**
 * The album hero row opens the album share card from a QR button, under
 * the share gate, and every icon button in the row carries a tooltip.
 */
vi.mock("@/composables/useGlobalRights", async () => {
	const { ref } = await import("vue");
	return { useGlobalRights: () => ({ rights: ref(undefined) }) };
});

// The show/hide sensitive albums buttons only render on touch devices.
vi.mock("@/utils/keybindings-utils", async (importOriginal) => ({
	...(await importOriginal<typeof import("@/utils/keybindings-utils")>()),
	isTouchDevice: () => true,
}));

const passthrough = { template: "<div><slot /></div>" };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };
const button = { props: ["icon"], template: '<button :data-icon="icon" />' };
const routerLink = { template: "<a><slot /></a>" };
const shareCard = {
	props: ["open", "title", "license"],
	template: '<div data-share-card :data-open="String(open)" :data-title="title" :data-license="license" />',
};

function setup(canShare: boolean, canDownload = false) {
	useLycheeStateStore().is_face_recognition_enabled = false;
	useAlbumStore().modelAlbum = {
		id: "a1",
		title: "Summer in Kyoto",
		rights: { can_share: canShare, can_download: canDownload, can_edit: false },
		policy: { is_public: false, is_password_required: false, is_link_required: false },
		statistics: null,
		preFormattedData: { url: null, license: "CC BY-SA 4.0", description: null, is_map_header: false },
	} as unknown as App.Http.Resources.Models.HeadAlbumResource;
}

function mountHero() {
	return mount(AlbumHero, {
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Card: passthrough,
				UCard: passthrough,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Icon: icon,
				UIcon: icon,
				Button: button,
				UButton: button,
				RouterLink: routerLink,
				AlbumStatistics: true,
				AlbumPeopleFilter: true,
				AlbumHeaderPanel: true,
				ShareCard: shareCard,
			},
		},
	});
}

function action(wrapper: ReturnType<typeof mountHero>, iconName: string) {
	return wrapper.findAll("a").find((a) => a.find(`[data-icon="${iconName}"]`).exists());
}

/** Text of the tooltip wrapping the control drawn with the given icon. */
function tooltipOf(wrapper: ReturnType<typeof mountHero>, iconName: string) {
	const control = wrapper.find(`[data-icon="${iconName}"]`);
	expect(control.exists(), `${iconName} is rendered`).toBe(true);
	return control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip");
}

/** Shows every button of the hero row that does not need an optional module. */
function setupFullRow(viewMode: App.Enum.AlbumLayoutType, areNsfwVisible: boolean) {
	setup(true, true);
	const lycheeStore = useLycheeStateStore();
	lycheeStore.is_se_enabled = true;
	lycheeStore.album_view_mode = viewMode;
	lycheeStore.are_nsfw_visible = areNsfwVisible;
	useUserStore().user = { id: 1 } as unknown as App.Http.Resources.Models.UserResource;
	useAlbumStore().config = { is_map_accessible: true, is_map_link_visible: true } as App.Http.Resources.GalleryConfigs.AlbumConfig;
	usePhotosStore().photos = [{ precomputed: { latitude: 35.0, longitude: 135.7 } }] as App.Http.Resources.Models.PhotoResource[];
	useAlbumsStore().albums = [{ id: "c1", is_nsfw: true }] as App.Http.Resources.Models.ThumbAlbumResource[];
}

describe("AlbumHero QR button", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("opens the album share card from the QR button next to the share button", async () => {
		setup(true);
		const wrapper = mountHero();

		const links = wrapper.findAll("a");
		const share = action(wrapper, "lucide:share-2");
		const qr = action(wrapper, "lucide:qr-code");
		expect(share).toBeDefined();
		expect(qr).toBeDefined();
		expect(links.findIndex((a) => a.element === qr!.element)).toBe(links.findIndex((a) => a.element === share!.element) + 1);
		expect(wrapper.find('[data-tooltip="gallery.album.hero.share_card"]').exists()).toBe(true);

		const card = wrapper.find("[data-share-card]");
		expect(card.attributes("data-open")).toBe("false");
		expect(card.attributes("data-title")).toBe("Summer in Kyoto");
		expect(card.attributes("data-license")).toBe("CC BY-SA 4.0");

		await qr!.trigger("click");

		expect(wrapper.find("[data-share-card]").attributes("data-open")).toBe("true");
	});

	it("hides the QR button with the share button when the album cannot be shared", () => {
		setup(false);
		const wrapper = mountHero();

		expect(action(wrapper, "lucide:share-2")).toBeUndefined();
		expect(action(wrapper, "lucide:qr-code")).toBeUndefined();
	});
});

describe("AlbumHero tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("gives every icon button of the hero row a tooltip", () => {
		setupFullRow("grid", true);
		const wrapper = mountHero();

		expect(tooltipOf(wrapper, "lucide:cloud-download")).toBe("gallery.album.hero.download");
		expect(tooltipOf(wrapper, "lucide:share-2")).toBe("gallery.album.hero.share");
		expect(tooltipOf(wrapper, "lucide:qr-code")).toBe("gallery.album.hero.share_card");
		expect(tooltipOf(wrapper, "lucide:chart-scatter")).toBe("statistics.title");
		expect(tooltipOf(wrapper, "lucide:map")).toBe("left-menu.map");
		expect(tooltipOf(wrapper, "lucide:play")).toBe("gallery.album.hero.slideshow");
		expect(tooltipOf(wrapper, "lucide:list")).toBe("gallery.menus.view_list");
		expect(tooltipOf(wrapper, "lucide:eye-off")).toBe("gallery.menus.hide_nsfw");
	});

	it("gives the alternate view and visibility toggles a tooltip", () => {
		setupFullRow("list", false);
		const wrapper = mountHero();

		expect(tooltipOf(wrapper, "lucide:layout-grid")).toBe("gallery.menus.view_grid");
		expect(tooltipOf(wrapper, "lucide:eye")).toBe("gallery.menus.show_nsfw");
	});
});

describe("AlbumHero statistics button", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("hides the statistics button in an album without photos", () => {
		setupFullRow("grid", true);
		usePhotosStore().photos = [];
		const wrapper = mountHero();

		expect(wrapper.find('[data-icon="lucide:chart-scatter"]').exists()).toBe(false);
	});

	it("points to the Supporter Edition when statistics are only previewed", () => {
		setupFullRow("grid", true);
		const lycheeStore = useLycheeStateStore();
		lycheeStore.is_se_enabled = false;
		lycheeStore.is_se_preview_enabled = true;
		const wrapper = mountHero();

		expect(wrapper.findAll('[data-icon="lucide:chart-scatter"]')).toHaveLength(1);
		expect(tooltipOf(wrapper, "lucide:chart-scatter")).toBe("gallery.album.hero.stats_only_se");
	});
});

describe("AlbumHero map button", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("shows the map button from the album config while the photo tiles carry no coordinates", () => {
		setupFullRow("grid", true);
		usePhotosStore().photos = [{ precomputed: { latitude: null, longitude: null } }] as App.Http.Resources.Models.PhotoResource[];
		const wrapper = mountHero();

		expect(tooltipOf(wrapper, "lucide:map")).toBe("left-menu.map");
	});

	it("hides the map button when the album config has no map link, even with the map enabled", () => {
		setupFullRow("grid", true);
		useAlbumStore().config = { is_map_accessible: true, is_map_link_visible: false } as App.Http.Resources.GalleryConfigs.AlbumConfig;
		const wrapper = mountHero();

		expect(wrapper.find('[data-icon="lucide:map"]').exists()).toBe(false);
	});
});
