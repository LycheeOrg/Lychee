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
import { buildBucketWindows } from "@/v8/utils/placeholderWindows";

/** Three windows of one bucket each: a, b, c. */
const WINDOWS = buildBucketWindows(["a", "b", "c"], [600, 600, 600], 1000);

function answer(ids: string[]): PhotoPlaceholderResource {
	return { ids, placeholders: ids.map((id) => `b64-${id}`) };
}

function enable(on: boolean = true) {
	const lychee = useLycheeStateStore();
	lychee.is_init = true;
	lychee.is_low_quality_image_placeholder_enabled = on;
}

const asked = () => pending.map((p) => [p.source, p.scope.bucketIds?.join(",")]);

beforeEach(() => {
	setActivePinia(createPinia());
	pending.length = 0;
	getPlaceholders.mockClear();
	enable();
});

describe("TilePlaceholdersState: walk (FR-124-05, FR-124-06)", () => {
	it("sends one window at a time, in order", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		expect(asked()).toEqual([["album1", "a"]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([
			["album1", "a"],
			["album1", "b"],
		]);
	});

	it("serves the data URL once a window has answered", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		expect(store.placeholderOf("p1")).toBeUndefined();

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
	});

	it("sends nothing when the setting is off (S-124-17)", async () => {
		enable(false);
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("reorders the queue around the viewport without cancelling the request in flight (S-124-15)", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		store.prioritize("album1", 1300, 1300);
		expect(asked()).toEqual([["album1", "a"]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()[1]).toEqual(["album1", "c"]);
	});

	it("starts a walk at the range the grid reported before it started", async () => {
		const store = useTilePlaceholdersStore();
		store.prioritize("album1", 1300, 1300);
		await store.start("album1", WINDOWS);
		expect(asked()).toEqual([["album1", "c"]]);
	});

	it("starts at the given range when the grid reported none for that source", async () => {
		const store = useTilePlaceholdersStore();
		store.prioritize("album2", 1300, 1300);
		await store.start("album1", WINDOWS, 700, 700);
		expect(asked()).toEqual([["album1", "b"]]);
	});

	it("ignores a reorder for another source", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		store.prioritize("album2", 1300, 1300);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()[1]).toEqual(["album1", "b"]);
	});

	it("skips a failed window and goes on (S-124-12)", async () => {
		vi.spyOn(console, "error").mockImplementation(() => {});
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);

		pending[0].reject(new Error("boom"));
		await flushPromises();
		expect(asked()[1]).toEqual(["album1", "b"]);
	});

	it("stops the walk of a source on stop()", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		store.stop("album1");

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([["album1", "a"]]);
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
	});
});

describe("TilePlaceholdersState: lifetime (Q-124-09, S-124-10, S-124-21)", () => {
	it("stores a late answer of a left album but stops its walk", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		await store.start("album2", WINDOWS);
		expect(asked()).toEqual([["album1", "a"]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
		expect(asked()[1]).toEqual(["album2", "a"]);
	});

	it("skips completed windows when coming back", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		for (let i = 0; i < 3; i++) {
			pending[i].resolve(answer([`p${i}`]));
			await flushPromises();
		}
		expect(pending).toHaveLength(3);

		await store.start("album1", WINDOWS);
		expect(pending).toHaveLength(3);
	});

	it("asks again after forget() (S-124-22)", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS.slice(0, 1));
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		store.forget("album1");
		await store.start("album1", WINDOWS.slice(0, 1));
		expect(asked()).toEqual([
			["album1", "a"],
			["album1", "a"],
		]);
	});

	it("asks a failed window again when coming back", async () => {
		vi.spyOn(console, "error").mockImplementation(() => {});
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS.slice(0, 1));
		pending[0].reject(new Error("boom"));
		await flushPromises();

		await store.start("album1", WINDOWS.slice(0, 1));
		expect(pending).toHaveLength(2);
	});

	it("keeps placeholders on a viewer change but forgets the completed windows", async () => {
		const store = useTilePlaceholdersStore();
		store.setViewer(null);
		await store.start("album1", WINDOWS.slice(0, 1));
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		store.setViewer(7);
		expect(store.placeholderOf("p1")).toBe("data:image/webp;base64,b64-p1");
		await store.start("album1", WINDOWS.slice(0, 1));
		expect(pending).toHaveLength(2);
	});

	it("does not mark a window completed when the viewer changed while it was in flight", async () => {
		const store = useTilePlaceholdersStore();
		store.setViewer(null);
		await store.start("album1", WINDOWS.slice(0, 1));
		store.setViewer(7);
		pending[0].resolve(answer(["p1"]));
		await flushPromises();

		await store.start("album1", WINDOWS.slice(0, 1));
		expect(pending).toHaveLength(2);
	});

	it("does not ask again for the window in flight when the same source starts over", async () => {
		const store = useTilePlaceholdersStore();
		await store.start("album1", WINDOWS);
		await store.start("album1", WINDOWS);
		expect(asked()).toEqual([["album1", "a"]]);

		pending[0].resolve(answer(["p1"]));
		await flushPromises();
		expect(asked()).toEqual([
			["album1", "a"],
			["album1", "b"],
		]);
	});
});
