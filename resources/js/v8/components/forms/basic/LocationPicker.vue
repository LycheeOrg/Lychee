<template>
	<div class="flex flex-col gap-2 w-full">
		<div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
			<UFormField :label="$t('gallery.photo.details.latitude')">
				<UInput
					id="gpsLatitude"
					:model-value="fields.latitude"
					inputmode="decimal"
					:color="state.is_latitude_invalid ? 'error' : undefined"
					:highlight="state.is_latitude_invalid"
					:disabled="disabled"
					class="w-full"
					@update:model-value="update('latitude', $event)"
				/>
			</UFormField>
			<UFormField :label="$t('gallery.photo.details.longitude')">
				<UInput
					id="gpsLongitude"
					:model-value="fields.longitude"
					inputmode="decimal"
					:color="state.is_longitude_invalid ? 'error' : undefined"
					:highlight="state.is_longitude_invalid"
					:disabled="disabled"
					class="w-full"
					@update:model-value="update('longitude', $event)"
				/>
			</UFormField>
			<UFormField :label="$t('gallery.photo.details.altitude')">
				<UInput
					id="gpsAltitude"
					:model-value="fields.altitude"
					inputmode="decimal"
					:color="state.is_altitude_invalid ? 'error' : undefined"
					:highlight="state.is_altitude_invalid"
					:disabled="disabled"
					class="w-full"
					@update:model-value="update('altitude', $event)"
				/>
			</UFormField>
		</div>
		<div ref="mapElement" class="h-64 w-full rounded-md overflow-hidden z-0" :class="{ 'opacity-60': disabled }"></div>
		<UButton color="neutral" variant="outline" icon="lucide:map-pin-off" class="self-start" :disabled="disabled" @click="remove">
			{{ $t("gallery.photo.edit.remove_location") }}
		</UButton>
	</div>
</template>
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { createLocationPickerMap, type LocationPickerMap } from "@/services/location-picker-map";
import { gpsFieldsState, positionOf, type GpsFields, type Position } from "@/utils/gpsInput";

/**
 * Feature 131: the latitude, longitude and altitude fields of the photo edit
 * form with their map (FR-131-10 … 12). A pick on the map fills the fields;
 * valid typed coordinates move the marker. The parsing and the map live in
 * `utils/gpsInput.ts` and `services/location-picker-map.ts`, shared with v7.
 */
const fields = defineModel<GpsFields>({ required: true });
const props = defineProps<{ disabled: boolean }>();

const mapElement = ref<HTMLElement | undefined>(undefined);
const state = computed(() => gpsFieldsState(fields.value));

let picker: LocationPickerMap | null = null;
let is_unmounted = false;
// The map already shows a picked point under the cursor: do not pan to it again.
let last_picked: Position | null = null;

function update(key: keyof GpsFields, value: string | number | null | undefined) {
	fields.value = { ...fields.value, [key]: String(value ?? "") };
}

function remove() {
	fields.value = { latitude: "", longitude: "", altitude: "" };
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

// Invalid or half-typed coordinates leave the marker where it was (FR-131-12).
function placeMarker(value: GpsFields) {
	const position = positionOf(value);
	if (position !== null) {
		picker?.setMarker(position, !isPicked(position));
	} else if (isEmpty(value)) {
		picker?.setMarker(null, false);
	}
}

onMounted(async () => {
	if (mapElement.value === undefined) {
		return;
	}
	let created: LocationPickerMap;
	try {
		created = await createLocationPickerMap(mapElement.value, onPick);
	} catch {
		// Without a tile provider the fields still work on their own.
		return;
	}
	if (is_unmounted) {
		created.destroy();
		return;
	}
	picker = created;
	picker.setEnabled(!props.disabled);
	const position = positionOf(fields.value);
	if (position === null) {
		picker.showWorld();
	} else {
		picker.setMarker(position, true);
	}
});

onBeforeUnmount(() => {
	is_unmounted = true;
	picker?.destroy();
	picker = null;
});

watch(fields, placeMarker, { deep: true });

watch(
	() => props.disabled,
	(disabled) => picker?.setEnabled(!disabled),
);
</script>
