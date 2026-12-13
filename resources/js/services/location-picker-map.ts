/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import L from "leaflet";
import "leaflet/dist/leaflet.css";
import AlbumService from "./album-service";
import Constants from "./constants";
import { pickedPosition, type Position } from "@/utils/gpsInput";

// Feature 131: the view with a marker, and the whole world without one.
const MARKER_ZOOM = 13;
const WORLD_CENTER: L.LatLngTuple = [20, 0];
const WORLD_ZOOM = 1;

let default_icon_configured = false;

// Leaflet looks for its marker images next to its own script; point it at ours (as `sidebar-map.ts`).
function configureDefaultIcon(): void {
	if (default_icon_configured) {
		return;
	}
	// @ts-expect-error Leaflet types are not aware of this method
	delete L.Icon.Default.prototype._getIconUrl;
	L.Icon.Default.mergeOptions({
		iconRetinaUrl: Constants.BASE_URL + "/img/marker-icon-2x.png",
		iconUrl: Constants.BASE_URL + "/img/marker-icon.png",
		shadowUrl: Constants.BASE_URL + "/img/marker-shadow.png",
	});
	default_icon_configured = true;
}

/**
 * The map of the GPS row in the photo edit forms (Feature 131, FR-131-10 …
 * FR-131-12, NFR-131-02/03), shared by v7 and v8.
 *
 * Built on the element it is given (never an id, so it can sit next to the
 * details drawer's own map). While enabled, a click moves the marker there
 * and a drag moves it too; both report the point through `on_pick`, rounded
 * by {@link pickedPosition}. While disabled the map can still be panned and
 * zoomed, but clicks and drags do nothing. {@link setMarker} places the
 * marker from the fields.
 */
export class LocationPickerMap {
	private readonly map: L.Map;
	private marker: L.Marker | null = null;
	private is_enabled = false;
	private readonly resize_observer: ResizeObserver;

	constructor(
		element: HTMLElement,
		provider: App.Http.Resources.GalleryConfigs.MapProviderData,
		private readonly on_pick: (position: Position) => void,
	) {
		configureDefaultIcon();
		this.map = L.map(element).setView(WORLD_CENTER, WORLD_ZOOM);
		L.tileLayer(provider.layer, { attribution: provider.attribution, referrerPolicy: "origin" }).addTo(this.map);
		this.map.on("click", (event: L.LeafletMouseEvent) => this.pick(event.latlng));

		// In a modal or drawer the container may still be sized 0 when the map is
		// built: Leaflet would keep that size and show no tiles. Re-measure (as `sidebar-map.ts`).
		requestAnimationFrame(() => this.map.invalidateSize());
		this.resize_observer = new ResizeObserver(() => this.map.invalidateSize());
		this.resize_observer.observe(element);
	}

	/**
	 * Places, moves or removes the marker. With `pan`, the map centres on it,
	 * zooming in to street level when it is further out.
	 */
	setMarker(position: Position | null, pan: boolean): void {
		if (position === null) {
			this.marker?.remove();
			this.marker = null;
			return;
		}

		const latlng = L.latLng(position.latitude, position.longitude);
		if (this.marker === null) {
			this.marker = L.marker(latlng, { draggable: true }).addTo(this.map);
			this.marker.on("dragend", () => this.pick(this.marker!.getLatLng()));
			this.applyEnabled();
		} else {
			this.marker.setLatLng(latlng);
		}

		if (pan) {
			this.map.setView(latlng, Math.max(this.map.getZoom(), MARKER_ZOOM));
		}
	}

	/**
	 * Shows the whole world, for a photo without position.
	 */
	showWorld(): void {
		this.map.setView(WORLD_CENTER, WORLD_ZOOM);
	}

	setEnabled(is_enabled: boolean): void {
		this.is_enabled = is_enabled;
		this.applyEnabled();
	}

	destroy(): void {
		this.resize_observer.disconnect();
		this.map.remove();
		this.marker = null;
	}

	private applyEnabled(): void {
		if (this.marker === null) {
			return;
		}
		if (this.is_enabled) {
			this.marker.dragging?.enable();
		} else {
			this.marker.dragging?.disable();
		}
	}

	private pick(latlng: L.LatLng): void {
		if (!this.is_enabled) {
			return;
		}
		const position = pickedPosition(latlng.lat, latlng.lng);
		this.setMarker(position, false);
		this.on_pick(position);
	}
}

/**
 * Builds the picker once the tile provider is known.
 */
export async function createLocationPickerMap(element: HTMLElement, on_pick: (position: Position) => void): Promise<LocationPickerMap> {
	const provider = await AlbumService.getMapProvider();
	return new LocationPickerMap(element, provider.data, on_pick);
}
