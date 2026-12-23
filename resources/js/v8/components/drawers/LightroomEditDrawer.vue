<template>
	<USidebar
		v-model:open="open"
		id="lychee_lightroom_container"
		:side="isLTR() ? 'right' : 'left'"
		:style="{ '--sidebar-width': '25rem' }"
		:ui="{
			container:
				'border-l-0 bg-white dark:bg-neutral-900' +
				(is_full_screen ? '' : ' top-(--ui-header-height) h-[calc(100%-var(--ui-header-height))]'),
			gap: 'h-[calc(100%-var(--ui-header-height))]',
			body: 'gap-0',
		}"
		:aria-label="$t('gallery.lightroom.title')"
		:menu="{ ui: { content: SCROLLING_DRAWER_CLASS } }"
	>
		<LightroomHistogram v-if="histogram !== null" v-model:region="hoveredRegion" class="mb-3" :histogram="histogram" :caption="regionCaption" />
		<p v-if="isPreview" data-part="preview-banner" class="mb-3 rounded-md bg-elevated px-3 py-2 text-xs text-toned">
			{{ $t("gallery.lightroom.preview_text") }}
		</p>
		<div v-if="loading" class="flex items-center gap-2 text-muted">
			<LycheeLoadingIcon fast class="inline-block text-xl" />
			{{ $t("gallery.lightroom.loading") }}
		</div>
		<div v-else-if="failed" class="text-warning-600">⚠ {{ $t("gallery.lightroom.error") }}</div>
		<div v-else-if="response !== undefined && response.edit === null" class="text-muted">{{ $t("gallery.lightroom.empty") }}</div>
		<template v-else-if="response?.edit">
			<p v-if="summary !== ''" class="pb-2 text-xs text-muted">{{ summary }}</p>
			<div class="flex items-center justify-between gap-2 pb-3">
				<USwitch v-model="showAll" size="sm" :label="$t('gallery.lightroom.show_all')" />
				<UButton v-if="response.can_export_preset" size="sm" variant="soft" icon="lucide:download" @click="exportPreset">
					{{ $t("gallery.lightroom.export_preset") }}
				</UButton>
				<UTooltip v-else-if="isPreview" :text="$t('gallery.lightroom.preset_only_se')">
					<UButton size="sm" variant="soft" icon="lucide:download" disabled>
						{{ $t("gallery.lightroom.export_preset") }}
					</UButton>
				</UTooltip>
			</div>
			<section v-for="group in groups" :key="group.key" class="border-t border-default">
				<div class="flex items-center gap-2">
					<LightroomCurveChannels v-if="group.curves !== undefined && isExpanded(group.key)" v-model="channel" />
					<button
						type="button"
						class="flex flex-1 cursor-pointer items-center justify-end gap-2 py-2 text-sm font-semibold text-toned hover:text-highlighted focus-visible:outline-2 focus-visible:outline-primary"
						:aria-expanded="isExpanded(group.key)"
						@click="toggleGroup(group.key)"
					>
						<span>{{ $t(`gallery.lightroom.groups.${group.key}`) }}</span>
						<svg viewBox="0 0 8 8" class="size-2 fill-current rtl:-scale-x-100" aria-hidden="true">
							<path :d="isExpanded(group.key) ? TRIANGLE_OPEN : TRIANGLE_CLOSED" />
						</svg>
					</button>
				</div>
				<div v-if="isExpanded(group.key)" class="flex flex-col gap-4 pb-4">
					<LightroomToneCurve v-if="group.curves" :curves="group.curves" :channel="channel" :histogram="histogram" />
					<div v-if="group.wheels" class="grid gap-x-3" :class="group.wheels.length === 4 ? 'grid-cols-4' : 'grid-cols-3'">
						<LightroomColourWheel v-for="wheel in group.wheels" :key="wheel.key" :wheel="wheel" />
					</div>
					<div v-if="group.sections.length > 0" class="flex flex-col gap-3">
						<div v-for="(section, s) in group.sections" :key="s">
							<h3 v-if="section.title !== null" class="mb-1 text-xs font-medium text-toned">{{ section.title }}</h3>
							<dl class="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)_3.75rem] items-center gap-x-3 gap-y-0 text-xs">
								<template v-for="(row, r) in section.rows" :key="r">
									<dt class="leading-tight" :class="isLit(group.key, row.label) ? 'text-highlighted' : 'text-muted'">
										{{ row.label }}
									</dt>
									<dd v-if="row.gauge !== undefined"><LightroomGauge :gauge="row.gauge" /></dd>
									<dd
										class="text-end tabular-nums"
										:class="[row.gauge === undefined ? 'col-span-2' : '', isLit(group.key, row.label) ? 'text-highlighted' : '']"
										dir="ltr"
									>
										{{ row.value }}
									</dd>
								</template>
							</dl>
						</div>
					</div>
				</div>
			</section>
		</template>
	</USidebar>
