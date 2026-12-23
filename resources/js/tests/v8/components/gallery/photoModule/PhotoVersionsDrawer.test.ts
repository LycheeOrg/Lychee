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
vi.mock("@/services/photo-versions-service", () => ({ default: { list: vi.fn(), fileUrl: vi.fn(), restore: vi.fn(), delete: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
const confirm = vi.hoisted(() => vi.fn());
vi.mock("@/v8/composables/useConfirmDialog", () => ({ useConfirmDialog: () => ({ confirm }) }));
const pick = vi.hoisted(() => vi.fn());
vi.mock("@/v8/composables/photo/useVersionUpload", () => ({ useVersionUpload: () => ({ pick }) }));
vi.mock("laravel-vue-i18n", () => ({
	trans: (key: string, params?: Record<string, string>) => (params?.number !== undefined ? `${key}:${params.number}` : key),
}));

type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

function version(number: number): PhotoVersion {
	return {
		size_variant_id: 100 + number,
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
		return () => h("button", { "aria-label": attrs["aria-label"], disabled: attrs.disabled === true, onClick: () => emit("click") });
	},
});
const tooltip = { template: "<div><slot /></div>" };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };
const progress = { props: ["modelValue"], template: '<div role="progressbar" :aria-valuenow="modelValue" />' };

let wrapper: VueWrapper | undefined;

function mountDrawer(placement: "side" | "bottom" = "side") {
	wrapper = mount(PhotoVersionsDrawer, {
		props: { placement, photoId: "p1", albumId: "a1" },
		attachTo: document.body,
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				UButton: button,
				Button: button,
				UTooltip: tooltip,
				Tooltip: tooltip,
				UIcon: icon,
				Icon: icon,
				UProgress: progress,
				Progress: progress,
			},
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

describe("PhotoVersionsDrawer restore and delete (Feature 134, FR-134-16, FR-134-17, Q-134-26)", () => {
	// The row's buttons: compare, download, make current, delete.
	function rowButton(drawer: VueWrapper, number: number, from_end: number) {
		const buttons = row(drawer, number).findAll("button");
		return buttons[buttons.length - from_end];
	}

	beforeEach(() => {
		confirm.mockResolvedValue(true);
		// Never settled: the outcome (page reload, list reload) is not what is checked here.
		vi.mocked(PhotoVersionsService.restore).mockReturnValue(new Promise(() => {}));
		vi.mocked(PhotoVersionsService.delete).mockReturnValue(new Promise(() => {}));
	});

	it("names the version to make current by its original, not by its rank", async () => {
		const drawer = mountDrawer();

		await rowButton(drawer, 2, 2).trigger("click");
		await flushPromises();

		expect(PhotoVersionsService.restore).toHaveBeenCalledWith("p1", 102, "a1");
	});

	it("names the version to delete by its original, not by its rank", async () => {
		const drawer = mountDrawer();

		await rowButton(drawer, 2, 1).trigger("click");
		await flushPromises();

		expect(PhotoVersionsService.delete).toHaveBeenCalledWith("p1", 102);
	});

	/** S-134-61: compare, download, make current and delete of the row. */
	function rowActions(drawer: VueWrapper, number: number) {
		return row(drawer, number).findAll("button");
	}

	it("disables the actions of every version while an upload of the photo is sent or processed (S-134-61)", async () => {
		const store = usePhotoVersionsStore();
		const drawer = mountDrawer();
		expect(rowActions(drawer, 1).every((action) => action.attributes("disabled") === undefined)).toBe(true);

		store.upload = { photo_id: "p1", file_name: "edit.jpg", progress: 10, stage: "processing" };
		await flushPromises();

		expect(rowActions(drawer, 1)).toHaveLength(4);
		expect(rowActions(drawer, 1).every((action) => action.attributes("disabled") !== undefined)).toBe(true);
	});

	it("disables the actions and the upload button while a version is deleted (S-134-61)", async () => {
		usePhotoVersionsStore().setVersions("p1", [version(0), version(1), version(2)], true);
		const drawer = mountDrawer();

		await rowButton(drawer, 2, 1).trigger("click");
		await flushPromises();

		expect(rowActions(drawer, 1).every((action) => action.attributes("disabled") !== undefined)).toBe(true);
		expect(drawer.find('button[aria-label="gallery.photo.versions.upload"]').attributes("disabled")).toBeDefined();
	});

	it("does nothing when the confirmation is accepted once another photo is shown (S-134-62)", async () => {
		let accept: (accepted: boolean) => void = () => {};
		confirm.mockReturnValueOnce(new Promise((resolve) => (accept = resolve)));
		const drawer = mountDrawer();

		await rowButton(drawer, 2, 1).trigger("click");
		await drawer.setProps({ photoId: "p2" });
		accept(true);
		await flushPromises();

		expect(PhotoVersionsService.delete).not.toHaveBeenCalled();
	});
});

describe("PhotoVersionsDrawer upload of a version (Feature 134, FR-134-21, UI-134-07, S-134-46, S-134-47)", () => {
	const UPLOAD = 'button[aria-label="gallery.photo.versions.upload"]';

	it("shows the upload button to a reader who may upload a version, which asks for a file", async () => {
		usePhotoVersionsStore().setVersions("p1", [version(0), version(1), version(2)], true);
		const drawer = mountDrawer();

		await drawer.find(UPLOAD).trigger("click");

		expect(pick).toHaveBeenCalledWith("p1", "a1");
	});

	it("hides the upload button from a reader who may not upload a version", () => {
		expect(mountDrawer().find(UPLOAD).exists()).toBe(false);
	});

	it("shows the file being sent, then processed, the upload button disabled meanwhile", async () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0), version(1), version(2)], true);
		const drawer = mountDrawer();
		expect(drawer.find("[data-upload]").exists()).toBe(false);

		store.upload = { photo_id: "p1", file_name: "edit-final.jpg", progress: 40, stage: "uploading" };
		await flushPromises();
		const row = drawer.find("[data-upload]");
		expect(row.text()).toContain("edit-final.jpg");
		expect(row.text()).toContain("40%");
		expect(row.find('[role="progressbar"]').attributes("aria-valuenow")).toBe("40");
		expect(drawer.find(UPLOAD).attributes("disabled")).toBeDefined();

		store.upload = { ...store.upload, stage: "processing" };
		await flushPromises();
		expect(drawer.find("[data-upload]").text()).toContain("gallery.photo.versions.processing");

		store.upload = undefined;
		await flushPromises();
		expect(drawer.find("[data-upload]").exists()).toBe(false);
		expect(drawer.find(UPLOAD).attributes("disabled")).toBeUndefined();
	});
});
