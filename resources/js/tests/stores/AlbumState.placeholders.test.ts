/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { flushPromises } from "@vue/test-utils";

type PhotoBucketResource = App.Http.Resources.V3.PhotoBucketResource;
type PhotoRatioResource = App.Http.Resources.V3.PhotoRatioResource;
type Deferred<T> = { promise: Promise<{ data: T }>; resolve: (data: T) => void };

function deferred<T>(): Deferred<T> {
	let resolve: (data: T) => void = () => undefined;
	const promise = new Promise<{ data: T }>((r) => {
		resolve = (data) => r({ data });
	});
	return { promise, resolve };
}

let buckets: Deferred<PhotoBucketResource>;
let ratios: Deferred<PhotoRatioResource>;
const getPlaceholders = vi.fn((_album: string, _scope: object) => new Promise(() => undefined));

vi.mock("@/services/photo-children-v3-service", () => ({
	default: {
		getBuckets: () => buckets.promise,
		getRatios: () => ratios.promise,
		getPlaceholders: (album: string, scope: object) => getPlaceholders(album, scope),
	},
}));

import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";

function ratiosOf(ids: string[], bucketId: string = "unknown"): PhotoRatioResource {
	const n = ids.length;
	const fill = <T>(value: T): T[] => ids.map(() => value);
	return {
		ids,
		titles: fill("t"),
		mime_types: fill("image/jpeg"),
		bucket_ids: fill(bucketId),
		ratios: fill(1.5),
		owner_ids: fill(1),
		is_highlighteds: fill(false),
		is_validateds: fill(true),
		is_videos: fill(false),
		is_raws: fill(false),
		is_live_photos: fill(false),
		is_360s: fill(false),
		taken_ats: Array.from({ length: n }, () => null),
		created_ats: fill("2024-01-01T00:00:00+00:00"),
		taken_at_orig_tzs: Array.from({ length: n }, () => null),
	};
}

function openAlbum(id: string = "album1") {
	const albumStore = useAlbumStore();
	albumStore.albumId = id;
	return albumStore;
}

function enable(on: boolean = true) {
	const lychee = useLycheeStateStore();
	lychee.is_init = true;
	lychee.is_low_quality_image_placeholder_enabled = on;
}

const scopes = () => getPlaceholders.mock.calls.map((call) => call[1]);

beforeEach(() => {
	setActivePinia(createPinia());
	buckets = deferred();
	ratios = deferred();
	getPlaceholders.mockClear();
	enable();
});

describe("AlbumState: placeholder walk (FR-124-05, FR-124-06)", () => {
	it("starts the walk once the ratios give the photo count, sliced by offset/limit (FR-124-05)", async () => {
		const albumStore = openAlbum();
		void albumStore.loadPhotosV3();

		buckets.resolve({ bucket_ids: ["2024"], counts: [3], labels: ["2024"], bucketable: true });
		await flushPromises();
		// Placeholders slice by the ratios' photo count, not by buckets: nothing goes out yet.
		expect(getPlaceholders).not.toHaveBeenCalled();

		ratios.resolve(ratiosOf(["p1", "p2", "p3"], "2024"));
		await flushPromises();
		expect(getPlaceholders).toHaveBeenCalledExactlyOnceWith("album1", { offset: 0, limit: 1000 });
	});

	it("slices an album larger than 1,000 photos into offset/limit slices (S-124-16)", async () => {
		const albumStore = openAlbum();
		void albumStore.loadPhotosV3();

		buckets.resolve({ bucket_ids: [], counts: [], labels: [], bucketable: false });
		ratios.resolve(ratiosOf(Array.from({ length: 1500 }, (_, i) => `p${i}`)));
		await flushPromises();
		// Only the first of the two slices is in flight (one request at a time).
		expect(scopes()).toEqual([{ offset: 0, limit: 1000 }]);
	});

	it("sends nothing when the setting is off (S-124-17)", async () => {
		enable(false);
		const albumStore = openAlbum();
		void albumStore.loadPhotosV3();

		buckets.resolve({ bucket_ids: ["2024"], counts: [2], labels: ["2024"], bucketable: true });
		ratios.resolve(ratiosOf(["p1", "p2"], "2024"));
		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("renders the photos without waiting on the placeholders (NFR-124-02)", async () => {
		const albumStore = openAlbum();
		const loaded = albumStore.loadPhotosV3();

		buckets.resolve({ bucket_ids: ["2024"], counts: [2], labels: ["2024"], bucketable: true });
		ratios.resolve(ratiosOf(["p1", "p2"], "2024"));
		await loaded;

		expect(usePhotosStore().photos.map((p) => p.id)).toEqual(["p1", "p2"]);
		expect(getPlaceholders).toHaveBeenCalledOnce();
	});

	it("does not start the walk of an album the user has already left (S-124-10)", async () => {
		const albumStore = openAlbum();
		void albumStore.loadPhotosV3();
		albumStore.albumId = "album2";

		buckets.resolve({ bucket_ids: ["2024"], counts: [2], labels: ["2024"], bucketable: true });
		ratios.resolve(ratiosOf(["p1", "p2"], "2024"));
		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("starts no walk when the album page left before the ratios answered (S-124-23)", async () => {
		const albumStore = openAlbum();
		void albumStore.loadPhotosV3();
		// Album.vue's unmount: the walk is stopped, `albumId` is left as is.
		useTilePlaceholdersStore().stop("album1");

		buckets.resolve({ bucket_ids: ["2024"], counts: [2], labels: ["2024"], bucketable: true });
		ratios.resolve(ratiosOf(["p1", "p2"], "2024"));
		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("forgets the album's completed slices on refresh() (S-124-22)", () => {
		const albumStore = openAlbum();
		const placeholders = useTilePlaceholdersStore();
		const forget = vi.spyOn(placeholders, "forget");
		vi.spyOn(albumStore, "load").mockResolvedValue();

		void albumStore.refresh();
		expect(forget).toHaveBeenCalledWith("album1");
	});
});
