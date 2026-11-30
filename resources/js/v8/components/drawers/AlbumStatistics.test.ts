/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumStatistics from "@/v8/components/drawers/AlbumStatistics.vue";
import PhotoChildrenV3Service from "@/services/photo-children-v3-service";
import StatisticsService from "@/services/statistics-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotosStore } from "@/stores/PhotosState";
import type { AdaptedPhotoTile } from "@/v8/utils/adaptPhotoTile";

/**
 * Feature 122 (FR-122-07, FR-122-08, S-122-15): the drawer reads the EXIF
 * counts from `GET /Albums/{album_id}/Photos/statistics` when it is opened,
 * never from the photo tiles.
 */
const STATISTICS: App.Http.Resources.V3.AlbumExifStatisticsResource = {
	lens: { keys: ["EF200mm f/2L IS", "RF50mm F1.8 STM"], counts: [3, 1] },
	shutter: { keys: ["1/320 sec"], counts: [4] },
	aperture: { keys: ["2", "4"], counts: [3, 1] },
	iso: { keys: ["ISO 100"], counts: [4] },
	model: { keys: ["Canon EOS R"], counts: [4] },
};

vi.mock("vue-collapsed", () => ({ Collapse: { template: "<div><slot /></div>" } }));
vi.mock("@/services/photo-children-v3-service", () => ({
	default: { getStatistics: vi.fn(() => Promise.resolve({ data: STATISTICS })) },
}));
vi.mock("@/services/statistics-service", () => ({
	default: {
		getTotalAlbumSpace: vi.fn(() => Promise.resolve({ data: [{ num_photos: 4, num_descendants: 0, size: 10 }] })),
	},
}));

function setup(isModelAlbum: boolean = true) {
	const albumStore = useAlbumStore();
	albumStore.albumId = "a1";
	albumStore.modelAlbum = { id: "a1" } as App.Http.Resources.Models.HeadAlbumResource;
	albumStore.config = { is_model_album: isModelAlbum } as App.Http.Resources.GalleryConfigs.AlbumConfig;
	// Tiles without EXIF, as Struct-of-Arrays tiles arrive.
	usePhotosStore().photos = [{ id: "p1" } as AdaptedPhotoTile];
	return { loadPhotoDetails: vi.spyOn(albumStore, "loadPhotoDetails") };
}

function mountDrawer(open: boolean) {
	return mount(AlbumStatistics, {
		props: { open },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				UCard: { template: "<div><slot /></div>" },
				TotalCard: true,
				SizeVariantMeter: true,
				StatTable: { props: ["value", "header"], template: '<div data-stat-table :data-header="header">{{ JSON.stringify(value) }}</div>' },
			},
		},
	});
}

function table(wrapper: ReturnType<typeof mountDrawer>, header: string): string | undefined {
	return wrapper.find(`[data-header="gallery.album.stats.${header}"]`).element?.textContent ?? undefined;
}

describe("AlbumStatistics.vue", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(PhotoChildrenV3Service.getStatistics).mockClear();
		vi.mocked(StatisticsService.getTotalAlbumSpace).mockClear();
	});

	it("requests nothing while closed", async () => {
		setup();
		mountDrawer(false);
		await flushPromises();

		expect(PhotoChildrenV3Service.getStatistics).not.toHaveBeenCalled();
		expect(StatisticsService.getTotalAlbumSpace).not.toHaveBeenCalled();
	});

	it("shows the counts of the statistics endpoint once opened", async () => {
		const { loadPhotoDetails } = setup();
		const wrapper = mountDrawer(false);
		await wrapper.setProps({ open: true });
		await flushPromises();

		expect(PhotoChildrenV3Service.getStatistics).toHaveBeenCalledWith("a1");
		expect(StatisticsService.getTotalAlbumSpace).toHaveBeenCalledWith("a1");
		expect(loadPhotoDetails).not.toHaveBeenCalled();
		expect(table(wrapper, "lens")).toBe(
			JSON.stringify([
				{ key: "EF200mm f/2L IS", value: 3 },
				{ key: "RF50mm F1.8 STM", value: 1 },
			]),
		);
		expect(table(wrapper, "aperture")).toBe(
			JSON.stringify([
				{ key: "ƒ / 2", value: 3 },
				{ key: "ƒ / 4", value: 1 },
			]),
		);
	});

	it("shows lens, shutter, aperture, ISO and model once each", async () => {
		setup();
		const wrapper = mountDrawer(true);
		await flushPromises();

		expect(wrapper.findAll("[data-stat-table]").map((node) => node.attributes("data-header"))).toEqual([
			"gallery.album.stats.lens",
			"gallery.album.stats.shutter",
			"gallery.album.stats.aperture",
			"gallery.album.stats.iso",
			"gallery.album.stats.model",
		]);
	});

	it("requests the counts again each time it is opened", async () => {
		setup();
		const wrapper = mountDrawer(true);
		await flushPromises();
		await wrapper.setProps({ open: false });
		await wrapper.setProps({ open: true });
		await flushPromises();

		expect(PhotoChildrenV3Service.getStatistics).toHaveBeenCalledTimes(2);
	});

	it("requests nothing outside regular albums", async () => {
		setup(false);
		mountDrawer(true);
		await flushPromises();

		expect(PhotoChildrenV3Service.getStatistics).not.toHaveBeenCalled();
	});
});
