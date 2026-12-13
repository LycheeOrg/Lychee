/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";

vi.mock("leaflet", () => ({ default: {} }));
vi.mock("leaflet-rotatedmarker/leaflet.rotatedMarker.js", () => ({}));
vi.mock("leaflet/dist/leaflet.css", () => ({}));
vi.mock("@/services/album-service", () => ({ default: { getMapProvider: vi.fn() } }));

import SidebarMap, { useSidebarMap } from "@/services/sidebar-map";

function loaded(latitude: number | null, longitude: number | null) {
	const sidebar = useSidebarMap(latitude, longitude);
	const displayOnMap = vi.fn();
	sidebar.map.value = { displayOnMap } as unknown as SidebarMap;
	sidebar.map_provider.value = { layer: "https://tiles/{z}/{x}/{y}.png", attribution: "tiles" };
	sidebar.load();
	return displayOnMap;
}

// Feature 131, T-131-23: a position on the equator or the prime meridian is a position.
describe("useSidebarMap", () => {
	it("shows a position on the equator and the prime meridian", () => {
		expect(loaded(0, 0)).toHaveBeenCalledWith(0, 0, "https://tiles/{z}/{x}/{y}.png", "tiles");
	});

	it("shows a position away from them", () => {
		expect(loaded(51.5, -0.125)).toHaveBeenCalledWith(51.5, -0.125, "https://tiles/{z}/{x}/{y}.png", "tiles");
	});

	it("shows nothing without a position", () => {
		expect(loaded(null, null)).not.toHaveBeenCalled();
		expect(loaded(51.5, null)).not.toHaveBeenCalled();
	});
});
