/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import GoBack from "@/v8/components/headers/GoBack.vue";
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import LycheeBreadcrumb from "@/v8/components/headers/LycheeBreadcrumb.vue";
import SearchHeader from "@/v8/components/headers/SearchHeader.vue";

/**
 * The navigation buttons shared by the headers (back, left menu, gallery
 * root) and the search scope reset carry a tooltip.
 */
const header = { template: '<div><slot name="title" /><slot /><slot name="right" /></div>' };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const button = { props: ["icon"], template: '<button :data-icon="icon"><slot /></button>' };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };

function mountWith<T>(component: T, props: Record<string, unknown> = {}) {
	return mount(component as Parameters<typeof mount>[0], {
		props,
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Header: header,
				UHeader: header,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Button: button,
				UButton: button,
				Icon: icon,
				UIcon: icon,
				RouterLink: true,
				GoBack: true,
				LycheeBreadcrumb: true,
			},
		},
	});
}

/** Text of the tooltip wrapping the button drawn with the given icon. */
function tooltipOf(wrapper: Pick<VueWrapper, "find">, iconName: string) {
	const control = wrapper.find(`button[data-icon="${iconName}"]`);
	expect(control.exists(), `${iconName} is rendered`).toBe(true);
	return control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip");
}

describe("Header navigation tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("gives the back button a tooltip", () => {
		const wrapper = mount(GoBack, {
			global: { mocks: { $t: (key: string) => key }, stubs: { Tooltip: tooltip, UTooltip: tooltip, Button: button, UButton: button } },
		});

		expect(tooltipOf(wrapper, "lucide:chevron-left")).toBe("gallery.menus.back");
	});

	it("gives the left menu button a tooltip", () => {
		const wrapper = mountWith(OpenLeftMenu);

		expect(tooltipOf(wrapper, "lucide:menu")).toBe("gallery.menus.menu");
	});

	it("gives the gallery root button of the breadcrumb a tooltip", () => {
		const wrapper = mountWith(LycheeBreadcrumb, { items: [], currentTitle: "Summer in Kyoto" });

		expect(tooltipOf(wrapper, "lucide:home")).toBe("left-menu.back_to_gallery");
	});

	it("gives the search scope reset a tooltip", () => {
		const wrapper = mountWith(SearchHeader, { title: "Search", scopedAlbumTitle: "Summer in Kyoto" });

		expect(tooltipOf(wrapper, "lucide:x")).toBe("gallery.search.clear_scope");
	});
});
