<template>
	<ul class="list-none p-0 m-0">
		<!-- Feature 134 (FR-134-18, UI-134-02): the versions of the photo, in the versions drawer.
		     The row of the version under the pointer in the comparison is emphasised (FR-134-19). -->
		<li
			v-for="version in versions"
			:key="version.version"
			:data-version="version.version"
			class="flex items-center gap-3 mb-1 p-1 rounded-md transition-colors"
			:class="versionsStore.pointed === version.version ? POINTED_CLASS : ''"
			:data-pointed="versionsStore.pointed === version.version ? '' : undefined"
		>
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
						:disabled="locked"
						:aria-label="$t('gallery.photo.versions.compare')"
						:aria-pressed="isCompared(version)"
						@click="compare(version)"
					/>
				</UTooltip>
				<UTooltip :text="$t('gallery.photo.versions.download')">
					<UButton icon="lucide:download" variant="ghost" color="neutral" size="xs" :disabled="locked" @click="download(version)" />
				</UTooltip>
				<UTooltip :text="$t('gallery.photo.versions.make_current')">
					<UButton icon="lucide:history" variant="ghost" color="neutral" size="xs" :disabled="locked" @click="askRestore(version)" />
				</UTooltip>
				<UTooltip :text="$t('gallery.photo.versions.delete')">
					<UButton icon="lucide:trash-2" variant="ghost" color="error" size="xs" :disabled="locked" @click="askDelete(version)" />
				</UTooltip>
			</template>
		</li>
	</ul>
</template>
<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import PhotoVersionsService from "@/services/photo-versions-service";
import AlbumService from "@/services/album-service";
import { isObjectUrl } from "@/services/asset-url";
import { sizeToUnit } from "@/utils/StatsSizeVariantToColours";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useConfirmDialog } from "@/v8/composables/useConfirmDialog";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";

const props = defineProps<{
	photoId: string | undefined;
	albumId: string | null;
}>();

const toast = useAppToast();
const { confirm } = useConfirmDialog();

// The list lives in a store, asked when the photo opens (Q-134-15 A); the comparison reads it too (FR-134-19).
const versionsStore = usePhotoVersionsStore();
const { versions } = storeToRefs(versionsStore);
const thumbs = ref<Record<number, string>>({});
/** A tinted background (owner 2026-12-19: no ring). */
const POINTED_CLASS = "bg-primary-500/10";
/** FR-134-18: no action while an upload of the photo is followed, or a version of it is made current or deleted. */
const locked = computed(() => versionsStore.areActionsLocked(props.photoId));
/** Counts the thumbnail reads: only the last list's are kept. */
let thumbsRead = 0;

function versionLabel(version: App.Http.Resources.Models.PhotoVersionResource): string {
	return version.is_current
		? trans("gallery.photo.versions.current")
		: trans("gallery.photo.versions.version", { number: String(version.version) });
}

function forgetThumbs() {
	Object.values(thumbs.value).forEach(forgetThumb);
	thumbs.value = {};
}

/** The thumbnails of the versions listed, read again when the list changes (numbers move after a delete). */
function readThumbs(photoId: string | undefined, list: App.Http.Resources.Models.PhotoVersionResource[]) {
	const mine = ++thumbsRead;
	forgetThumbs();
	if (photoId === undefined) {
		return;
	}
	list.filter((version) => version.thumb_url !== null).forEach((version) => {
		PhotoVersionsService.fileUrl(photoId, version.version, "thumb")
			.then((url) => keepThumb(mine, version.version, url))
			.catch(() => {
				// The placeholder icon stays.
			});
	});
}

function keepThumb(read: number, number: number, url: string) {
	if (read !== thumbsRead) {
		forgetThumb(url);
		return;
	}
	thumbs.value = { ...thumbs.value, [number]: url };
}

function forgetThumb(url: string) {
	if (isObjectUrl(url)) {
		URL.revokeObjectURL(url);
	}
}

watch([() => props.photoId, versions], ([photoId, list]) => readThumbs(photoId, list), { immediate: true });

onUnmounted(() => {
	thumbsRead++;
	forgetThumbs();
});

function isCompared(version: App.Http.Resources.Models.PhotoVersionResource): boolean {
	return versionsStore.isComparing(props.photoId) && versionsStore.compared?.left === version.version;
}

/** FR-134-19: the photo view compares this version with the current one; pressed again on the version compared, it ends the comparison. */
function compare(version: App.Http.Resources.Models.PhotoVersionResource) {
	versionsStore.toggleCompare(version.version);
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

/** A confirmation accepted once another photo is shown would act on a version of the photo left (S-134-62). */
function isStillShown(photoId: string | undefined): photoId is string {
	return photoId !== undefined && photoId === props.photoId;
}

function askRestore(version: App.Http.Resources.Models.PhotoVersionResource) {
	const photoId = props.photoId;
	const albumId = props.albumId;
	confirm({
		title: trans("gallery.photo.versions.make_current_title", { number: String(version.version) }),
		message: trans("gallery.photo.versions.make_current_message"),
		acceptLabel: trans("gallery.photo.versions.make_current"),
		severity: "warning",
	}).then((accepted) => {
		if (!accepted || !isStillShown(photoId)) {
			return;
		}
		versionsStore.closeCompare();
		versionsStore
			.restoreVersion(photoId, version.size_variant_id, albumId)
			.then((isOpen) => {
				// As after a rotation: the photo and its tiles are read again, unless the photo was left meanwhile.
				AlbumService.clearCache(albumId);
				if (isOpen) {
					location.reload();
				}
			})
			.catch((e) => {
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
			});
	});
}

function askDelete(version: App.Http.Resources.Models.PhotoVersionResource) {
	const photoId = props.photoId;
	confirm({
		title: trans("gallery.photo.versions.delete_title", { number: String(version.version) }),
		message: trans("gallery.photo.versions.delete_message"),
		acceptLabel: trans("gallery.photo.versions.delete"),
		severity: "danger",
	}).then((accepted) => {
		if (!accepted || !isStillShown(photoId)) {
			return;
		}
		// Numbers above the deleted version move down: the pair compared would change meaning.
		versionsStore.closeCompare();
		// The store reads the list again, unless the photo was left, and keeps the actions locked until then.
		versionsStore
			.deleteVersion(photoId, version.size_variant_id)
			.then(() => {
				toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("gallery.photo.versions.deleted"), life: 3000 });
			})
			.catch((e) => {
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
			});
	});
}
</script>
