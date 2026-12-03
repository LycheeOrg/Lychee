/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { flushPromises } from "@vue/test-utils";

type PhotoPlaceholderResource = App.Http.Resources.V3.PhotoPlaceholderResource;
type Scope = { bucketIds?: string[]; offset?: number; limit?: number };
type Pending = { source: string; scope: Scope; resolve: (r: PhotoPlaceholderResource) => void; reject: (e: Error) => void };

const pending: Pending[] = [];
const getPlaceholders = vi.fn(
	(source: string, scope: Scope) =>
		new Promise<{ data: PhotoPlaceholderResource }>((resolve, reject) => {
			pending.push({ source, scope, resolve: (data) => resolve({ data }), reject });
		}),
);

vi.mock("@/services/photo-children-v3-service", () => ({ default: { getPlaceholders: (...args: [string, Scope]) => getPlaceholders(...args) } }));

import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/** A source of three 1,000-photo slices: offsets 0, 1000, 2000. */
const TOTAL = 2500;
/** A source of a single slice. */
const ONE_SLICE = 10;

function answer(ids: string[]): PhotoPlaceholderResource {
	return { ids, placeholders: ids.map((id) => `b64-${id}`) };
}

function enable(on: boolean = true) {
	const lychee = useLycheeStateStore();
	lychee.is_init = true;
	lychee.is_low_quality_image_placeholder_enabled = on;
}

const asked = () => pending.map((p) => [p.source, p.scope.offset]);

/** What a page's loader does: claims the walk as it starts loading, then starts it once the photo count is known. */
async function begin(source: string, total: number): Promise<void> {
	const store = useTilePlaceholdersStore();
	store.claim(source);
	await store.start(source, total);
}

/** Answers every request in turn until the walk has nothing left to ask. */
async function drain(): Promise<void> {
	for (let i = 0; i < pending.length; i++) {
		pending[i].resolve(answer([]));
		await flushPromises();
	}
}

beforeEach(() => {
	setActivePinia(createPinia());
	pending.length = 0;
	getPlaceholders.mockClear();
	enable();
});

describe("TilePlaceholdersState: slicing (FR-124-06, NFR-124-03, S-124-16, S-124-20)", () => {
	it("asks a source in 1,000-photo offset/limit slices, top-to-bottom", async () => {
		await begin("album1", 2300);
		await drain();

		expect(pending.map((p) => p.scope)).toEqual([
			{ offset: 0, limit: 1000 },
			{ offset: 1000, limit: 1000 },
			{ offset: 2000, limit: 1000 },
		]);
	});

	it("asks a source smaller than a slice in one request", async () => {
		await begin("album1", 2);
		expect(pending.map((p) => p.scope)).toEqual([{ offset: 0, limit: 1000 }]);
	});

	it("asks nothing for an empty source", async () => {
		await begin("album1", 0);
		expect(getPlaceholders).not.toHaveBeenCalled();
	});
});

describe("TilePlaceholdersState: walk (FR-124-05, FR-124-06)", () => {
	it("sends one slice at a time, top-to-bottom", async () => {
		await begin("album1", TOTAL);
		expect(asked()).toEqual([["album1", 0]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([
			["album1", 0],
			["album1", 1000],
		]);
	});

	it("serves the data URL once a slice has answered", async () => {
		const store = useTilePlaceholdersStore();
		await begin("album1", TOTAL);
		expect(store.placeholderOf("p1")).toBeUndefined();

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
	});

	it("sends nothing when the setting is off (S-124-17)", async () => {
		enable(false);
		await begin("album1", TOTAL);
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("skips a failed slice and goes on (S-124-12)", async () => {
		vi.spyOn(console, "error").mockImplementation(() => {});
		await begin("album1", TOTAL);

		pending[0].reject(new Error("boom"));
		await flushPromises();
		expect(asked()[1]).toEqual(["album1", 1000]);
	});

	it("stops the walk of a source on stop()", async () => {
		const store = useTilePlaceholdersStore();
		await begin("album1", TOTAL);
		store.stop("album1");

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([["album1", 0]]);
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
	});
});

describe("TilePlaceholdersState: claims (S-124-10, S-124-23)", () => {
	it("drops a start whose page left before its photo count answered", async () => {
		const store = useTilePlaceholdersStore();
		store.claim("album1");
		store.stop("album1");

		await store.start("album1", TOTAL);
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("drops a start whose page left while the settings loaded", async () => {
		const store = useTilePlaceholdersStore();
		store.claim("album1");
		const started = store.start("album1", TOTAL);
		store.stop("album1");

		await started;
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("drops a late start once another page has claimed the walk, and keeps that page's walk", async () => {
		const store = useTilePlaceholdersStore();
		store.claim("album1");
		await begin("timeline", TOTAL);

		await store.start("album1", TOTAL);
		expect(store.source).toBe("timeline");
		expect(asked()).toEqual([["timeline", 0]]);

		pending[0].resolve(answer([]));
		await flushPromises();
		expect(asked()[1]).toEqual(["timeline", 1000]);
	});

	it("drops a start that was never claimed", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", TOTAL);
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("keeps the ongoing walk when its own page claims it again (a reload)", async () => {
		const store = useTilePlaceholdersStore();
		await begin("timeline", TOTAL);
		store.claim("timeline");

		pending[0].resolve(answer([]));
		await flushPromises();
		expect(asked()).toEqual([
			["timeline", 0],
			["timeline", 1000],
		]);
	});
});

describe("TilePlaceholdersState: lifetime (Q-124-09, S-124-10, S-124-21)", () => {
	it("stores a late answer of a left album but stops its walk", async () => {
		const store = useTilePlaceholdersStore();
		await begin("album1", TOTAL);
		await begin("album2", TOTAL);
		expect(asked()).toEqual([["album1", 0]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
		expect(asked()[1]).toEqual(["album2", 0]);
	});

	it("skips completed slices when coming back", async () => {
		await begin("album1", TOTAL);
		await drain();
		expect(pending).toHaveLength(3);

		await begin("album1", TOTAL);
		expect(pending).toHaveLength(3);
	});

	it("asks again after forget() (S-124-22)", async () => {
		const store = useTilePlaceholdersStore();
		await begin("album1", ONE_SLICE);
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		store.forget("album1");
		await begin("album1", ONE_SLICE);
		expect(asked()).toEqual([
			["album1", 0],
			["album1", 0],
		]);
	});

	it("asks a failed slice again when coming back", async () => {
		vi.spyOn(console, "error").mockImplementation(() => {});
		await begin("album1", ONE_SLICE);
		pending[0].reject(new Error("boom"));
		await flushPromises();

		await begin("album1", ONE_SLICE);
		expect(pending).toHaveLength(2);
	});

	it("keeps placeholders on a viewer change but forgets the completed slices", async () => {
		const store = useTilePlaceholdersStore();
		store.setViewer(null);
		await begin("album1", ONE_SLICE);
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		store.setViewer(7);
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
		await begin("album1", ONE_SLICE);
		expect(pending).toHaveLength(2);
	});

	it("does not mark a slice completed when the viewer changed while it was in flight", async () => {
		const store = useTilePlaceholdersStore();
		store.setViewer(null);
		await begin("album1", ONE_SLICE);
		store.setViewer(7);
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		await begin("album1", ONE_SLICE);
		expect(pending).toHaveLength(2);
	});

	it("does not ask again for the slice in flight when the same source starts over", async () => {
		await begin("album1", TOTAL);
		await begin("album1", TOTAL);
		expect(asked()).toEqual([["album1", 0]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([
			["album1", 0],
			["album1", 1000],
		]);
	});
});
