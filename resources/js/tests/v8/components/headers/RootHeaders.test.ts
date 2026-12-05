/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumsHeader from "@/v8/components/headers/AlbumsHeader.vue";
import TimelineHeader from "@/v8/components/headers/TimelineHeader.vue";
import { useAlbumsStore } from "@/stores/AlbumsState";
import { useTimelineStore } from "@/stores/TimelineState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";
import { useOrderManagementStore } from "@/stores/OrderManagement";
import { useFavouriteStore } from "@/stores/FavouriteState";

/**
 * Every icon button of the gallery root and timeline headers carries a tooltip,
 * named like the matching entry of the mobile menu.
 */
const touch = vi.hoisted(() => ({ value: false }));
vi.mock("@/utils/keybindings-utils", async (importOriginal) => ({
	...(await importOriginal<typeof import("@/utils/keybindings-utils")>()),
	isTouchDevice: () => touch.value,
}));
vi.mock("@/v8/composables/usePanelShortcuts", () => ({ definePanelShortcuts: () => {} }));
vi.mock("vue-router", async (importOriginal) => ({
	...(await importOriginal<typeof import("vue-router")>()),
	useRouter: () => ({ push: () => {} }),
}));

const header = { template: '<div><slot name="left" /><slot /><slot name="right" /></div>' };
const passthrough = { template: "<div><slot /></div>" };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const button = { props: ["icon"], template: '<button :data-icon="icon"><slot /></button>' };

const rootConfig = {
	header_image_url: "",
	is_search_accessible: true,
	show_keybinding_help_button: true,
} as unknown as App.Http.Resources.GalleryConfigs.RootConfig;
const rootRights = { can_upload: true, can_see_live_metrics: true } as App.Http.Resources.Rights.RootAlbumRightsResource;

function setupShared() {
	const lycheeStore = useLycheeStateStore();
	lycheeStore.is_init = true;
	lycheeStore.is_favourite_enabled = true;
	lycheeStore.is_live_metrics_enabled = true;
	useUserStore().user = { id: 1 } as unknown as App.Http.Resources.Models.UserResource;
	useFavouriteStore().photos = [{ id: "p1" }] as App.Http.Resources.Models.PhotoResource[];
}

function mountWith<T>(component: T, props: Record<string, unknown> = {}) {
	return mount(component as Parameters<typeof mount>[0], {
		props,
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
				OpenLeftMenu: true,
				BackLinkButton: true,
				ImportFromLink: true,
				ImportFromServer: true,
				DropBox: true,
			},
		},
	});
}

/** Text of the tooltip wrapping the button drawn with the given icon. */
function tooltipOf(wrapper: ReturnType<typeof mountWith>, iconName: string) {
	const control = wrapper.find(`[data-icon="${iconName}"]`);
	expect(control.exists(), `${iconName} is rendered`).toBe(true);
	return control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip");
}

describe("Root header tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		touch.value = false;
		// The help button only shows on screens wider than 800px.
		Object.defineProperty(document.body, "scrollWidth", { value: 1024, configurable: true });
	});

	afterEach(() => {
		Reflect.deleteProperty(document.body, "scrollWidth");
	});

	it("gives every button of the gallery root header a tooltip", () => {
		setupShared();
		useLycheeStateStore().album_view_mode = "grid";
		const albumsStore = useAlbumsStore();
		albumsStore.rootConfig = rootConfig;
		albumsStore.rootRights = rootRights;
		useOrderManagementStore().order = { status: "pending", items: [{ id: 1 }] } as unknown as App.Http.Resources.Shop.OrderResource;
		const wrapper = mountWith(AlbumsHeader, { title: "Lychee" });

		expect(tooltipOf(wrapper, "lucide:shopping-cart")).toBe("gallery.menus.basket");
		expect(tooltipOf(wrapper, "lucide:heart")).toBe("gallery.menus.favourites");
		expect(tooltipOf(wrapper, "lucide:list")).toBe("gallery.menus.view_list");
		expect(tooltipOf(wrapper, "lucide:search")).toBe("gallery.menus.search");
		expect(tooltipOf(wrapper, "lucide:bell")).toBe("gallery.menus.metrics");
		expect(tooltipOf(wrapper, "lucide:circle-help")).toBe("gallery.menus.help");
		expect(tooltipOf(wrapper, "lucide:plus")).toBe("gallery.menus.add");
		expect(tooltipOf(wrapper, "lucide:chevrons-down")).toBe("gallery.menus.more");
	});

	it("gives the touch-only sensitive albums toggle of the gallery root header a tooltip", () => {
		touch.value = true;
		setupShared();
		const lycheeStore = useLycheeStateStore();
		lycheeStore.album_view_mode = "list";
		lycheeStore.are_nsfw_visible = true;
		const albumsStore = useAlbumsStore();
		albumsStore.rootConfig = rootConfig;
		albumsStore.rootRights = rootRights;
		albumsStore.albums = [{ id: "a1", is_nsfw: true }] as App.Http.Resources.Models.ThumbAlbumResource[];
		const wrapper = mountWith(AlbumsHeader, { title: "Lychee" });

		expect(tooltipOf(wrapper, "lucide:layout-grid")).toBe("gallery.menus.view_grid");
		expect(tooltipOf(wrapper, "lucide:eye-off")).toBe("gallery.menus.hide_nsfw");
	});

	it("gives every button of the timeline header a tooltip", () => {
		setupShared();
		const timelineStore = useTimelineStore();
		timelineStore.rootConfig = rootConfig;
		timelineStore.rootRights = rootRights;
		const wrapper = mountWith(TimelineHeader);

		expect(tooltipOf(wrapper, "lucide:heart")).toBe("gallery.menus.favourites");
		expect(tooltipOf(wrapper, "lucide:search")).toBe("gallery.menus.search");
		expect(tooltipOf(wrapper, "lucide:bell")).toBe("gallery.menus.metrics");
		expect(tooltipOf(wrapper, "lucide:circle-help")).toBe("gallery.menus.help");
		expect(tooltipOf(wrapper, "lucide:plus")).toBe("gallery.menus.add");
		expect(tooltipOf(wrapper, "lucide:chevrons-down")).toBe("gallery.menus.more");
	});
});
