/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { defineComponent, nextTick } from "vue";
import LightroomEditDrawer from "@/v8/components/drawers/LightroomEditDrawer.vue";
import LightroomToneCurve from "@/v8/components/drawers/LightroomToneCurve.vue";
import LightroomHistogram from "@/v8/components/drawers/LightroomHistogram.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import LightroomService from "@/services/lightroom-service";
import { SCROLLING_DRAWER_CLASS } from "@/v8/utils/wheelTarget";

vi.mock("@nuxt/ui/composables/defineShortcuts", () => ({ defineShortcuts: vi.fn() }));

const { edit } = vi.hoisted(() => ({
	edit: {
		camera_raw_version: "15.0",
		process_version: "15.4",
		camera_profile: "Adobe Color",
		is_monochrome: false,
		white_balance: "As Shot",
		temperature: null,
		tint: null,
		incremental_temperature: null,
		incremental_tint: null,
		exposure: 0.2,
		contrast: 5,
		highlights: null,
		shadows: null,
		whites: null,
		blacks: null,
		texture: null,
		clarity: null,
		dehaze: null,
		vibrance: null,
		saturation: null,
		tone_curve_name: null,
		has_local_adjustments: false,
		look: null,
		tone_curves: {
			master: [
				{ input: 0, output: 0 },
				{ input: 128, output: 150 },
				{ input: 255, output: 255 },
			],
			red: null,
			green: null,
			blue: null,
		},
		parametric_curve: null,
		hsl: null,
		gray_mixer: null,
		color_grading: null,
		sharpening: null,
		noise_reduction: null,
		vignette: null,
		grain: null,
		lens_corrections: null,
		transform: null,
		calibration: null,
		crop: null,
		local_adjustments: null,
	},
}));

vi.mock("@/services/lightroom-service", () => ({
	default: { get: vi.fn(() => Promise.resolve({ data: { edit, can_export_preset: false } })), presetUrl: vi.fn() },
}));
vi.mock("@/v8/composables/photo/photoHistogram", async () => {
	const { ref } = await import("vue");
	const { countChannels } = await import("@/v8/utils/histogram");
	return { usePhotoHistogram: () => ref(countChannels(new Uint8ClampedArray([10, 128, 250, 255]))) };
});
const { controls, hiddenEdits } = vi.hoisted(() => ({
	controls: { canToggle: true, showButton: true, preview: false },
	// Photos whose edit the user may not see (a smart album at level owner).
	hiddenEdits: new Set<string>(),
}));
vi.mock("@/v8/composables/photo/lightroom", () => ({
	useLightroomControls: () => ({
		controls: { value: controls },
		toggle: vi.fn(),
		hasVisibleEdit: (photo: App.Http.Resources.Models.PhotoResource) => photo.has_lightroom_edit && !hiddenEdits.has(photo.id),
	}),
}));

/** Feature 132, UI-132-01 (owner 2026-12-13). */

const USidebar = defineComponent({
	name: "USidebar",
	props: {
		title: { type: String, default: undefined },
		open: { type: Boolean, default: false },
		menu: { type: Object, default: undefined },
	},
	template: "<aside><slot /></aside>",
});

function mountDrawer() {
	return mount(LightroomEditDrawer, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				USidebar,
				Sidebar: USidebar,
				UButton: true,
				UIcon: true,
				USwitch: true,
				Switch: true,
				LycheeLoadingIcon: true,
				LightroomToneCurve: true,
				LightroomHistogram: false,
				UTooltip: { props: ["text"], template: '<span :data-tooltip="text"><slot /></span>' },
				Tooltip: { props: ["text"], template: '<span :data-tooltip="text"><slot /></span>' },
			},
		},
	});
}

type Photo = App.Http.Resources.Models.PhotoResource;

/** The album's photos in grid order, each with an edit unless listed in `without`. */
function setPhotos(ids: string[], without: string[] = []): Photo[] {
	const photos = ids.map((id) => ({ id, has_lightroom_edit: !without.includes(id) }) as unknown as Photo);
	usePhotosStore().photos = photos;
	return usePhotosStore().photos;
}

function show(id: string) {
	usePhotoStore().photo = { id } as unknown as Photo;
}

function requested(): string[] {
	return vi.mocked(LightroomService.get).mock.calls.map(([album, photo]) => `${album}/${photo}`);
}

/** The drawer open on a photo whose edit the mocked service returns. */
async function mountOpenDrawer() {
	useAlbumStore().albumId = "album";
	usePhotoStore().photo = { id: "photo" } as unknown as App.Http.Resources.Models.PhotoResource;
	useTogglablesStateStore().is_lightroom_open = true;
	const wrapper = mountDrawer();
	await flushPromises();
	return wrapper;
}