</template>

<script setup lang="ts">
/**
 * Feature 132, FR-132-13 (UI-132-01, UI-132-02): the Lightroom develop edit
 * of the open photo, in a drawer beside the photo (D9: never with the
 * details). `d` toggles it whenever the user may see edits; the dock shows
 * a button on photos that have one (Q-132-09).
 */
import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import { defineShortcuts } from "@nuxt/ui/composables/defineShortcuts";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import LightroomToneCurve from "@/v8/components/drawers/LightroomToneCurve.vue";
import LightroomGauge from "@/v8/components/drawers/LightroomGauge.vue";
import LightroomColourWheel from "@/v8/components/drawers/LightroomColourWheel.vue";
import LightroomCurveChannels from "@/v8/components/drawers/LightroomCurveChannels.vue";
import LightroomHistogram from "@/v8/components/drawers/LightroomHistogram.vue";
import { usePhotoHistogram } from "@/v8/composables/photo/photoHistogram";
import type { HistogramRegion } from "@/v8/utils/histogram";
import type { CurveChannel } from "@/v8/utils/lightroomScales";
import LightroomService from "@/services/lightroom-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLightroomEditsStore } from "@/stores/LightroomEditsState";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLightroomControls } from "@/v8/composables/photo/lightroom";
import { lightroomGroups, regionValue } from "@/v8/utils/lightroomEdit";
import { previewEdit } from "@/v8/utils/lightroomPreview";
import { lightroomPrefetchIds } from "@/utils/photoView";
import { useLtRorRtL } from "@/utils/Helpers";
import { SCROLLING_DRAWER_CLASS } from "@/v8/utils/wheelTarget";

const { isLTR } = useLtRorRtL();
const albumStore = useAlbumStore();
const photoStore = usePhotoStore();
const photosStore = usePhotosStore();
const lightroomEdits = useLightroomEditsStore();
const togglableStore = useTogglablesStateStore();
const { is_lightroom_open, are_details_open, is_full_screen, lightroom_show_all: showAll } = storeToRefs(togglableStore);
const { controls, toggle, hasVisibleEdit } = useLightroomControls();
// SE preview (FR-132-19): a generated edit, a banner, Preset disabled.
const isPreview = computed(() => controls.value.preview);

const open = computed({
	get: () => is_lightroom_open.value && controls.value.canToggle,
	set: (value: boolean) => (is_lightroom_open.value = value),
});

// D9: the Lightroom drawer and the details drawer never show together.
watch(is_lightroom_open, (value) => value && (are_details_open.value = false));
watch(are_details_open, (value) => value && (is_lightroom_open.value = false));

// The photo's histogram, read in the browser from the image shown (Q-132-12 A).
const histogram = usePhotoHistogram(open);

// Hovering the histogram lights a region, captions it with the edit's value and
// lights the Basic row of the same name, as in Lightroom (owner 2026-12-13).
const hoveredRegion = ref<HistogramRegion | null>(null);
const regionLabel = computed(() => (hoveredRegion.value === null ? null : trans(`gallery.lightroom.fields.${hoveredRegion.value}`)));
const regionCaption = computed(() => {
	if (hoveredRegion.value === null || regionLabel.value === null) {
		return null;
	}
	const value = response.value?.edit ? regionValue(response.value.edit, hoveredRegion.value) : null;
	return value === null ? regionLabel.value : `${regionLabel.value} ${value}`;
});
function isLit(group: string, label: string): boolean {
	return group === "basic" && label === regionLabel.value;
}

