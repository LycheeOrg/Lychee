<template>
	<!-- Feature 134 (FR-134-18, UI-134-02): older versions of the photo, for its editors, on Pro.
	     Hidden while there is only the current version, and when the server refuses (no edit right). -->
	<div v-if="versions.length > 1" id="photo-details-versions">
		<h2 class="text-highlighted text-base font-bold mt-4 mb-2">
			{{ $t("gallery.photo.versions.title") }}
		</h2>
		<ul class="list-none p-0 m-0">
			<li v-for="version in versions" :key="version.version" class="flex items-center gap-3 mb-2">
				<img
					v-if="thumbs[version.version]"
					:src="thumbs[version.version]"
					:alt="versionLabel(version)"
					class="w-10 h-10 rounded object-cover shrink-0"
				/>
				<div v-else class="w-10 h-10 rounded bg-neutral-800 flex items-center justify-center shrink-0">
					<UIcon name="lucide:image" class="text-muted" />
				</div>
				<div class="flex flex-col grow text-sm">
					<span :class="version.is_current ? 'font-bold' : ''">{{ versionLabel(version) }}</span>
					<span class="text-muted text-xs" dir="ltr">
						{{ version.width }}×{{ version.height }} · {{ sizeToUnit(version.filesize) }}
						<span v-if="version.has_raw"> · {{ $t("gallery.photo.versions.raw") }}</span>
					</span>
				</div>
				<template v-if="!version.is_current">
					<UTooltip v-if="versionsStore.canCompare(version)" :text="$t('gallery.photo.versions.compare')">
						<UButton
							icon="lucide:square-split-horizontal"
							variant="ghost"
							:color="isCompared(version) ? 'primary' : 'neutral'"
							size="xs"
							:disabled="busy"
							:aria-label="$t('gallery.photo.versions.compare')"
							:aria-pressed="isCompared(version)"
							@click="compare(version)"
						/>
					</UTooltip>
					<UTooltip :text="$t('gallery.photo.versions.download')">
						<UButton icon="lucide:download" variant="ghost" color="neutral" size="xs" :disabled="busy" @click="download(version)" />
					</UTooltip>
					<UTooltip :text="$t('gallery.photo.versions.make_current')">
						<UButton icon="lucide:history" variant="ghost" color="neutral" size="xs" :disabled="busy" @click="askRestore(version)" />
					</UTooltip>
					<UTooltip :text="$t('gallery.photo.versions.delete')">
						<UButton icon="lucide:trash-2" variant="ghost" color="error" size="xs" :disabled="busy" @click="askDelete(version)" />
					</UTooltip>
				</template>
			</li>
		</ul>
	</div>
</template>
<script setup lang="ts">
import { onUnmounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import { breakpointsTailwind, useBreakpoints } from "@vueuse/core";
import PhotoVersionsService from "@/services/photo-versions-service";
import AlbumService from "@/services/album-service";
import { isObjectUrl } from "@/services/asset-url";
import { sizeToUnit } from "@/utils/StatsSizeVariantToColours";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useConfirmDialog } from "@/v8/composables/useConfirmDialog";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { useTogglablesStateStore } from "@/stores/ModalsState";

const props = defineProps<{
	photoId: string | undefined;
	albumId: string | null;
	isOpen: boolean;
}>();

const toast = useAppToast();
const { confirm } = useConfirmDialog();

// The list lives in a store: the comparison in the photo view reads it too (FR-134-19).
const versionsStore = usePhotoVersionsStore();
const { versions } = storeToRefs(versionsStore);
const togglableStore = useTogglablesStateStore();
/** Below `lg` the drawer is a slide-over that covers the photo (Nuxt UI `USidebar`). */
const coversPhoto = useBreakpoints(breakpointsTailwind).smaller("lg");
const thumbs = ref<Record<number, string>>({});
const busy = ref(false);
let cachedPhotoId: string | null = null;

function versionLabel(version: App.Http.Resources.Models.PhotoVersionResource): string {
	return version.is_current
		? trans("gallery.photo.versions.current")
		: trans("gallery.photo.versions.version", { number: String(version.version) });
}

