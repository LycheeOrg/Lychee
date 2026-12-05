/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumHeader from "@/v8/components/headers/AlbumHeader.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useOrderManagementStore } from "@/stores/OrderManagement";
import { useFavouriteStore } from "@/stores/FavouriteState";

/**
 * Every icon button on the right of the album header carries a tooltip.
 */
vi.mock("@/v8/composables/album/albumDateScrubberState", async () => {
	const { ref } = await import("vue");
	return { useAlbumDateScrubberState: () => ({ isAvailable: ref(true), isHidden: ref(false), toggleHidden: () => {} }) };
});

// The selection mode buttons only render on touch devices.
vi.mock("@/utils/keybindings-utils", async (importOriginal) => ({
	...(await importOriginal<typeof import("@/utils/keybindings-utils")>()),
	isTouchDevice: () => true,
}));

const header = { template: '<div><slot name="title" /><slot /><slot name="right" /></div>' };
const passthrough = { template: "<div><slot /></div>" };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const button = { props: ["icon"], template: '<button :data-icon="icon"><slot /></button>' };

function setup(touchSelectMode: boolean) {
	const lycheeStore = useLycheeStateStore();
	lycheeStore.is_init = true;
	lycheeStore.is_se_enabled = true;
	lycheeStore.is_favourite_enabled = true;
	const albumStore = useAlbumStore();
	albumStore.modelAlbum = {
		id: "a1",
		title: "Summer in Kyoto",
		rights: { can_edit: true, can_upload: true, can_download: true },
	} as unknown as App.Http.Resources.Models.HeadAlbumResource;
	albumStore.config = { is_search_accessible: true } as App.Http.Resources.GalleryConfigs.AlbumConfig;
	useOrderManagementStore().order = { status: "pending", items: [{ id: 1 }] } as unknown as App.Http.Resources.Shop.OrderResource;
	useFavouriteStore().photos = [{ id: "p1" }] as App.Http.Resources.Models.PhotoResource[];
	const togglableStore = useTogglablesStateStore();
	togglableStore.is_touch_select_mode = touchSelectMode;
	togglableStore.selectedPhotosIds = touchSelectMode ? ["p1"] : [];
}

function mountHeader() {
	return mount(AlbumHeader, {
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Header: header,
				UHeader: header,
				DropdownMenu: passthrough,
				UDropdownMenu: passthrough,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Button: button,
				UButton: button,
				RouterLink: passthrough,
				LycheeBreadcrumb: true,
				GoBack: true,
			},
		},
	});
}

/** Text of the tooltip wrapping the button drawn with the given icon. */
function tooltipOf(wrapper: ReturnType<typeof mountHeader>, iconName: string) {
	const control = wrapper.find(`[data-icon="${iconName}"]`);
	expect(control.exists(), `${iconName} is rendered`).toBe(true);
	return control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip");
}

describe("AlbumHeader tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("gives every button of the header a tooltip", () => {
		setup(false);
		const wrapper = mountHeader();

		expect(tooltipOf(wrapper, "lucide:square")).toBe("gallery.album.toggle_touch_select");
		expect(tooltipOf(wrapper, "lucide:copy")).toBe("gallery.album.copy_highlighted_names");
		expect(tooltipOf(wrapper, "lucide:shopping-cart")).toBe("gallery.menus.basket");
		expect(tooltipOf(wrapper, "lucide:heart")).toBe("gallery.menus.favourites");
		expect(tooltipOf(wrapper, "lucide:calendar-range")).toBe("gallery.album.date_scrubber.toggle");
		expect(tooltipOf(wrapper, "lucide:search")).toBe("gallery.menus.search");
		expect(tooltipOf(wrapper, "lucide:plus")).toBe("gallery.menus.add");
		expect(tooltipOf(wrapper, "lucide:settings")).toBe("gallery.album.edit_title");
	});

	it("gives the selection mode buttons a tooltip", () => {
		setup(true);
		const wrapper = mountHeader();

		expect(tooltipOf(wrapper, "lucide:ellipsis-vertical")).toBe("gallery.album.photo_actions");
		expect(tooltipOf(wrapper, "lucide:check-square")).toBe("gallery.album.toggle_touch_select");
	});
});
