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
			header: 'text-center text-2xl font-bold',
		}"
		:title="$t('gallery.lightroom.title')"
	>
		<div v-if="loading" class="flex items-center gap-2 text-muted">
			<LycheeLoadingIcon fast class="inline-block text-xl" />
			{{ $t("gallery.lightroom.loading") }}
		</div>
		<div v-else-if="failed" class="text-warning-600">⚠ {{ $t("gallery.lightroom.error") }}</div>
		<div v-else-if="response !== undefined && response.edit === null" class="text-muted">{{ $t("gallery.lightroom.empty") }}</div>
		<template v-else-if="response?.edit">
			<div class="flex items-center justify-between gap-2 mb-2">
				<span class="text-sm text-muted">{{ summary }}</span>
				<UButton v-if="response.can_export_preset" size="sm" variant="soft" icon="lucide:download" @click="exportPreset">
					{{ $t("gallery.lightroom.export_preset") }}
				</UButton>
			</div>
			<section v-for="group in groups" :key="group.key">
				<button
					type="button"
					class="w-full flex items-center justify-between text-highlighted text-base font-bold mt-3 mb-1 cursor-pointer"
					:aria-expanded="isExpanded(group.key)"
					@click="toggleGroup(group.key)"
				>
					<span>{{ $t(`gallery.lightroom.groups.${group.key}`) }}</span>
					<UIcon :name="isExpanded(group.key) ? 'lucide:chevron-down' : 'lucide:chevron-right'" />
				</button>
				<div v-if="isExpanded(group.key)">
					<LightroomToneCurve v-if="group.curves" :curves="group.curves" class="mb-2" />
					<dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-0.5 text-sm">
						<template v-for="row in group.rows" :key="row.label">
							<dt class="text-muted">{{ row.label }}</dt>
							<dd class="text-right tabular-nums" dir="ltr">{{ row.value }}</dd>
						</template>
					</dl>
				</div>
			</section>
		</template>
	</USidebar>
</template>

<script setup lang="ts">
/**
 * Feature 131, FR-131-13 (UI-131-01, UI-131-02): the Lightroom develop edit
 * of the open photo, in a drawer beside the photo (D9: never with the
 * details). `d` toggles it whenever the user may see edits; the dock shows
 * a button on photos that have one (Q-131-09).
 */
import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import { defineShortcuts } from "@nuxt/ui/composables/defineShortcuts";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import LightroomToneCurve from "@/v8/components/drawers/LightroomToneCurve.vue";
import LightroomService from "@/services/lightroom-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLightroomControls } from "@/v8/composables/photo/lightroom";
import { lightroomGroups } from "@/v8/utils/lightroomEdit";
import { useLtRorRtL } from "@/utils/Helpers";

const { isLTR } = useLtRorRtL();
const albumStore = useAlbumStore();
const photoStore = usePhotoStore();
const togglableStore = useTogglablesStateStore();
const { is_lightroom_open, are_details_open, is_full_screen } = storeToRefs(togglableStore);
const { controls, toggle } = useLightroomControls();

const open = computed({
	get: () => is_lightroom_open.value && controls.value.canToggle,
	set: (value: boolean) => (is_lightroom_open.value = value),
});

// D9: the Lightroom drawer and the details drawer never show together.
watch(is_lightroom_open, (value) => value && (are_details_open.value = false));
watch(are_details_open, (value) => value && (is_lightroom_open.value = false));

defineShortcuts(computed(() => (togglableStore.is_modal_open ? {} : { d: () => photoStore.isLoaded && toggle() })));

const response = ref<App.Http.Resources.Lightroom.LightroomEditResponse | undefined>(undefined);
const loading = ref(false);
const failed = ref(false);

function load() {
	const albumId = albumStore.albumId;
	const photoId = photoStore.photo?.id;
	if (!open.value || albumId === undefined || photoId === undefined) {
		return;
	}

	loading.value = true;
	failed.value = false;
	LightroomService.get(albumId, photoId)
		.then((r) => {
			// The user may have moved on to another photo meanwhile.
			if (photoStore.photo?.id === photoId) {
				response.value = r.data;
			}
		})
		.catch(() => (failed.value = true))
		.finally(() => (loading.value = false));
}

watch([open, () => photoStore.photo?.id, () => albumStore.albumId], () => {
	response.value = undefined;
	load();
});
load();

const groups = computed(() => (response.value?.edit ? lightroomGroups(response.value.edit, trans) : []));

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

// "Basic" opens by default; the others on click.
const expanded = ref<Set<string>>(new Set(["basic"]));
function isExpanded(key: string): boolean {
	return expanded.value.has(key);
}
function toggleGroup(key: string) {
	const next = new Set(expanded.value);
	if (!next.delete(key)) {
		next.add(key);
	}
	expanded.value = next;
}

function exportPreset() {
	const albumId = albumStore.albumId;
	const photoId = photoStore.photo?.id;
	if (albumId !== undefined && photoId !== undefined) {
		window.location.href = LightroomService.presetUrl(albumId, photoId);
	}
}
</script>
