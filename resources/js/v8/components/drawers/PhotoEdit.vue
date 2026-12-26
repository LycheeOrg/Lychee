<template>
	<UModal v-model:open="isEditOpen" fullscreen :title="modalTitle" :close="{ icon: 'lucide:x' }">
		<template #body>
			<div class="w-full max-w-4xl mx-auto">
				<form v-if="photo" class="w-full flex flex-col md:gap-y-4 md:grid md:grid-cols-[200px_minmax(auto,1fr)] justify-center">
					<label for="title" class="font-bold self-center">{{ $t("gallery.photo.edit.set_title") }}</label>
					<UInput id="title" v-model="title" :color="!title ? 'error' : undefined" />

					<label for="description" class="font-bold mt-4 md:mt-0">{{ $t("gallery.photo.edit.set_description") }}</label>
					<div class="flex flex-col gap-1">
						<UTextarea id="description" v-model="descriptionForInput" class="w-full h-48" :rows="5" />
						<DescriptionCounter :value="descriptionForInput" />
					</div>

					<label for="tags" class="font-bold h-11 mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.set_tags") }}</label>
					<TagsInput id="tags" v-model="tags" :add="true" :placeholder="$t('gallery.photo.edit.no_tags')" />
					<label for="uploadDate" class="font-bold mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.set_created_at") }}</label>
					<InputDatePicker
						id="uploadDate"
						v-model="uploadDate"
						granularity="second"
						:label="$t('gallery.photo.edit.set_created_at')"
						:color="!uploadDate ? 'error' : undefined"
						:highlight="!uploadDate"
					/>

					<label for="takenAtDate" class="font-bold mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.set_taken_at") }}</label>

					<div class="flex">
						<div class="flex items-center pr-2 border-t-0 rounded-t-none">
							<UTooltip :text="$t('gallery.photo.edit.modify_taken_at')">
								<UCheckbox v-model="is_taken_at_modified" />
							</UTooltip>
						</div>
						<InputDatePicker
							id="takenAtDate"
							v-model="takenAtDate"
							granularity="second"
							:label="$t('gallery.photo.edit.set_taken_at')"
							:disabled="!is_taken_at_modified"
							class="w-full"
						/>
						<USelectMenu
							v-model="takenAtTzOption"
							:items="timeZoneOptions"
							label-key="label"
							:disabled="!is_taken_at_modified"
							class="border-none"
						>
							<template #item-label="{ item }">{{ item.label }}</template>
						</USelectMenu>
					</div>
					<div></div>
					<div
						class="mt-0 md:-mt-2 text-sm text-muted"
						v-html="sprintf($t('gallery.photo.edit.set_taken_at_info'), '<span class=\'text-warning-600\'>*</span>')"
					></div>

					<template v-if="is_gps_shown">
						<label for="isGpsModified" class="font-bold mt-4 md:mt-0">{{ $t("gallery.photo.edit.set_location") }}</label>
						<div class="flex">
							<div class="flex items-start pr-2 pt-7">
								<UTooltip :text="$t('gallery.photo.edit.modify_location')">
									<UCheckbox id="isGpsModified" v-model="is_gps_modified" />
								</UTooltip>
							</div>
							<LocationPicker :key="photo_id" v-model="gpsFields" :disabled="!is_gps_modified" />
						</div>
						<div></div>
						<div
							class="mt-0 md:-mt-2 text-sm text-muted"
							v-html="sprintf($t('gallery.photo.edit.set_location_info'), '<span class=\'text-warning-600\'>*</span>')"
						></div>
					</template>

					<template v-if="!is_video">
						<label for="is360" class="font-bold mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.is_360") }}</label>
						<UCheckbox id="is360" v-model="is_360" class="self-center" />
					</template>

					<label for="license" class="font-bold mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.set_license") }}</label>
					<USelectMenu id="license" v-model="license" class="w-72" :items="licenseOptions" label-key="label">
						<template #default="{ modelValue }">{{ selectedLabel(modelValue) }}</template>
						<template #item-label="{ item }">{{ $t(item.label) }}</template>
					</USelectMenu>

					<template v-if="is_watermark_tone_shown">
						<span id="watermarkTone" class="font-bold mt-4 md:mt-0 self-center">{{ $t("gallery.photo.edit.set_watermark") }}</span>
						<UFieldGroup role="group" aria-labelledby="watermarkTone" class="self-center">
							<UButton
								v-for="tone in WATERMARK_TONES"
								:key="tone"
								size="sm"
								:color="watermark_tone === tone ? 'primary' : 'neutral'"
								:variant="watermark_tone === tone ? 'solid' : 'outline'"
								:aria-pressed="watermark_tone === tone"
								@click="watermark_tone = tone"
							>
								{{ $t(`gallery.photo.edit.watermark_tone_options.${tone}`) }}
							</UButton>
						</UFieldGroup>
					</template>
					<UButton color="primary" variant="solid" class="w-full col-span-2 justify-center font-bold mt-4 md:mt-0" @click="save">
						{{ $t("dialogs.button.save") }}
					</UButton>
				</form>
			</div>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { computed, onMounted, ref, Ref, shallowRef, watch } from "vue";
