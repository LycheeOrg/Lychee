/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import L from "leaflet";
import { MarkerClusterGroup } from "leaflet.markercluster";
import { clusterFunc } from "@/composables/photo";

type PhotoMarker = L.Marker & { photo?: { thumbnail: string } };

let container: HTMLDivElement;
let map: L.Map;

beforeEach(() => {
	// jsdom has no matchMedia; leaflet.markercluster queries `(pointer: coarse)`
	// and `(prefers-reduced-motion: reduce)`. Answer as a desktop browser would.
	vi.stubGlobal("matchMedia", (media: string) => ({ matches: false, media, addEventListener: () => {}, removeEventListener: () => {} }));
	container = document.createElement("div");
	// jsdom has no layout: give Leaflet a viewport so markers count as visible.
	Object.defineProperty(container, "clientWidth", { value: 800 });
	Object.defineProperty(container, "clientHeight", { value: 600 });
	document.body.appendChild(container);
	map = L.map(container, { maxZoom: 18 }).setView([0, 0], 10);
});

afterEach(() => {
	map.remove();
	container.remove();
	vi.unstubAllGlobals();
});

function photo(lat: number, lng: number, thumbnail: string) {
	return { lat, lng, thumbnail, name: thumbnail };
}

describe("clusterFunc", () => {
	it("builds a leaflet.markercluster group with the photo defaults", () => {
		const cluster = clusterFunc();

		expect(cluster).toBeInstanceOf(MarkerClusterGroup);
		expect(cluster.options.maxClusterRadius).toBe(100);
		expect(cluster.options.showCoverageOnHover).toBe(false);
		expect(cluster.options.animate).toBe(false);
	});

	it("lets caller options override the defaults", () => {
		const iconCreateFunction = () => L.divIcon({ html: "custom" });
		const cluster = clusterFunc({ iconCreateFunction, maxClusterRadius: 10 });

		expect(cluster.options.iconCreateFunction).toBe(iconCreateFunction);
		expect(cluster.options.maxClusterRadius).toBe(10);
		expect(cluster.options.animate).toBe(false);
	});

	it("turns added photos into markers that keep their photo", () => {
		const cluster = clusterFunc().addTo(map);
		cluster.add([photo(0, 0, "a.jpg"), photo(40, 40, "b.jpg")]);

		const markers: PhotoMarker[] = cluster.getPhotoMarkers();
		expect(markers).toHaveLength(2);
		expect(markers.map((m) => m.photo?.thumbnail)).toEqual(["a.jpg", "b.jpg"]);
		expect(cluster.getLayers()).toHaveLength(2);
	});

	it("draws nearby photos as one cluster icon with a member's thumbnail and the count", () => {
		const cluster = clusterFunc().addTo(map);
		cluster.add([photo(0, 0, "a.jpg"), photo(0.0001, 0.0001, "b.jpg")]);

		expect(container.querySelectorAll(".leaflet-marker-photo")).toHaveLength(1);
		expect(container.querySelector(".leaflet-marker-photo b")?.textContent).toBe("2");
		// Which member represents the cluster is up to leaflet.markercluster.
		const thumbnail = container.querySelector<HTMLElement>(".leaflet-marker-photo div")?.style.backgroundImage;
		expect(['url("a.jpg")', 'url("b.jpg")']).toContain(thumbnail);
	});

	it("shows a lone photo as its own marker", () => {
		const cluster = clusterFunc().addTo(map);
		cluster.add([photo(0, 0, "a.jpg")]);

		expect(container.querySelector(".leaflet-marker-photo b")).toBeNull();
		expect(container.querySelectorAll(".leaflet-marker-photo")).toHaveLength(1);
	});

	it("clear() removes every photo", () => {
		const cluster = clusterFunc().addTo(map);
		cluster.add([photo(0, 0, "a.jpg"), photo(0.0001, 0.0001, "b.jpg")]);

		cluster.clear();

		expect(cluster.getLayers()).toHaveLength(0);
		expect(cluster.getPhotoMarkers()).toHaveLength(0);
		expect(container.querySelectorAll(".leaflet-marker-photo")).toHaveLength(0);
	});
});