defineShortcuts(computed(() => (togglableStore.is_modal_open ? {} : { d: () => photoStore.isLoaded && toggle() })));

// What is known of the edit of the photo and album open: the store keeps every reply, so one for a
// photo or album the user has left, or that came after the drawer closed, changes nothing here.
const entry = computed(() => {
	const albumId = albumStore.albumId;
	const photoId = photoStore.photo?.id;
	if (!open.value || isPreview.value || albumId === undefined || photoId === undefined) {
		return undefined;
	}
	return lightroomEdits.get(albumId, photoId);
});
const loading = computed(() => entry.value?.status === "loading");
const failed = computed(() => entry.value?.status === "failed");
const response = computed<App.Http.Resources.Lightroom.LightroomEditResponse | undefined>(() => {
	const photoId = photoStore.photo?.id;
	// SE preview (FR-132-19): an edit generated for this photo, never the server's.
	if (open.value && isPreview.value && photoId !== undefined) {
		return { edit: previewEdit(photoId), can_export_preset: false };
	}
	return entry.value?.status === "loaded" ? entry.value.response : undefined;
});

watch(
	[open, isPreview, () => photoStore.photo?.id, () => albumStore.albumId],
	([isOpen, preview, photoId, albumId]) => {
		if (isOpen && !preview && photoId !== undefined && albumId !== undefined) {
			lightroomEdits.load(albumId, photoId);
		}
	},
	{ immediate: true },
);

// While open, the edits of the next photos with one the user may see are loaded ahead, so moving
// to them shows the edit at once. Declared after the watcher above: the shown photo is asked first.
const prefetchIds = computed(() => {
	const photoId = photoStore.photo?.id;
	if (!open.value || isPreview.value || albumStore.albumId === undefined || photoId === undefined) {
		return [];
	}
	return lightroomPrefetchIds(photosStore.photos, photoId, hasVisibleEdit);
});
watch(
	prefetchIds,
	(ids) => {
		if (ids.length > 0 && albumStore.albumId !== undefined) {
			lightroomEdits.prefetch(albumStore.albumId, ids);
		}
	},
	{ immediate: true },
);

// "Show all" (owner 2026-12-13): the values at 0 too; kept in the store like the closed panels.
// The tone curve shown, picked on the panel's header line (owner 2026-12-13).
const channel = ref<CurveChannel>("all");
const groups = computed(() => (response.value?.edit ? lightroomGroups(response.value.edit, trans, { all: showAll.value }) : []));

const summary = computed(() => {
	const edit = response.value?.edit;
	if (!edit) {
		return "";
	}
	return [
		edit.process_version !== null ? `${trans("gallery.lightroom.process")} ${edit.process_version}` : null,
		edit.camera_profile,
		typeof edit.look?.name === "string" ? edit.look.name : null,
		edit.is_monochrome ? trans("gallery.lightroom.monochrome") : null,
	]
		.filter((part): part is string => part !== null && part !== "")
		.join(" · ");
});

/** Lightroom's panel triangles: pointing at the title when closed (mirrored in RTL), down when open. */
const TRIANGLE_CLOSED = "M6 0.5 L6 7.5 L1.5 4 Z";
const TRIANGLE_OPEN = "M0.5 2 L7.5 2 L4 6.5 Z";

// Every panel opens by default; the ones the user closes stay closed in the
// store, through closing and reopening the drawer (owner 2026-12-13).
function isExpanded(key: string): boolean {
	return togglableStore.isLightroomGroupOpen(key);
}
function toggleGroup(key: string) {
	togglableStore.toggleLightroomGroup(key);
}

function exportPreset() {
	const albumId = albumStore.albumId;
	const photoId = photoStore.photo?.id;
	if (albumId !== undefined && photoId !== undefined) {
		window.location.href = LightroomService.presetUrl(albumId, photoId);
	}
}
</script>
