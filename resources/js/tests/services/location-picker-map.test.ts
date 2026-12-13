/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";

type Handler = (event?: { latlng: { lat: number; lng: number } }) => void;

const leaflet = vi.hoisted(() => {
	const state = {
		map_handlers: {} as Record<string, Handler>,
		markers: [] as Array<{
			latlng: { lat: number; lng: number };
			handlers: Record<string, Handler>;
			dragging: { enabled: boolean; enable: () => void; disable: () => void };
			removed: boolean;
		}>,
		view: { center: [0, 0] as unknown, zoom: 0 },
		removed: false,
	};

	const map = {
		setView: (center: unknown, zoom: number) => {
			state.view = { center, zoom };
			return map;
		},
		getZoom: () => state.view.zoom,
		on: (name: string, handler: Handler) => {
			state.map_handlers[name] = handler;
			return map;
		},
		invalidateSize: () => map,
		remove: () => {
			state.removed = true;
		},
	};

	const L = {
		map: () => map,
		tileLayer: () => ({ addTo: () => undefined }),
		latLng: (lat: number, lng: number) => ({ lat, lng }),
		marker: (latlng: { lat: number; lng: number }) => {
			const marker = {
				latlng,
				handlers: {} as Record<string, Handler>,
				dragging: {
					enabled: false,
					enable: () => {
						marker.dragging.enabled = true;
					},
					disable: () => {
						marker.dragging.enabled = false;
					},
				},
				removed: false,
				addTo: () => marker,
				on: (name: string, handler: Handler) => {
					marker.handlers[name] = handler;
					return marker;
				},
				setLatLng: (next: { lat: number; lng: number }) => {
					marker.latlng = next;
					return marker;
				},
				getLatLng: () => marker.latlng,
				remove: () => {
					marker.removed = true;
				},
			};
			state.markers.push(marker);
			return marker;
		},
		Icon: { Default: { prototype: {}, mergeOptions: () => undefined } },
	};

	return { state, L };
});

vi.mock("leaflet", () => ({ default: leaflet.L }));
vi.mock("leaflet/dist/leaflet.css", () => ({}));
vi.mock("@/services/album-service", () => ({
	default: { getMapProvider: () => Promise.resolve({ data: { layer: "https://tiles/{z}/{x}/{y}.png", attribution: "tiles" } }) },
}));

import { createLocationPickerMap, LocationPickerMap } from "@/services/location-picker-map";

const PROVIDER = { layer: "https://tiles/{z}/{x}/{y}.png", attribution: "tiles" };

function click(lat: number, lng: number): void {
	leaflet.state.map_handlers.click({ latlng: { lat, lng } });
}

describe("LocationPickerMap", () => {
	let picks: Array<{ latitude: number; longitude: number }>;
	let picker: LocationPickerMap;

	beforeEach(() => {
		leaflet.state.map_handlers = {};
		leaflet.state.markers = [];
		leaflet.state.removed = false;
		vi.stubGlobal(
			"ResizeObserver",
			class {
				observe(): void {}
				disconnect(): void {}
			},
		);
		picks = [];
		picker = new LocationPickerMap(document.createElement("div"), PROVIDER, (position) => picks.push(position));
	});

	it("starts on the whole world without a marker", () => {
		expect(leaflet.state.view.zoom).toBe(1);
		expect(leaflet.state.markers).toHaveLength(0);
	});

	it("reports a click, rounded, and moves the marker there while enabled (FR-131-11)", () => {
		picker.setEnabled(true);
		click(46.123456789, 102.987654321);

		expect(picks).toEqual([{ latitude: 46.123457, longitude: 102.987654 }]);
		expect(leaflet.state.markers).toHaveLength(1);
		expect(leaflet.state.markers[0].latlng).toEqual({ lat: 46.123457, lng: 102.987654 });
	});

	it("ignores clicks and marker drags while disabled", () => {
		picker.setMarker({ latitude: 10, longitude: 20 }, true);
		click(46, 102);
		leaflet.state.markers[0].handlers.dragend();

		expect(picks).toEqual([]);
		expect(leaflet.state.markers[0].dragging.enabled).toBe(false);
	});

	it("reports where the marker was dragged to while enabled", () => {
		picker.setMarker({ latitude: 10, longitude: 20 }, true);
		picker.setEnabled(true);
		expect(leaflet.state.markers[0].dragging.enabled).toBe(true);

		leaflet.state.markers[0].latlng = { lat: 11.5, lng: 200 };
		leaflet.state.markers[0].handlers.dragend();

		expect(picks).toEqual([{ latitude: 11.5, longitude: -160 }]);
	});

	it("places the marker from the fields and zooms in to it (FR-131-12)", () => {
		picker.setMarker({ latitude: 46.5, longitude: 102.5 }, true);

		expect(leaflet.state.markers[0].latlng).toEqual({ lat: 46.5, lng: 102.5 });
		expect(leaflet.state.view.zoom).toBe(13);

		picker.setMarker({ latitude: 47, longitude: 103 }, true);
		expect(leaflet.state.markers).toHaveLength(1);
		expect(leaflet.state.markers[0].latlng).toEqual({ lat: 47, lng: 103 });
	});

	it("removes the marker", () => {
		picker.setMarker({ latitude: 46.5, longitude: 102.5 }, true);
		picker.setMarker(null, false);

		expect(leaflet.state.markers[0].removed).toBe(true);
	});

	it("removes the map when destroyed", () => {
		picker.destroy();

		expect(leaflet.state.removed).toBe(true);
	});

	it("is built with the configured tile provider", async () => {
		const built = await createLocationPickerMap(document.createElement("div"), () => undefined);

		expect(built).toBeInstanceOf(LocationPickerMap);
	});
});