import { getLocalTimeZone, parseAbsolute, parseDateTime, toCalendarDateTime, type DateValue, type ZonedDateTime } from "@internationalized/date";
import { trans } from "laravel-vue-i18n";
import { licenseOptions, SelectOption, SelectBuilders, timeZoneOptions } from "@/config/constants";
import PhotoService from "@/services/photo-service";
import { useAppToast } from "@/v8/composables/useAppToast";
import { sprintf } from "@/utils/sprintf";
import { useRouter } from "vue-router";
import { usePhotoRoute } from "@/composables/photo/photoRoute";
import TagsInput from "@/v8/components/forms/basic/TagsInput.vue";
import DescriptionCounter from "@/v8/components/forms/basic/DescriptionCounter.vue";
import InputDatePicker from "@/v8/components/forms/basic/InputDatePicker.vue";
import LocationPicker from "@/v8/components/forms/basic/LocationPicker.vue";
import TagsService from "@/services/tags-service";
import AlbumService from "@/services/album-service";
import { usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";
import { buildGpsPayload, copySavedPosition, gpsFieldsOf, type GpsFields } from "@/utils/gpsInput";

const photoStore = usePhotoStore();
const lycheeStore = useLycheeStateStore();

const { photo } = storeToRefs(photoStore);

const toast = useAppToast();
const router = useRouter();
const { getParentId } = usePhotoRoute(router);
const isEditOpen = defineModel("isEditOpen", { default: false }) as Ref<boolean>;

// "Edit Photo: <title>", falling back to the plain title while the photo is still loading.
const modalTitle = computed(() =>
	photo.value?.title ? trans("gallery.photo.edit.edit_title_with_name", { title: photo.value.title }) : trans("gallery.photo.edit.edit_title"),
);

const photo_id = ref<string | undefined>(undefined);
const title = ref<string | undefined>(undefined);
const description = ref<string | undefined>(undefined);
// Wall-clock date and time, without the offset (kept in uploadTz / takenAtTz).
const uploadDate = shallowRef<DateValue | undefined>(undefined);
const takenAtDate = shallowRef<DateValue | undefined>(undefined);
const tags = ref<string[]>([]);
const is_taken_at_modified = ref<boolean>(false);
const is_360 = ref<boolean>(false);
const is_video = ref<boolean>(false);

// Feature 131: without the coordinates on display the form does not know them, and leaves them untouched.
// Q-131-11 A: a struct-of-arrays tile carries no position until its details are merged into it.
const is_gps_shown = computed(() => lycheeStore.is_gps_coordinate_display_enabled && !photoStore.isDetailPending);
const is_gps_modified = ref<boolean>(false);
const gpsFields = ref<GpsFields>({ latitude: "", longitude: "", altitude: "" });

// Feature 140 (FR-140-13): the photo carries a tone only while the light/dark choice is active.
const WATERMARK_TONES: App.Enum.WatermarkTone[] = ["auto", "light", "dark"];
const watermark_tone = ref<App.Enum.WatermarkTone | null>(null);
const is_watermark_tone_shown = computed(() => (photo.value?.watermark_tone ?? null) !== null && !photoStore.isDetailPending);
function selectedLabel<T>(option: SelectOption<T> | undefined): string {
	// A single space (matching USelectMenu's own placeholder fallback) keeps the
	// trigger's line box at its normal height; an empty string collapses it.
	return option ? trans(option.label) : " ";
}

const license = ref<SelectOption<App.Enum.LicenseType> | undefined>(undefined);
const uploadTz = ref<string | undefined>(undefined);
const takenAtTz = ref<string | undefined>(undefined);

// UTextarea's v-model requires `string | undefined` (no null).
const descriptionForInput = computed<string | undefined>({
	get: () => description.value ?? undefined,
	set: (v) => {
		description.value = v;
	},
});

const takenAtTzOption = computed<SelectOption<string> | undefined>({
	get: () => timeZoneOptions.find((o) => o.value === takenAtTz.value),
	set: (v) => {
		takenAtTz.value = v?.value;
	},
});

// A v2 resource date carries the offset of the zone to edit it in: "2024-03-12T10:20:30+01:00".
// A v3 tile carries the raw column value, in UTC and without offset: "2024-03-12 10:20:30.000000".
const RESOURCE_DATE = /^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})(?:\.\d+)?([+-]\d{2}:\d{2}|Z)?$/;

