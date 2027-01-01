/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import type { Component } from "vue";
import UDropdownMenu from "@nuxt/ui/components/DropdownMenu.vue";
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
// Exposes the labels of the menu a dropdown opens, so a test can tell which menu a button belongs to.
const dropdown = {
	props: ["items"],
	template: '<div data-dropdown :data-items="JSON.stringify((items ?? []).flat().map((item) => item.label))"><slot /></div>',
};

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

function mountHeader(props: InstanceType<typeof AlbumHeader>["$props"] = {}, options: { dropdownMenu?: Component; attachTo?: HTMLElement } = {}) {
	const dropdownMenu = options.dropdownMenu ?? dropdown;
	return mount(AlbumHeader, {
		props,
		attachTo: options.attachTo,
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Header: header,
				UHeader: header,
				DropdownMenu: dropdownMenu,
				UDropdownMenu: dropdownMenu,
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

/**
 * The header sits outside the context menu that wraps the gallery, so the
 * "photo actions" button of the touch selection mode opens the actions of
 * the selection in a menu of its own.
 */
describe("AlbumHeader selection actions", () => {
	let wrapper: VueWrapper | undefined;

	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		document.body.innerHTML = "";
	});

	/** The entries of the menus that are open: the menu is drawn in the body, outside the header. */
	function openActions(): HTMLElement[] {
		return [...document.body.querySelectorAll<HTMLElement>('[role="menuitem"]')];
	}

	it("opens the actions of the selection from the photo actions button", () => {
		setup(true);
		wrapper = mountHeader({ selectionMenu: [[{ label: "gallery.menus.tag_all" }], [{ label: "gallery.menus.move_all" }]] });

		const menu = wrapper.find('[data-icon="lucide:ellipsis-vertical"]').element.closest("[data-dropdown]");
		expect(menu, "the photo actions button opens a menu").not.toBeNull();
		expect(menu?.getAttribute("data-items")).toBe('["gallery.menus.tag_all","gallery.menus.move_all"]');
	});

	// The real dropdown is mounted here: pressing the button and picking an action is what is tested.
	it("shows the actions once the photo actions button is pressed and runs the one picked", async () => {
		setup(true);
		const tagAll = vi.fn();
		wrapper = mountHeader(
			{ selectionMenu: [[{ label: "gallery.menus.tag_all", onSelect: tagAll }], [{ label: "gallery.menus.move_all" }]] },
			{ dropdownMenu: UDropdownMenu, attachTo: document.body },
		);
		await flushPromises();
		expect(openActions(), "no action is shown before the button is pressed").toHaveLength(0);

		await wrapper.find('[data-icon="lucide:ellipsis-vertical"]').trigger("click");
		await flushPromises();

		expect(openActions().map((action) => action.textContent?.trim())).toEqual(["gallery.menus.tag_all", "gallery.menus.move_all"]);

		openActions()[0].click();
		await flushPromises();
		expect(tagAll).toHaveBeenCalledOnce();
	});
});
