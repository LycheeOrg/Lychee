<template>
	<div class="flex flex-col gap-2 w-full">
		<div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
			<div class="flex flex-col gap-1">
				<label for="gpsLatitude" class="text-sm text-muted-color">{{ $t("gallery.photo.details.latitude") }}</label>
				<InputText
					id="gpsLatitude"
					:model-value="fields.latitude"
					inputmode="decimal"
					:invalid="state.is_latitude_invalid"
					:disabled="disabled"
					:class="inputClass"
					@update:model-value="update('latitude', $event)"
				/>
			</div>
			<div class="flex flex-col gap-1">
				<label for="gpsLongitude" class="text-sm text-muted-color">{{ $t("gallery.photo.details.longitude") }}</label>
				<InputText
					id="gpsLongitude"
					:model-value="fields.longitude"
					inputmode="decimal"
					:invalid="state.is_longitude_invalid"
					:disabled="disabled"
					:class="inputClass"
					@update:model-value="update('longitude', $event)"
				/>
			</div>
			<div class="flex flex-col gap-1">
				<label for="gpsAltitude" class="text-sm text-muted-color">{{ $t("gallery.photo.details.altitude") }}</label>
				<InputText
					id="gpsAltitude"
					:model-value="fields.altitude"
					inputmode="decimal"
					:invalid="state.is_altitude_invalid"
					:disabled="disabled"
					:class="inputClass"
					@update:model-value="update('altitude', $event)"
				/>
			</div>
		</div>
		<!-- Leaflet adds its own classes to the map element: a class binding there would wipe them on every toggle. -->
		<div class="h-64 w-full rounded-md overflow-hidden z-0" :class="{ 'opacity-60': disabled }">
			<div ref="mapElement" class="h-full w-full"></div>
		</div>
		<!-- A label prop, not slot text: PrimeVue sizes a button with an icon and no label as icon-only. -->
		<Button
			severity="secondary"
			outlined
			icon="pi pi-times"
			:label="$t('gallery.photo.edit.remove_location')"
			class="self-start"
			:disabled="disabled"
			@click="remove"
		/>
	</div>
</template>
<script setup lang="ts">
import { computed, ref } from "vue";
import InputText from "primevue/inputtext";
import Button from "primevue/button";
import { useLocationPicker } from "@/composables/photo/useLocationPicker";
import type { GpsFields } from "@/utils/gpsInput";

/**
 * Feature 131: the latitude, longitude and altitude fields of the v7 photo
 * edit form with their map (FR-131-10 … 12). The behaviour lives in
 * `useLocationPicker`, shared with v8.
 */
const fields = defineModel<GpsFields>({ required: true });
const props = defineProps<{ disabled: boolean }>();

const mapElement = ref<HTMLElement | undefined>(undefined);
const { state, update, remove } = useLocationPicker(fields, () => props.disabled, mapElement);

// As the v7 `InputText` wrapper: an underline only, dashed while disabled like the taken date.
const inputClass = computed(() => ({
	"border-0 w-full border-b hover:border-b-primary-400 focus:border-b-primary-400": true,
	"border-dashed": props.disabled,
}));
</script>
