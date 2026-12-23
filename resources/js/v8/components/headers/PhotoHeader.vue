<template>
	<!-- <UDashboardNavbar
		class="w-full"
		v-if="!is_full_screen"
	> -->
	<UHeader
		v-if="photoStore.photo"
		id="lychee_toolbar_container"
		:toggle="false"
		:ui="{ root: 'bg-transparent backdrop-blur-none border-b-0' }"
		:class="{
			'absolute top-0 left-0 w-full flex-none z-10 rounded-none': true,
			'opacity-100 md:opacity-0 md:hover:opacity-100': is_full_screen || is_slideshow_active,
			'opacity-100': !is_full_screen && !is_slideshow_active,
		}"
	>
		<template #left>
			<GoBack @go-back="emits('goBack')" />
		</template>

		<template #right>
			<UTooltip
				v-if="!albumStore.rights?.can_edit && albumStore.rights?.can_highlight"
				:text="photoStore.photo!.is_highlighted ? $t('gallery.photo.actions.unhighlight') : $t('gallery.photo.actions.highlight')"
			>
				<UButton
					variant="ghost"
					icon="lucide:flag"
					:ui="{ leadingIcon: photoStore.photo!.is_highlighted ? FILL_OVERRIDE_CLASS : '' }"
					:class="photoStore.photo!.is_highlighted ? 'text-yellow-500' : 'text-white hover:text-yellow-500'"
					color="neutral"
					@click="emits('toggleHighlight')"
				/>
			</UTooltip>
			<div class="flex items-center gap-1.5" :class="is_slideshow_active ? 'hidden' : 'flex'">
				<UTooltip
					v-if="photoStore.isSphereCapable"
					:text="photoStore.isSphereFlat ? $t('gallery.photo.actions.show_sphere') : $t('gallery.photo.actions.show_flat')"
				>
					<UButton
						variant="ghost"
						:icon="photoStore.isSphereFlat ? 'lucide:rotate-3d' : 'lucide:rectangle-horizontal'"
						color="neutral"
						:aria-label="photoStore.isSphereFlat ? $t('gallery.photo.actions.show_sphere') : $t('gallery.photo.actions.show_flat')"
						@click="photoStore.toggleSphereFlat()"
					/>
				</UTooltip>
				<UTooltip v-if="is_slideshow_enabled" :text="$t('gallery.album.hero.slideshow')">
					<UButton
						variant="ghost"
						icon="lucide:play"
						color="neutral"
						:aria-label="$t('gallery.album.hero.slideshow')"
						@click="emits('toggleSlideShow')"
					/>
				</UTooltip>
				<UTooltip
					v-if="albumStore.rights?.can_access_original && photoStore.photo!.size_variants.original?.url"
					:text="$t('gallery.photo.actions.open_original')"
				>
					<UButton
						variant="ghost"
						icon="lucide:app-window"
						class="font-bold"
						color="neutral"
						:aria-label="$t('gallery.photo.actions.open_original')"
						@click="openInNewTab(photoStore.photo!.size_variants.original.url)"
					/>
				</UTooltip>
				<UTooltip v-if="albumStore.rights?.can_download" :text="$t('gallery.menus.download')">
					<UButton
						variant="ghost"
						icon="lucide:cloud-download"
						color="neutral"
						:aria-label="$t('gallery.menus.download')"
						@click="
							() => {
								is_download_photo_visible = !is_download_photo_visible;
							}
						"
					/>
				</UTooltip>
				<UTooltip v-if="canEditCurrentPhoto" :text="$t('gallery.photo.edit.edit_title')">
					<UButton
						variant="ghost"
						icon="lucide:pencil"
						color="neutral"
						:aria-label="$t('gallery.photo.edit.edit_title')"
						@click="
							() => {
								is_photo_edit_open = !is_photo_edit_open;
							}
						"
					/>
				</UTooltip>
				<!-- Feature 138, FR-138-13: the Content Credentials of this photo's file. -->
				<C2paBadge />
				<!-- Feature 133, FR-133-09: the comments of this photo, on the start side. -->
				<UTooltip v-if="albumStore.rights?.can_read_comments" :text="$t('comments.title_photo')">
					<UButton
						variant="ghost"
						icon="lucide:message-square"
						color="neutral"
						:class="{ 'text-primary': isCommentsOpen }"
						:aria-label="$t('comments.title_photo')"
						:aria-pressed="isCommentsOpen"
						@click="togglableStore.toggleComments()"
					/>
				</UTooltip>
				<!-- Feature 134 (FR-134-18, UI-134-06): the versions drawer and the comparison, opened and closed together;
				     also for a single version when the reader may upload one (Q-134-19 A). -->
				<UTooltip v-if="versionsStore.hasVersionsEntry(photoStore.photo!.id)" :text="$t('gallery.photo.versions.title')">
					<UButton
						variant="ghost"
						icon="lucide:columns-2"
						color="neutral"
						:class="{ 'text-primary': versionsStore.is_open }"
						:aria-label="$t('gallery.photo.versions.title')"
						:aria-pressed="versionsStore.is_open"
						@click="versionsStore.toggleVersions()"
					/>
				</UTooltip>
				<UTooltip v-if="!is_exif_disabled" :text="$t('dialogs.keybindings.show_hide_meta')">
					<UButton
						variant="ghost"
						icon="lucide:info"
						color="neutral"
						:aria-label="$t('dialogs.keybindings.show_hide_meta')"
						@click="
							() => {
								are_details_open = !are_details_open;
							}
						"
					/>
				</UTooltip>
				<UTooltip v-if="albumStore.rights?.can_share" :text="$t('gallery.photo.actions.share')">
					<UButton
						variant="ghost"
						icon="lucide:share-2"
						color="neutral"
						:aria-label="$t('gallery.photo.actions.share')"
						@click="
							() => {
								isShareOpen = !isShareOpen;
							}
						"
					/>
				</UTooltip>
				<UTooltip v-if="is_photo_share_card_enabled" :text="$t('gallery.photo.actions.share_card')">
					<UButton
						variant="ghost"
						icon="lucide:qr-code"
						color="neutral"
						:aria-label="$t('gallery.photo.actions.share_card')"
						@click="
							() => {
								isPhotoShareCardOpen = !isPhotoShareCardOpen;
							}
						"
					/>
				</UTooltip>
				<!-- FR-099-03: PDFs have no dock, so move and delete live here. -->
				<template v-if="isPdfEditable">
					<UTooltip v-if="albumStore.rights?.can_move_content" :text="$t('gallery.photo.actions.move')">
						<UButton
							variant="ghost"
							icon="lucide:folder"
							color="neutral"
							:aria-label="$t('gallery.photo.actions.move')"
							@click="emits('toggleMove')"
						/>
					</UTooltip>
					<UTooltip v-if="props.canDelete" :text="$t('gallery.photo.actions.delete')">
						<UButton
							variant="ghost"
							icon="lucide:trash-2"
							color="neutral"
							class="hover:text-red-600"
							:aria-label="$t('gallery.photo.actions.delete')"
							@click="emits('toggleDelete')"
						/>
					</UTooltip>
				</template>
			</div>
		</template>
	</UHeader>
	<!-- </UDashboardNavbar> -->
	<!-- Also opened by the photo's right-click menu (PhotoPanel), hence the shared flag. -->
	<DownloadPhoto v-model:open="is_download_photo_visible" />
	<ShareDialog v-model:open="isShareOpen" :title="photoStore.photo?.title ?? ''" />
	<ShareCard v-model:open="isPhotoShareCardOpen" :title="photoStore.photo?.title ?? ''" :license="photoStore.photo?.preformatted.license" />