describe("LightroomEditDrawer", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		controls.preview = false;
		hiddenEdits.clear();
		vi.mocked(LightroomService.get).mockClear();
	});

	it("shows no title header and keeps its name for screen readers", () => {
		const wrapper = mountDrawer();

		expect(wrapper.findComponent(USidebar).props("title")).toBeUndefined();
		expect(wrapper.find("aside").attributes("aria-label")).toBe("gallery.lightroom.title");
	});

	it("marks the mobile overlay too as a drawer the wheel scrolls (it gets no id below lg)", () => {
		const wrapper = mountDrawer();

		const menu = wrapper.findComponent(USidebar).props("menu") as { ui?: { content?: string } } | undefined;
		expect(menu?.ui?.content).toContain(SCROLLING_DRAWER_CLASS);
	});

	it("ignores the reply to a photo the user has left: neither its error nor its end of loading", async () => {
		const pending: { reject: (e: unknown) => void }[] = [];
		vi.mocked(LightroomService.get).mockImplementationOnce(() => new Promise((_, reject) => pending.push({ reject })));
		const wrapper = await mountOpenDrawer();

		vi.mocked(LightroomService.get).mockImplementationOnce(() => new Promise(() => {}));
		usePhotoStore().photo = { id: "next" } as unknown as App.Http.Resources.Models.PhotoResource;
		await flushPromises();
		pending[0].reject(new Error("gone"));
		await flushPromises();

		expect(wrapper.text()).not.toContain("gallery.lightroom.error");
		expect(wrapper.text()).toContain("gallery.lightroom.loading");
	});

	it("ignores an error of a photo the user has left once the new one has loaded", async () => {
		const pending: { reject: (e: unknown) => void }[] = [];
		vi.mocked(LightroomService.get).mockImplementationOnce(() => new Promise((_, reject) => pending.push({ reject })));
		const wrapper = await mountOpenDrawer();

		usePhotoStore().photo = { id: "next" } as unknown as App.Http.Resources.Models.PhotoResource;
		await flushPromises();
		pending[0].reject(new Error("gone"));
		await flushPromises();

		expect(wrapper.text()).not.toContain("gallery.lightroom.error");
		expect(wrapper.text()).toContain("gallery.lightroom.process 15.4");
	});

	it("draws each cluster of rows as its own list, without gap between its rows", async () => {
		const wrapper = await mountOpenDrawer();

		const basic = wrapper.findAll("section").find((s) => s.text().includes("gallery.lightroom.groups.basic"))!;
		const lists = basic.findAll("dl");
		expect(lists.map((dl) => dl.findAll("dt").map((dt) => dt.text()))).toEqual([
			["gallery.lightroom.fields.white_balance"],
			["gallery.lightroom.fields.exposure", "gallery.lightroom.fields.contrast"],
		]);
		expect(lists.every((dl) => dl.classes().includes("gap-y-0"))).toBe(true);
	});

	it("puts the tone curve channels on the panel's header line, and hides them with the panel", async () => {
		const wrapper = await mountOpenDrawer();

		const header = () =>
			wrapper.findAll("section").find((s) => s.text().includes("gallery.lightroom.groups.tone_curve"))!.element.firstElementChild!;
		expect(header().querySelector("[role=radiogroup]")).not.toBeNull();
		expect(header().querySelector("button[aria-expanded=true]")).not.toBeNull();

		await wrapper.get("[role=radio][data-channel=red]").trigger("click");
		expect(wrapper.findComponent(LightroomToneCurve).props("channel")).toBe("red");

		useTogglablesStateStore().toggleLightroomGroup("tone_curve");
		await flushPromises();
		expect(header().querySelector("[role=radiogroup]")).toBeNull();
	});

	it("shows the histogram first, above the summary and the panels", async () => {
		const wrapper = await mountOpenDrawer();

		const first = wrapper.get("aside").element.firstElementChild;
		expect(first?.querySelector("svg")?.getAttribute("aria-label")).toBe("gallery.lightroom.histogram");
		expect(wrapper.findComponent(LightroomToneCurve).props("histogram")).not.toBeNull();
	});

	it("lights the Basic row of the histogram region hovered, and captions it with the edit's value", async () => {
		const wrapper = await mountOpenDrawer();
		const label = (text: string) => wrapper.findAll("dt").find((dt) => dt.text() === text)!;

		wrapper.findComponent(LightroomHistogram).vm.$emit("update:region", "exposure");
		await flushPromises();

		expect(label("gallery.lightroom.fields.exposure").classes()).toContain("text-highlighted");
		expect(label("gallery.lightroom.fields.contrast").classes()).not.toContain("text-highlighted");
		expect(wrapper.findComponent(LightroomHistogram).props()).toMatchObject({
			region: "exposure",
			caption: "gallery.lightroom.fields.exposure +0.20",
		});

		wrapper.findComponent(LightroomHistogram).vm.$emit("update:region", null);
		await flushPromises();
		expect(label("gallery.lightroom.fields.exposure").classes()).not.toContain("text-highlighted");
	});

	it("shows a generated edit under a preview banner in the SE preview, without asking the server, Preset disabled", async () => {
		controls.preview = true;
		const wrapper = await mountOpenDrawer();

		expect(LightroomService.get).not.toHaveBeenCalled();
		expect(wrapper.get("[data-part=preview-banner]").text()).toBe("gallery.lightroom.preview_text");
		expect(wrapper.findAll("section").map((s) => s.find("button span").text())).toContain("gallery.lightroom.groups.colour_grading");
		const preset = wrapper.get("[data-tooltip='gallery.lightroom.preset_only_se'] button");
		expect(preset.attributes("disabled")).toBeDefined();
	});

	it("asks the server and shows no banner outside the preview", async () => {
		const wrapper = await mountOpenDrawer();

		expect(LightroomService.get).toHaveBeenCalledWith("album", "photo", false);
		expect(wrapper.find("[data-part=preview-banner]").exists()).toBe(false);
	});

	describe("edits kept and loaded ahead (FR-132-13, S-132-38)", () => {
		it("keeps the edit of a photo already shown: coming back to it shows it at once, without asking again", async () => {
			const wrapper = await mountOpenDrawer();
			show("next");
			await flushPromises();

			show("photo");
			await nextTick();

			expect(wrapper.text()).not.toContain("gallery.lightroom.loading");
			expect(wrapper.text()).toContain("gallery.lightroom.process 15.4");
			expect(requested()).toEqual(["album/photo", "album/next"]);
		});

		it("loads ahead the edits of the 3 next photos and the previous one that have one, the shown photo first", async () => {
			setPhotos(["a", "b", "photo", "c", "d", "e", "f"], ["d"]);
			await mountOpenDrawer();

			expect(requested()).toEqual(["album/photo", "album/c", "album/e", "album/b"]);
		});

		it("loads nothing ahead for a photo whose edit the user may not see", async () => {
			setPhotos(["photo", "c", "d"]);
			hiddenEdits.add("c");
			await mountOpenDrawer();

			expect(requested()).toEqual(["album/photo", "album/d"]);
		});

		it("loads an edit ahead once the photo's details say it has one", async () => {
			const photos = setPhotos(["photo", "c"], ["c"]);
			await mountOpenDrawer();
			expect(requested()).toEqual(["album/photo"]);

			photos[1].has_lightroom_edit = true;
			await flushPromises();

			expect(requested()).toEqual(["album/photo", "album/c"]);
		});

		it("shows an edit loaded ahead at once when moving to its photo", async () => {
			setPhotos(["photo", "c"]);
			const wrapper = await mountOpenDrawer();

			show("c");
			await nextTick();

			expect(wrapper.text()).not.toContain("gallery.lightroom.loading");
			expect(wrapper.text()).toContain("gallery.lightroom.process 15.4");
			expect(requested()).toEqual(["album/photo", "album/c"]);
		});

		it("loads nothing, ahead or not, while the drawer is closed", async () => {
			setPhotos(["photo", "c"]);
			useAlbumStore().albumId = "album";
			show("photo");
			mountDrawer();
			await flushPromises();

			expect(LightroomService.get).not.toHaveBeenCalled();
		});

		it("loads nothing ahead in the SE preview", async () => {
			controls.preview = true;
			setPhotos(["photo", "c"]);
			await mountOpenDrawer();

			expect(LightroomService.get).not.toHaveBeenCalled();
		});

		it("asks again for a failed edit when its photo is shown again", async () => {
			vi.mocked(LightroomService.get).mockImplementationOnce(() => Promise.reject(new Error("down")));
			const wrapper = await mountOpenDrawer();
			expect(wrapper.text()).toContain("gallery.lightroom.error");

			show("next");
			await flushPromises();
			show("photo");
			await flushPromises();

			expect(wrapper.text()).toContain("gallery.lightroom.process 15.4");
			expect(requested()).toEqual(["album/photo", "album/next", "album/photo"]);
		});
	});
});