type EditableDate = { wallClock: DateValue; offset: string };

// The wall clock and offset the form edits. A UTC value is moved into `zone` first.
// No JS Date in between: a time the browser's time zone skips would move by an hour.
function editableDate(value: string, zone: string): EditableDate | undefined {
	const match = RESOURCE_DATE.exec(value);
	if (match === null) {
		return undefined;
	}
	const [, day, time, offset] = match;
	if (offset !== undefined) {
		return { wallClock: parseDateTime(`${day}T${time}`), offset: offset === "Z" ? "+00:00" : offset };
	}
	const zoned = utcIn(`${day}T${time}Z`, zone);
	return { wallClock: toCalendarDateTime(zoned), offset: offsetString(zoned.offset) };
}

// In UTC when the browser does not know the zone (an offset zone such as "+02:00" in an older engine).
function utcIn(iso: string, zone: string): ZonedDateTime {
	try {
		return parseAbsolute(iso, zone);
	} catch {
		return parseAbsolute(iso, "UTC");
	}
}

// "+01:00" for an offset of 3 600 000 ms.
function offsetString(milliseconds: number): string {
	const minutes = Math.round(Math.abs(milliseconds) / 60000);
	const pad = (n: number) => n.toString().padStart(2, "0");
	return `${milliseconds < 0 ? "-" : "+"}${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
}

// Back to "YYYY-MM-DDTHH:mm:ss", seconds included.
function wallClockString(value: DateValue): string {
	return toCalendarDateTime(value).toString();
}

// What the form edits, as read from a photo.
type FormValues = {
	title: string | undefined;
	description: string | undefined;
	tags: string[];
	uploadDate: DateValue | undefined;
	uploadTz: string | undefined;
	is_taken_at_modified: boolean;
	takenAtDate: DateValue | undefined;
	takenAtTz: string | undefined;
	license: SelectOption<App.Enum.LicenseType> | undefined;
	is_360: boolean;
	is_video: boolean;
	is_gps_modified: boolean;
	gpsFields: GpsFields;
	watermark_tone: App.Enum.WatermarkTone | null;
};

const form: { [K in keyof FormValues]: Ref<FormValues[K]> } = {
	title,
	description,
	tags,
	uploadDate,
	uploadTz,
	is_taken_at_modified,
	takenAtDate,
	takenAtTz,
	license,
	is_360,
	is_video,
	is_gps_modified,
	gpsFields,
	watermark_tone,
};
const FORM_KEYS = Object.keys(form) as (keyof FormValues)[];

// Q-131-15 A: each field as last loaded, serialized, so a field the user changed can be told apart.
let loaded: Partial<Record<keyof FormValues, string>> = {};

function formValuesOf(photoToEdit: App.Http.Resources.Models.PhotoResource): FormValues {
	// A v3 upload date in the viewer's zone, as the v3 sidebar shows it; a v3 taken date in the photo's own.
	const upload = editableDate(photoToEdit.created_at, getLocalTimeZone());
	const taken = photoToEdit.taken_at === null ? undefined : editableDate(photoToEdit.taken_at, photoToEdit.taken_at_orig_tz ?? "UTC");

	return {
		title: photoToEdit.title,
		description: photoToEdit.description,
		tags: photoToEdit.tags.map((t) => t.name),
		uploadDate: upload?.wallClock,
		uploadTz: upload?.offset,
		is_taken_at_modified: photoToEdit.precomputed.is_taken_at_modified,
		takenAtDate: taken?.wallClock,
		takenAtTz: taken?.offset,
		license: SelectBuilders.buildLicense(photoToEdit.license),
		is_360: photoToEdit.precomputed.is_360,
		is_video: photoToEdit.precomputed.is_video,
		is_gps_modified: photoToEdit.precomputed.is_gps_modified,
		gpsFields: gpsFieldsOf(photoToEdit),
		watermark_tone: photoToEdit.watermark_tone ?? null,
	};
}

function serialized(value: unknown): string {
	return JSON.stringify(value) ?? "";
}

function setField<K extends keyof FormValues>(key: K, values: FormValues) {
	form[key].value = values[key];
}

function remember(values: FormValues) {
	loaded = Object.fromEntries(FORM_KEYS.map((key) => [key, serialized(values[key])]));
}

// Every field: another photo, or the one just saved.
function load(photoToEdit: App.Http.Resources.Models.PhotoResource) {
	photo_id.value = photoToEdit.id;
	const values = formValuesOf(photoToEdit);
	FORM_KEYS.forEach((key) => setField(key, values));
	remember(values);
}

// Q-131-15 A: the details merged into the photo being edited fill the fields the user has not changed.
function refresh(photoToEdit: App.Http.Resources.Models.PhotoResource) {
	const values = formValuesOf(photoToEdit);
	FORM_KEYS.filter((key) => serialized(form[key].value) === loaded[key]).forEach((key) => setField(key, values));
	remember(values);
}

function save() {
	if (!photo_id.value || !title.value || !uploadDate.value) {
		return;
	}

	const gps = buildGpsPayload({ is_shown: is_gps_shown.value, is_modified: is_gps_modified.value, fields: gpsFields.value });
	if (gps === null) {
		return;
	}

	// Sent only when changed: a value from a cached listing sent back would re-stamp the photo (FR-140-13).
	const tone =
		is_watermark_tone_shown.value && watermark_tone.value !== null && serialized(watermark_tone.value) !== loaded.watermark_tone
			? { watermark_tone: watermark_tone.value }
			: {};

	let takenDate = null;
	if (takenAtDate.value !== undefined) {
		takenDate = wallClockString(takenAtDate.value) + (takenAtTz.value ?? "");
	}

	PhotoService.update(photo_id.value, getParentId() ?? null, {
		title: title.value,
		description: description.value ?? "",
		tags: tags.value ?? [],
		license: license.value?.value ?? "none",
		upload_date: wallClockString(uploadDate.value) + (uploadTz.value ?? ""),
		taken_at: is_taken_at_modified.value ? takenDate : null,
		is_360: is_video.value ? undefined : is_360.value,
		...gps,
		...tone,
	}).then((response) => {
		toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 });
		// Clear cache of tags just in case we added any.
		TagsService.clearCache();
		// Update the parent album cache.
		// This is needed to ensure that the album view is updated with the new photo data
		// and that the tags input is updated with the new tags.
		AlbumService.clearCache(getParentId());
		// A save that resolves after another photo was opened must not touch that photo or its form
		// (the editor stays mounted while closed, so the form would otherwise keep the old photo's id).
		if (photo.value?.id !== response.data.id) {
			return;
		}
		// Feature 082: switch the open photo (and its thumb) to or from the sphere view right away.
		photo.value.precomputed.is_360 = response.data.precomputed.is_360;
		photo.value.panorama = response.data.panorama;
		copySavedPosition(photo.value, response.data);
		photo.value.watermark_tone = response.data.watermark_tone;
		// A changed tone re-stamps the copies: on the sync queue the response names the new files (FR-140-12).
		if ("watermark_tone" in tone) {
			photo.value.size_variants = response.data.size_variants;
		}
		load(response.data);
	});
}

onMounted(() => {
	if (photoStore.photo) {
		load(photoStore.photo);
	}
});

watch(
	// Also once the details are merged into the open photo: the same object, read again (Q-131-11 A, Q-131-15 A).
	() => [photo.value, photoStore.isDetailPending] as const,
	([newPhoto], [oldPhoto]) => {
		if (newPhoto === undefined) {
			photo_id.value = undefined;
		} else if (newPhoto === oldPhoto) {
			refresh(newPhoto);
		} else {
			load(newPhoto);
		}
	},
);
</script>
