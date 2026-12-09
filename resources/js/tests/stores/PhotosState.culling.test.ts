/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { usePhotosStore } from "@/stores/PhotosState";
import { CullStatus } from "@/utils/cullStatus";

type Photo = App.Http.Resources.Models.PhotoResource;

type Spec = {
	colour?: App.Enum.ColourLabel | null;
	cull?: App.Enum.CullStatus;
	stars?: number;
	highlighted?: boolean;
	date?: string;
};

function photo(id: string, spec: Spec = {}): Photo {
	return {
		id,
		colour_label: spec.colour ?? null,
		cull_status: spec.cull ?? CullStatus.UNFLAGGED,
		is_highlighted: spec.highlighted ?? false,
		rating: spec.stars === undefined ? null : { rating_user: spec.stars },
		timeline: spec.date === undefined ? null : { time_date: spec.date, format: spec.date },
		previous_photo_id: null,
		next_photo_id: null,
	} as unknown as Photo;
}

const ids = (photos: Photo[]) => photos.map((p) => p.id);

/** r: red picked, y: yellow, g: green rejected, b: blue picked 4★, n: no label, x: rejected. */
function album(hidesRejected = false) {
	const store = usePhotosStore();
	store.setPhotos(
		[
			photo("r", { colour: "red", cull: CullStatus.PICKED, stars: 2 }),
			photo("y", { colour: "yellow", highlighted: true }),
			photo("g", { colour: "green", cull: CullStatus.REJECTED, highlighted: true }),
			photo("b", { colour: "blue", cull: CullStatus.PICKED, stars: 4 }),
			photo("n"),
			photo("x", { cull: CullStatus.REJECTED, stars: 5 }),
		],
		false,
		1,
		hidesRejected,
	);
	return store;
}

beforeEach(() => {
	setActivePinia(createPinia());
});

describe("colour and cull filters (FR-129-11, S-129-10, UI-129-01, UI-129-02)", () => {
	it("ORs the active colours", () => {
		const store = album();
		store.toggleColourFilter("red");
		store.toggleColourFilter("green");

		expect(ids(store.filteredPhotos)).toEqual(["r", "g"]);
	});

	it("adds unlabelled photos with no label", () => {
		const store = album();
		store.toggleColourFilter("red");
		store.toggleColourFilter("none");

		expect(ids(store.filteredPhotos)).toEqual(["r", "n", "x"]);
	});

	it("toggling a colour twice turns it off", () => {
		const store = album();
		store.toggleColourFilter("red");
		store.toggleColourFilter("red");

		expect(store.colourFilter).toEqual([]);
		expect(store.isFilterActive).toBe(false);
		expect(store.filteredPhotos).toHaveLength(6);
	});

	it("ANDs the colour group with the cull choice", () => {
		const store = album();
		store.toggleColourFilter("red");
		store.toggleColourFilter("green");
		store.setCullFilter(CullStatus.PICKED);

		expect(ids(store.filteredPhotos)).toEqual(["r"]);
	});

	it("filters on picked, rejected and unflagged", () => {
		const store = album();
		store.setCullFilter(CullStatus.PICKED);
		expect(ids(store.filteredPhotos)).toEqual(["r", "b"]);
		store.setCullFilter(CullStatus.REJECTED);
		expect(ids(store.filteredPhotos)).toEqual(["g", "x"]);
		store.setCullFilter(CullStatus.UNFLAGGED);
		expect(ids(store.filteredPhotos)).toEqual(["y", "n"]);
	});

	it("ANDs with the rating and the highlighted filter", () => {
		const store = album();
		store.setCullFilter(CullStatus.PICKED);
		store.setPhotoRatingFilter(3);
		expect(ids(store.filteredPhotos)).toEqual(["b"]);

		store.setCullFilter(null);
		store.toggleColourFilter("green");
		store.setPhotoRatingFilter("highlighted");
		expect(ids(store.filteredPhotos)).toEqual(["g"]);
	});

	it("gives an empty list when nothing matches (S-129-30)", () => {
		const store = album();
		store.toggleColourFilter("blue");
		store.setCullFilter(CullStatus.REJECTED);

		expect(store.filteredPhotos).toEqual([]);
		expect(store.isFilterActive).toBe(true);
	});

	it("filters the timeline groups and drops emptied ones", () => {
		const store = usePhotosStore();
		store.setPhotos(
			[photo("a", { colour: "red", date: "2024" }), photo("b", { date: "2025" }), photo("c", { colour: "red", date: "2025" })],
			true,
		);
		store.toggleColourFilter("red");

		expect(store.filteredPhotosTimeline?.map((g) => ids(g.data))).toEqual([["a"], ["c"]]);
		store.toggleColourFilter("red");
		store.toggleColourFilter("blue");
		expect(store.filteredPhotosTimeline).toEqual([]);
	});

	it("offers the groups only when a photo carries a value, or a filter is set", () => {
		const store = usePhotosStore();
		store.setPhotos([photo("a"), photo("b")], false);
		expect(store.hasCullingValues).toBe(false);

		store.setCullFilter(CullStatus.PICKED);
		expect(store.hasCullingValues).toBe(true);

		expect(album().hasCullingValues).toBe(true);
	});
});

