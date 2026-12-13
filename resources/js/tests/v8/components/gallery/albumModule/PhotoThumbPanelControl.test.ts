/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoThumbPanelControl from "@/v8/components/gallery/albumModule/PhotoThumbPanelControl.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { usePhotosStore } from "@/stores/PhotosState";
import { CullStatus } from "@/utils/cullStatus";

/**
 * Every control of the photo panel toolbar (tag filter, highlight filter,
 * star rating filter and layout switches) carries a tooltip.
 */
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };
const button = { props: ["icon"], template: '<button :data-icon="icon" />' };
const miniIcon = { props: ["icon"], template: '<svg :data-icon="`mini:${icon}`" />' };

function setup() {
	useLycheeStateStore().is_se_enabled = true;
	useAlbumStore().modelAlbum = {
		id: "a1",
		rights: { can_edit: true, can_see_highlight: true },
	} as unknown as App.Http.Resources.Models.HeadAlbumResource;
	usePhotosStore().photos = [{ rating: { rating_user: 4 } }] as App.Http.Resources.Models.PhotoResource[];
}

function mountControl(options: { attachTo?: HTMLElement } = {}) {
	return mount(PhotoThumbPanelControl, {
		...options,
		global: {
			mocks: { $t: (key: string, params?: { n?: string }) => (params?.n === undefined ? key : `${key}|${params.n}`) },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Tooltip: tooltip,
				UTooltip: tooltip,
				Icon: icon,
				UIcon: icon,
				Button: button,
				UButton: button,
				MiniIcon: miniIcon,
			},
		},
	});
}

/** Texts of the tooltips wrapping the controls drawn with the given icon, in order. */
function tooltipsOf(wrapper: ReturnType<typeof mountControl>, iconName: string) {
	const controls = wrapper.findAll(`[data-icon="${iconName}"]`);
	expect(controls.length, `${iconName} is rendered`).toBeGreaterThan(0);
	return controls.map((control) => control.element.closest("[data-tooltip]")?.getAttribute("data-tooltip"));
}

describe("PhotoThumbPanelControl tooltips", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("gives the tag and highlight filters a tooltip", () => {
		setup();
		const wrapper = mountControl();

		expect(tooltipsOf(wrapper, "lucide:tag")).toEqual(["gallery.filter.by_tags"]);
		expect(tooltipsOf(wrapper, "lucide:flag")).toEqual(["gallery.album.show_highlighted"]);
	});

	it("gives each star of the rating filter its own tooltip", () => {
		setup();
		const wrapper = mountControl();

		expect(tooltipsOf(wrapper, "lucide:star")).toEqual([1, 2, 3, 4, 5].map((n) => `gallery.filter.n_stars_or_higher|${n}`));
	});

	it("keeps arrow-key navigation between the stars inside their tooltips", async () => {
		setup();
		const wrapper = mountControl({ attachTo: document.body });
		const stars = wrapper.findAll('button[type="button"]');
		expect(stars).toHaveLength(5);

		await stars[0].trigger("keydown", { key: "ArrowRight" });
		expect(document.activeElement).toBe(stars[1].element);

		await stars[1].trigger("keydown", { key: "ArrowLeft" });
		expect(document.activeElement).toBe(stars[0].element);

		wrapper.unmount();
	});

	it("gives every layout switch a tooltip", () => {
		setup();
		const wrapper = mountControl();

		expect(tooltipsOf(wrapper, "mini:squares")).toEqual(["gallery.layout.squares"]);
		expect(tooltipsOf(wrapper, "mini:justified")).toEqual(["gallery.layout.justified"]);
		expect(tooltipsOf(wrapper, "mini:masonry")).toEqual(["gallery.layout.masonry"]);
		expect(tooltipsOf(wrapper, "mini:grid")).toEqual(["gallery.layout.grid"]);
		expect(tooltipsOf(wrapper, "mini:list")).toEqual(["gallery.layout.list"]);
	});
});

describe("PhotoThumbPanelControl highlighted filter (Feature 129, Q-129-37)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("follows can_see_highlight, not the edit or highlight right", () => {
		setup();
		useAlbumStore().modelAlbum = {
			id: "a1",
			rights: { can_edit: true, can_highlight: true, can_see_highlight: false },
		} as unknown as App.Http.Resources.Models.HeadAlbumResource;
		expect(mountControl().find('[data-icon="lucide:flag"]').exists()).toBe(false);
	});
});

describe("PhotoThumbPanelControl culling filters (Feature 129, FR-129-11, FR-129-18)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	function withCulling(hidesRejected: boolean, isPro = true) {
		setup();
		useLycheeStateStore().is_pro_enabled = isPro;
		usePhotosStore().setPhotos(
			[
				{ id: "p", rating: null, colour_label: "red", cull_status: CullStatus.PICKED },
				{ id: "x", rating: null, colour_label: null, cull_status: CullStatus.REJECTED },
			] as unknown as App.Http.Resources.Models.PhotoResource[],
			false,
			1,
			hidesRejected,
		);
	}

	it("offers the colour toggles and the cull choice to curators", async () => {
		withCulling(false);
		const wrapper = mountControl();

		const colours = wrapper.find('[aria-label="gallery.filter.by_colour"]').findAll("button");
		expect(colours.map((b) => b.attributes("aria-label"))).toEqual([
			"gallery.filter.colour_red",
			"gallery.filter.colour_yellow",
			"gallery.filter.colour_green",
			"gallery.filter.colour_blue",
			// Feature 131, FR-131-17: purple.
			"gallery.filter.colour_purple",
			"gallery.filter.no_label",
		]);
		expect(tooltipsOf(wrapper, "lucide:check")).toEqual(["gallery.filter.picked"]);
		expect(tooltipsOf(wrapper, "lucide:x")).toEqual(["gallery.filter.rejected"]);
		expect(tooltipsOf(wrapper, "lucide:minus")).toEqual(["gallery.filter.unflagged"]);

		await colours[0].trigger("click");
		expect(usePhotosStore().colourFilter).toEqual(["red"]);
		expect(wrapper.find('[aria-label="gallery.filter.colour_red"]').attributes("aria-pressed")).toBe("true");
	});

	it("offers them without Pro too (Q-129-28)", () => {
		withCulling(false, false);
		const wrapper = mountControl();
		expect(wrapper.find('[aria-label="gallery.filter.by_colour"]').exists()).toBe(true);
		expect(wrapper.find('[aria-label="gallery.filter.by_cull"]').exists()).toBe(true);
	});

	it("hides them when no photo carries a value", () => {
		setup();
		expect(mountControl().find('[aria-label="gallery.filter.by_cull"]').exists()).toBe(false);
	});

	it("shows the eye toggle only where rejects are hidden from everyone, on every edition", async () => {
		withCulling(false);
		expect(mountControl().find('[aria-label="gallery.filter.show_rejected"]').exists()).toBe(false);

		setActivePinia(createPinia());
		withCulling(true, false);
		expect(mountControl().find('[aria-label="gallery.filter.show_rejected"]').exists()).toBe(true);

		setActivePinia(createPinia());
		withCulling(true);
		const wrapper = mountControl();
		const eye = wrapper.find('[aria-label="gallery.filter.show_rejected"]');
		expect(eye.attributes("data-icon")).toBe("lucide:eye-off");

		await eye.trigger("click");
		expect(usePhotosStore().showRejected).toBe(true);
	});
});