function forgetThumbs() {
	Object.values(thumbs.value)
		.filter(isObjectUrl)
		.forEach((url) => URL.revokeObjectURL(url));
	thumbs.value = {};
}

function load(photoId: string) {
	PhotoVersionsService.list(photoId)
		.then((response) => {
			if (cachedPhotoId !== photoId) {
				return;
			}
			versionsStore.setVersions(photoId, response.data.versions);
			forgetThumbs();
			response.data.versions
				.filter((version) => version.thumb_url !== null)
				.forEach((version) => {
					PhotoVersionsService.fileUrl(photoId, version.version, "thumb")
						.then((url) => {
							if (cachedPhotoId === photoId) {
								thumbs.value = { ...thumbs.value, [version.version]: url };
							}
						})
						.catch(() => {
							// The placeholder icon stays.
						});
				});
		})
		.catch(() => {
			// No edit right, or not Pro: the section stays hidden.
			if (cachedPhotoId === photoId) {
				versionsStore.setVersions(photoId, []);
			}
		});
}

/** Fetched when the drawer is open, once per photo. */
watch(
	[() => props.isOpen, () => props.photoId],
	([isOpen, photoId]) => {
		if (!isOpen || photoId === undefined || photoId === cachedPhotoId) {
			return;
		}
		cachedPhotoId = photoId;
		versionsStore.setVersions(photoId, []);
		forgetThumbs();
		load(photoId);
	},
	{ immediate: true },
);

onUnmounted(forgetThumbs);

function isCompared(version: App.Http.Resources.Models.PhotoVersionResource): boolean {
	return versionsStore.isComparing(props.photoId) && versionsStore.compared?.left === version.version;
}

/** FR-134-19: the photo view compares this version with the current one; the drawer gives way where it covers the photo. */
function compare(version: App.Http.Resources.Models.PhotoVersionResource) {
	versionsStore.openCompare(version.version);
	if (coversPhoto.value) {
		togglableStore.are_details_open = false;
	}
}

function download(version: App.Http.Resources.Models.PhotoVersionResource) {
	if (props.photoId === undefined) {
		return;
	}
	const photoId = props.photoId;
	PhotoVersionsService.fileUrl(photoId, version.version, "original")
		.then((url) => {
			const link = document.createElement("a");
			link.href = url;
			link.download = "";
			link.target = "_blank";
			link.click();
			if (isObjectUrl(url)) {
				setTimeout(() => URL.revokeObjectURL(url), 60_000);
			}
		})
		.catch(() => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans("gallery.photo.versions.download_failed"), life: 3000 });
		});
}

function askRestore(version: App.Http.Resources.Models.PhotoVersionResource) {
	confirm({
		title: trans("gallery.photo.versions.make_current_title", { number: String(version.version) }),
		message: trans("gallery.photo.versions.make_current_message"),
		acceptLabel: trans("gallery.photo.versions.make_current"),
		severity: "warning",
	}).then((accepted) => {
		if (!accepted || props.photoId === undefined) {
			return;
		}
		busy.value = true;
		versionsStore.closeCompare();
		PhotoVersionsService.restore(props.photoId, version.version, props.albumId)
			.then(() => {
				// As after a rotation: the photo and its tiles are read again.
				AlbumService.clearCache(props.albumId);
				location.reload();
			})
			.catch((e) => {
				busy.value = false;
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
			});
	});
}

function askDelete(version: App.Http.Resources.Models.PhotoVersionResource) {
	confirm({
		title: trans("gallery.photo.versions.delete_title", { number: String(version.version) }),
		message: trans("gallery.photo.versions.delete_message"),
		acceptLabel: trans("gallery.photo.versions.delete"),
		severity: "danger",
	}).then((accepted) => {
		if (!accepted || props.photoId === undefined) {
			return;
		}
		const photoId = props.photoId;
		busy.value = true;
		// Numbers above the deleted version move down: the pair compared would change meaning.
		versionsStore.closeCompare();
		PhotoVersionsService.delete(photoId, version.version)
			.then(() => {
				toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("gallery.photo.versions.deleted"), life: 3000 });
				load(photoId);
			})
			.catch((e) => {
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
			})
			.finally(() => {
				busy.value = false;
			});
	});
}
</script>
