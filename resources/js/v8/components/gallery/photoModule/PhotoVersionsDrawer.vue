<template>
	<aside
		id="lychee_versions_container"
		:data-placement="props.placement"
		:aria-label="$t('gallery.photo.versions.title')"
		class="flex flex-col min-h-0 bg-white dark:bg-neutral-900 border-default"
		:class="[SCROLLING_DRAWER_CLASS, PLACEMENTS[props.placement]]"
	>
		<!-- Feature 134 (FR-134-18, UI-134-02): the versions of the open photo in a drawer of their own, opened with
		     the comparison from the header (Q-134-16 A). A panel of the photo view's layout, never an overlay, so the
		     photo or comparison stays usable: beside it on the end side, or below it on a screen taller than wide
		     and narrower than `lg` (Q-134-17 A). Its content scrolls with the wheel, which never changes photo. -->
		<div class="flex items-center justify-between gap-2 ps-4 pe-2 py-2 shrink-0">
			<h2 class="text-highlighted text-xl font-bold">{{ $t("gallery.photo.versions.title") }}</h2>
			<div class="flex items-center gap-1">
				<!-- Feature 134 (FR-134-21, UI-134-07): a file uploaded as the new version, one at a time, not while a
				     version is made current or deleted. -->
				<UTooltip v-if="versionsStore.can_upload" :text="$t('gallery.photo.versions.upload')">
					<UButton
						icon="lucide:upload"
						color="neutral"
						variant="ghost"
						:aria-label="$t('gallery.photo.versions.upload')"
						:disabled="!versionsStore.canStartUpload(props.photoId)"
						@click="pick(props.photoId, props.albumId)"
					/>
				</UTooltip>
				<UButton
					icon="lucide:x"
					color="neutral"
					variant="ghost"
					:aria-label="$t('dialogs.button.close')"
					@click="versionsStore.closeVersions()"
				/>
			</div>
		</div>
		<div class="grow min-h-0 overflow-y-auto px-4 pb-4">
			<!-- The file being sent, then processed by the server (Q-134-22 A). -->
			<div v-if="upload !== undefined" data-upload class="mb-3 flex flex-col gap-1" aria-live="polite">
				<div class="flex items-center justify-between gap-2 text-sm">
					<span class="truncate">{{ upload.file_name }}</span>
					<span class="text-muted shrink-0">
						{{ upload.stage === "uploading" ? `${upload.progress}%` : $t("gallery.photo.versions.processing") }}
					</span>
				</div>
				<UProgress :model-value="upload.stage === 'uploading' ? upload.progress : null" size="xs" />
			</div>
			<PhotoVersions :photo-id="props.photoId" :album-id="props.albumId" />
		</div>
	</aside>
</template>
<script setup lang="ts">
import { computed } from "vue";
import PhotoVersions from "@/v8/components/gallery/photoModule/PhotoVersions.vue";
import { usePhotoVersionsStore, type VersionsDrawerPlacement } from "@/stores/PhotoVersionsState";
import { SCROLLING_DRAWER_CLASS } from "@/v8/utils/wheelTarget";
import { useVersionUpload } from "@/v8/composables/photo/useVersionUpload";

const props = defineProps<{
	placement: VersionsDrawerPlacement;
	photoId: string | undefined;
	albumId: string | null;
}>();

/** Beside the photo: a column of the row; below it: at most half the screen high. */
const PLACEMENTS: Record<VersionsDrawerPlacement, string> = {
	side: "h-full w-88 max-w-[45vw] shrink-0 border-s",
	bottom: "w-full max-h-[50dvh] shrink-0 border-t rounded-t-xl shadow-lg",
};

const versionsStore = usePhotoVersionsStore();
const { pick } = useVersionUpload();

/** The upload of a version of this photo, when one is followed. */
const upload = computed(() => (versionsStore.upload?.photo_id === props.photoId ? versionsStore.upload : undefined));
</script>
