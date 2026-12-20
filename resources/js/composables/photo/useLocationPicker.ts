/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { computed, onBeforeUnmount, onMounted, watch, type ComputedRef, type Ref } from "vue";
import { createLocationPickerMap, type LocationPickerMap } from "@/services/location-picker-map";
import { gpsFieldsState, positionOf, type GpsFields, type GpsFieldsState, type Position } from "@/utils/gpsInput";

export type LocationPicker = {
	state: ComputedRef<GpsFieldsState>;
	update: (key: keyof GpsFields, value: string | number | null | undefined) => void;
	remove: () => void;
};

const EMPTY: GpsFields = { latitude: "", longitude: "", altitude: "" };

/**
 * Feature 131: the behaviour of the GPS fields and their map in the photo
 * edit forms (FR-131-10 … 12), shared by the v7 and v8 `LocationPicker.vue`,
 * which only lay out the fields, the button and the map element.
 *
 * A pick on the map fills latitude and longitude and keeps the altitude;
 * valid typed coordinates move the marker and pan to it; invalid or
 * half-typed ones leave it where it was; emptied coordinates remove it.
 * The map is built on mount and removed on unmount, also when it is built
 * after the component is gone.
 */
export function useLocationPicker(fields: Ref<GpsFields>, isDisabled: () => boolean, mapElement: Ref<HTMLElement | undefined>): LocationPicker {
	const state = computed(() => gpsFieldsState(fields.value));

	let picker: LocationPickerMap | null = null;
	let is_unmounted = false;
	// The map already shows a picked point under the cursor: the field update
	// of that pick does not pan to it again. Forgotten once that update is
	// placed, so typed coordinates always pan, even back to the same point.
	let last_picked: Position | null = null;

	function update(key: keyof GpsFields, value: string | number | null | undefined) {
		fields.value = { ...fields.value, [key]: String(value ?? "") };
	}

	function remove() {
		fields.value = { ...EMPTY };
	}

	function onPick(position: Position) {
		last_picked = position;
		fields.value = { ...fields.value, latitude: String(position.latitude), longitude: String(position.longitude) };
	}

	function isPicked(position: Position): boolean {
		return last_picked !== null && last_picked.latitude === position.latitude && last_picked.longitude === position.longitude;
	}

	function isEmpty(value: GpsFields): boolean {
		return value.latitude.trim() === "" && value.longitude.trim() === "";
	}

	function placeMarker(value: GpsFields) {
		const position = positionOf(value);
		const is_picked = position !== null && isPicked(position);
		last_picked = null;
		if (position !== null) {
			picker?.setMarker(position, !is_picked);
		} else if (isEmpty(value)) {
			picker?.setMarker(null, false);
		}
	}

	function build(element: HTMLElement): Promise<LocationPickerMap | null> {
		// Without a tile provider the fields still work on their own.
		return createLocationPickerMap(element, onPick).catch(function () {
			return null;
		});
	}

	function attach(created: LocationPickerMap | null) {
		if (created === null) {
			return;
		}
		if (is_unmounted) {
			created.destroy();
			return;
		}
		picker = created;
		picker.setEnabled(!isDisabled());
		const position = positionOf(fields.value);
		if (position === null) {
			picker.showWorld();
		} else {
			picker.setMarker(position, true);
		}
	}

	onMounted(function () {
		if (mapElement.value === undefined) {
			return;
		}
		build(mapElement.value).then(attach);
	});

	onBeforeUnmount(() => {
		is_unmounted = true;
		picker?.destroy();
		picker = null;
	});

	watch(fields, placeMarker, { deep: true });
	watch(isDisabled, (disabled) => picker?.setEnabled(!disabled));

	return { state, update, remove };
}
