/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { defineComponent, h } from "vue";
import PhotoVersionCompare from "@/v8/components/gallery/photoModule/PhotoVersionCompare.vue";
import ImageCompare from "@/v8/components/ImageCompare.vue";
import PhotoVersionsService from "@/services/photo-versions-service";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";

/**
 * Feature 134 (FR-134-19, UI-134-05, S-134-34): the comparison of two versions
 * in the photo view, a select above each side.
 */
vi.mock("@/services/photo-versions-service", () => ({ default: { fileUrl: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({
	trans: (key: string, params?: Record<string, string>) => (params?.number !== undefined ? `${key}:${params.number}` : key),
}));

type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

function version(number: number, compare_variant: PhotoVersion["compare_variant"]): PhotoVersion {
	return {
		size_variant_id: 100 + number,
		version: number,
		is_current: number === 0,
		width: 800,
		height: 600,
		filesize: 1000,
		has_raw: false,
		thumb_url: null,
		compare_variant,
	};
}

const VERSIONS = [version(0, "medium"), version(1, "original"), version(2, "original")];

/** A select: its items and value as props; picking a value emits it. */
const select = defineComponent({
	name: "SelectStub",
	props: { items: { type: Array, default: () => [] }, modelValue: { type: Number, default: undefined } },
	emits: ["update:modelValue", "update:open"],
	setup(props) {
		return () => h("div", { "data-select": String(props.modelValue) });
	},
});
const button = defineComponent({
	name: "ButtonStub",
	emits: ["click"],
	setup(_props, { attrs, emit }) {
		return () => h("button", { "aria-label": attrs["aria-label"], onClick: () => emit("click") }, attrs.label as string | undefined);
	},
});
const icon = { props: ["name"], template: '<i :data-icon="name" />' };
const tooltip = { template: "<slot />" };

let wrapper: VueWrapper | undefined;

function mountCompare() {
	wrapper = mount(PhotoVersionCompare, {
		attachTo: document.body,
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { USelect: select, Select: select, UButton: button, Button: button, UIcon: icon, Icon: icon, UTooltip: tooltip, Tooltip: tooltip },
		},
	});
	return wrapper;
}

function selects(compare: VueWrapper) {
	return compare.findAllComponents(select);
}

function itemsOf(compare: VueWrapper, index: number): Array<{ label: string; value: number }> {
	return selects(compare)[index].props("items") as Array<{ label: string; value: number }>;
}

function imageOn(compare: VueWrapper, side: "left" | "right") {
	return compare.find(`[data-side="${side}"] img`);
}

beforeEach(() => {
	setActivePinia(createPinia());
	vi.mocked(PhotoVersionsService.fileUrl).mockImplementation((photoId, number, file) => Promise.resolve(`blob:${photoId}/${number}/${file}`));
	const store = usePhotoVersionsStore();
	store.setVersions("p1", VERSIONS);
	store.openCompare(1);
});

afterEach(() => {
	wrapper?.unmount();
	wrapper = undefined;
	vi.clearAllMocks();
});

describe("PhotoVersionCompare", () => {
	it("shows the chosen version on the left and the current one on the right, each through its file to compare", async () => {
		const compare = mountCompare();
		await flushPromises();

		expect(PhotoVersionsService.fileUrl).toHaveBeenCalledWith("p1", 1, "original");
		expect(PhotoVersionsService.fileUrl).toHaveBeenCalledWith("p1", 0, "medium");
		expect(imageOn(compare, "left").attributes("src")).toBe("blob:p1/1/original");
		expect(imageOn(compare, "right").attributes("src")).toBe("blob:p1/0/medium");
	});

	it("puts a select above each side listing the versions it may show", () => {
		const compare = mountCompare();

		expect(selects(compare).map((entry) => entry.props("modelValue"))).toEqual([1, 0]);
		expect(itemsOf(compare, 0)).toEqual([
			{ label: "gallery.photo.versions.version:1", value: 1 },
			{ label: "gallery.photo.versions.version:2", value: 2 },
		]);
		expect(itemsOf(compare, 1)).toEqual([
			{ label: "gallery.photo.versions.current", value: 0 },
			{ label: "gallery.photo.versions.version:2", value: 2 },
		]);
	});

	it("shows the version picked for a side", async () => {
		const compare = mountCompare();
		await flushPromises();

		selects(compare)[1].vm.$emit("update:modelValue", 2);
		await flushPromises();

		expect(usePhotoVersionsStore().compared).toEqual({ left: 1, right: 2 });
		expect(imageOn(compare, "right").attributes("src")).toBe("blob:p1/2/original");
	});

	it("ends the comparison and closes the versions drawer with its close button", async () => {
		usePhotoVersionsStore().is_open = true;
		const compare = mountCompare();

		await compare.find('button[aria-label="gallery.photo.versions.compare_close"]').trigger("click");

		expect(usePhotoVersionsStore().compared).toBeUndefined();
		expect(usePhotoVersionsStore().is_open).toBe(false);
	});

	it("writes Close on its close button, so the way out is clear", () => {
		const compare = mountCompare();

		expect(compare.find('button[aria-label="gallery.photo.versions.compare_close"]').text()).toBe("dialogs.button.close");
	});

	it("switches between side by side and one above the other, the selects named to match", async () => {
		const compare = mountCompare();
		expect(compare.findComponent(ImageCompare).props("separator")).toBe("vertical");
		expect(selects(compare).map((entry) => entry.attributes("aria-label"))).toEqual([
			"gallery.photo.versions.compare_left",
			"gallery.photo.versions.compare_right",
		]);

		await compare.find('button[aria-label="gallery.photo.versions.compare_top_bottom"]').trigger("click");

		expect(usePhotoVersionsStore().separator).toBe("horizontal");
		expect(compare.findComponent(ImageCompare).props("separator")).toBe("horizontal");
		expect(selects(compare).map((entry) => entry.attributes("aria-label"))).toEqual([
			"gallery.photo.versions.compare_top",
			"gallery.photo.versions.compare_bottom",
		]);

		await compare.find('button[aria-label="gallery.photo.versions.compare_side_by_side"]').trigger("click");
		expect(usePhotoVersionsStore().separator).toBe("vertical");
	});

	it("points out the version under the pointer, for its row in the drawer, until the comparison closes", async () => {
		const store = usePhotoVersionsStore();
		const compare = mountCompare();
		const slider = compare.findComponent(ImageCompare);

		slider.vm.$emit("hover", "left");
		expect(store.pointed).toBe(1);
		slider.vm.$emit("hover", "right");
		expect(store.pointed).toBe(0);
		slider.vm.$emit("hover", undefined);
		expect(store.pointed).toBeUndefined();

		slider.vm.$emit("hover", "left");
		compare.unmount();
		wrapper = undefined;
		expect(store.pointed).toBeUndefined();
	});

	it("shows an image icon on a side whose file fails to load", async () => {
		vi.mocked(PhotoVersionsService.fileUrl).mockImplementation((photoId, number, file) =>
			number === 1 ? Promise.reject(new Error("gone")) : Promise.resolve(`blob:${photoId}/${number}/${file}`),
		);
		const compare = mountCompare();
		await flushPromises();

		expect(imageOn(compare, "left").exists()).toBe(false);
		expect(compare.find('[data-side="left"] [data-icon="lucide:image-off"]').exists()).toBe(true);
		expect(imageOn(compare, "right").exists()).toBe(true);
	});

	it("gives the keys to the slider when it opens", async () => {
		const compare = mountCompare();
		await flushPromises();

		expect(document.activeElement).toBe(compare.find('input[type="range"]').element);
	});

	it("frees the files it read when it closes", async () => {
		const revoke = vi.fn();
		URL.revokeObjectURL = revoke;
		const compare = mountCompare();
		await flushPromises();

		compare.unmount();
		wrapper = undefined;

		expect(revoke).toHaveBeenCalledWith("blob:p1/1/original");
		expect(revoke).toHaveBeenCalledWith("blob:p1/0/medium");
	});
});
