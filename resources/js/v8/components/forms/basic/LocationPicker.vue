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
		<!-- Leaflet adds its own classes to the map element: a class binding there would wipe them on every toggle. -->
		<div class="h-64 w-full rounded-md overflow-hidden z-0" :class="{ 'opacity-60': disabled }">
			<div ref="mapElement" class="h-full w-full"></div>
		</div>
		<UButton color="neutral" variant="outline" icon="lucide:map-pin-off" class="self-start" :disabled="disabled" @click="remove">
			{{ $t("gallery.photo.edit.remove_location") }}
		</UButton>
	</div>
</template>
<script setup lang="ts">
import { ref } from "vue";
import { useLocationPicker } from "@/composables/photo/useLocationPicker";
import type { GpsFields } from "@/utils/gpsInput";

/**
 * Feature 131: the latitude, longitude and altitude fields of the v8 photo
 * edit form with their map (FR-131-10 … 12). The behaviour lives in
 * `useLocationPicker`, shared with v7.
 */
const fields = defineModel<GpsFields>({ required: true });
const props = defineProps<{ disabled: boolean }>();

const mapElement = ref<HTMLElement | undefined>(undefined);
const { state, update, remove } = useLocationPicker(fields, () => props.disabled, mapElement);
</script>
