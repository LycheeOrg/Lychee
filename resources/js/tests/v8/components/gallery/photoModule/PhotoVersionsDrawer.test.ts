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
import PhotoVersionsDrawer from "@/v8/components/gallery/photoModule/PhotoVersionsDrawer.vue";
import PhotoVersionsService from "@/services/photo-versions-service";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { isInScrollingDrawer } from "@/v8/utils/wheelTarget";

/**
 * Feature 134 (FR-134-18, FR-134-19, UI-134-02, S-134-36, S-134-39): the
 * versions of the open photo in a drawer of their own, beside the photo or
 * from the bottom; hovering a row highlights its side of the comparison.
 */
vi.mock("@/services/photo-versions-service", () => ({ default: { list: vi.fn(), fileUrl: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/v8/composables/useConfirmDialog", () => ({ useConfirmDialog: () => ({ confirm: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({
	trans: (key: string, params?: Record<string, string>) => (params?.number !== undefined ? `${key}:${params.number}` : key),
}));

type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

function version(number: number): PhotoVersion {
	return {
		version: number,
		is_current: number === 0,
		width: 800,
		height: 600,
		filesize: 1000,
		has_raw: false,
		thumb_url: `thumb-${number}`,
		compare_variant: "original",
	};
}

const button = defineComponent({
	name: "ButtonStub",
	emits: ["click"],
	setup(_props, { attrs, emit }) {
		return () => h("button", { "aria-label": attrs["aria-label"], onClick: () => emit("click") });
	},
});
const tooltip = { template: "<div><slot /></div>" };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };

let wrapper: VueWrapper | undefined;

function mountDrawer(placement: "side" | "bottom" = "side") {
	wrapper = mount(PhotoVersionsDrawer, {
		props: { placement, photoId: "p1", albumId: "a1" },
		attachTo: document.body,
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { UButton: button, Button: button, UTooltip: tooltip, Tooltip: tooltip, UIcon: icon, Icon: icon },
		},
	});
	return wrapper;
}

function row(drawer: VueWrapper, number: number) {
	return drawer.find(`[data-version="${number}"]`);
}

beforeEach(() => {
	setActivePinia(createPinia());
	vi.mocked(PhotoVersionsService.fileUrl).mockImplementation((photoId, number, file) => Promise.resolve(`blob:${photoId}/${number}/${file}`));
	const store = usePhotoVersionsStore();
	store.setVersions("p1", [version(0), version(1), version(2)]);
	store.openVersions();
});

afterEach(() => {
	wrapper?.unmount();
	wrapper = undefined;
	vi.clearAllMocks();
});

describe("PhotoVersionsDrawer", () => {
	it("lists the versions under its title, current first", () => {
		const drawer = mountDrawer();

		expect(drawer.find("h2").text()).toBe("gallery.photo.versions.title");
		expect(drawer.findAll("[data-version]").map((entry) => entry.attributes("data-version"))).toEqual(["0", "1", "2"]);
	});

	it("closes and ends the comparison with its close button", async () => {
		const drawer = mountDrawer();

		await drawer.find('button[aria-label="dialogs.button.close"]').trigger("click");

		const store = usePhotoVersionsStore();
		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();
	});

	it("says where it sits, and scrolls with the wheel without changing photo", () => {
		const drawer = mountDrawer("bottom");

		expect(drawer.attributes("data-placement")).toBe("bottom");
		expect(isInScrollingDrawer(row(drawer, 1).element)).toBe(true);
	});

	it("reads the thumbnail of every version", async () => {
		const drawer = mountDrawer();
		await flushPromises();

		expect(PhotoVersionsService.fileUrl).toHaveBeenCalledWith("p1", 2, "thumb");
		expect(row(drawer, 2).find("img").attributes("src")).toBe("blob:p1/2/thumb");
	});

	it("emphasises the row of the version under the pointer in the comparison", async () => {
		const store = usePhotoVersionsStore();
		const drawer = mountDrawer();
		const pointedRows = () => drawer.findAll("[data-pointed]").map((entry) => entry.attributes("data-version"));

		expect(pointedRows()).toEqual([]);
		store.pointed = 1;
		await flushPromises();
		expect(pointedRows()).toEqual(["1"]);
		// A tinted background only, no ring (owner 2026-12-19).
		const classes = row(drawer, 1).classes();
		expect(classes).toContain("bg-primary-500/10");
		expect(classes.some((name) => name.startsWith("ring"))).toBe(false);
		store.pointed = undefined;
		await flushPromises();
		expect(pointedRows()).toEqual([]);
	});

	it("ends the comparison when compare is pressed again on the version compared, and stays open", async () => {
		const store = usePhotoVersionsStore();
		const drawer = mountDrawer();
		expect(store.compared).toEqual({ left: 1, right: 0 });

		await row(drawer, 1).find('button[aria-label="gallery.photo.versions.compare"]').trigger("click");

		expect(store.compared).toBeUndefined();
		expect(store.is_open).toBe(true);
	});
});