</template>
<script setup lang="ts">
import { computed, onUnmounted, ref } from "vue";
import DownloadPhoto from "@/v8/components/modals/DownloadPhoto.vue";
import ShareCard from "@/v8/components/modals/ShareCard.vue";
import ShareDialog from "@/v8/components/modals/ShareDialog.vue";
import { storeToRefs } from "pinia";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import GoBack from "./GoBack.vue";
import C2paBadge from "@/v8/components/gallery/photoModule/C2paBadge.vue";
import { ImageViewMode, usePhotoStore } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useUserStore } from "@/stores/UserState";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { FILL_OVERRIDE_CLASS } from "@/v8/icons";

const props = defineProps<{
	/** Delete button shown (Feature 119: hidden where the server would refuse a photo delete). */
	canDelete: boolean;
}>();

const emits = defineEmits<{
	toggleDetails: [];
	toggleEdit: [];
	toggleSlideShow: [];
	goBack: [];
	toggleHighlight: [];
	toggleMove: [];
	toggleDelete: [];
}>();

const photoStore = usePhotoStore();
const albumStore = useAlbumStore();
const userStore = useUserStore();
const togglableStore = useTogglablesStateStore();
const versionsStore = usePhotoVersionsStore();
const { is_full_screen, is_photo_edit_open, are_details_open, is_slideshow_active, is_download_photo_visible, isCommentsOpen } =
	storeToRefs(togglableStore);
// The download flag is shared (right-click menu): a dialog left open must not outlive the photo.
onUnmounted(() => (is_download_photo_visible.value = false));
const isShareOpen = ref(false);
const isPhotoShareCardOpen = ref(false);
const lycheeStore = useLycheeStateStore();
const { rights } = useGlobalRights();
const { is_exif_disabled, is_slideshow_enabled, is_photo_share_card_enabled } = storeToRefs(lycheeStore);

function openInNewTab(url: string) {
	window?.open(url, "_blank")?.focus();
}

/**
 * `albumStore.rights.can_edit` is album-wide, not per-photo - fine for a
 * regular Album/TagAlbum/PersonAlbum, but not for a smart album, whose
 * photos are no longer guaranteed all-owned-by-viewer once
 * `SA_override_visibility` is enabled while `AlbumPolicy::canEdit()` always
 * grants smart albums edit rights regardless of which photos it surfaces.
 * Mirrors `PhotoPanel.vue`'s own `canEditCurrentPhoto`.
 */
const canEditCurrentPhoto = computed(() => {
	if (!albumStore.rights?.can_edit) {
		return false;
	}
	if (albumStore.smartAlbum !== undefined) {
		return photoStore.photo?.owner_id === userStore.user?.id;
	}
	return true;
});

/** Where the dock would show for this PDF (see `PhotoPanel.vue`), its actions show in the header instead. */
const isPdfEditable = computed(() => photoStore.imageViewMode === ImageViewMode.Pdf && canEditCurrentPhoto.value && !is_photo_edit_open.value);
</script>