describe("show rejected (FR-129-18, S-129-24, S-129-30, UI-129-07)", () => {
	it("leaves rejects out in an album hiding them from everyone", () => {
		const store = album(true);

		expect(ids(store.filteredPhotos)).toEqual(["r", "y", "b", "n"]);
		expect(store.isFilterActive).toBe(true);
		expect(store.hasRejectedPhotos).toBe(true);
	});

	it("shows them with the toggle on or the Rejected filter", () => {
		const store = album(true);
		store.setShowRejected(true);
		expect(store.filteredPhotos).toHaveLength(6);

		store.setShowRejected(false);
		store.setCullFilter(CullStatus.REJECTED);
		expect(ids(store.filteredPhotos)).toEqual(["g", "x"]);
	});

	it("keeps them in other albums and in other views", () => {
		expect(album(false).filteredPhotos).toHaveLength(6);

		const store = album(true);
		store.setPhotos([photo("x", { cull: CullStatus.REJECTED })], false);
		expect(store.filteredPhotos).toHaveLength(1);
	});

	it("is off again on the next album load", () => {
		const store = album(true);
		store.setShowRejected(true);
		store.toggleColourFilter("red");
		store.setCullFilter(CullStatus.PICKED);
		store.reset();

		expect(store.showRejected).toBe(false);
		expect(store.hidesRejected).toBe(false);
		expect(store.colourFilter).toEqual([]);
		expect(store.cullFilter).toBeNull();
	});

	it("counts the flags of what the grid shows", () => {
		const store = album(true);
		expect(store.highlightedPhotosCount).toBe(1);

		store.setShowRejected(true);
		expect(store.highlightedPhotosCount).toBe(2);
	});
});

describe("neighbours over the filtered list (FR-129-18, S-129-30)", () => {
	function links(photos: Photo[]) {
		return Object.fromEntries(photos.map((p) => [p.id, [p.previous_photo_id, p.next_photo_id]]));
	}

	it("skips what the grid hides", () => {
		const store = album(true);

		expect(links(store.photos)).toEqual({
			r: [null, "y"],
			y: ["r", "b"],
			g: ["y", "b"],
			b: ["y", "n"],
			n: ["b", null],
			x: ["n", null],
		});
	});

	it("follows each filter change", () => {
		const store = album();
		store.setCullFilter(CullStatus.PICKED);
		expect(links(store.filteredPhotos)).toEqual({ r: [null, "b"], b: ["r", null] });

		store.setCullFilter(null);
		store.toggleColourFilter("yellow");
		store.toggleColourFilter("none");
		expect(links(store.filteredPhotos)).toEqual({ y: [null, "n"], n: ["y", "x"], x: ["n", null] });

		store.setPhotoRatingFilter(4);
		expect(links(store.filteredPhotos)).toEqual({ x: [null, null] });

		store.setPhotoRatingFilter(null);
		store.toggleColourFilter("yellow");
		store.toggleColourFilter("none");
		expect(links(store.photos).g).toEqual(["y", "b"]);
	});

	it("relinks after a value changes in place", () => {
		const store = album();
		store.setCullFilter(CullStatus.PICKED);
		store.photos[4].cull_status = CullStatus.PICKED;
		store.relinkNeighbours();

		expect(links(store.filteredPhotos)).toEqual({ r: [null, "b"], b: ["r", "n"], n: ["b", null] });
	});
});
