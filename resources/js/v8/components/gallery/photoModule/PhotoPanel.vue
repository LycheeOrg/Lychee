<template>
	<UModal
		v-if="photoStore.photo"
		:open="true"
		fullscreen
		:dismissible="false"
		:close="false"
		:content="{ onOpenAutoFocus: focusPanelOnOpen }"
		:ui="{ content: labelFrameClass }"
	>
		<template #content>
			<PhotoHeader
				:can-delete="props.canDelete !== false"
				@toggle-slide-show="emits('toggleSlideShow')"
				@go-back="emits('goBack')"
				@toggle-highlight="emits('toggleHighlight')"
				@toggle-move="emits('toggleMove')"
				@toggle-delete="emits('toggleDelete')"
			/>
			<!-- In full screen the header only fades out over the photo: its height is given back. -->
			<UMain class="relative" :class="is_full_screen ? 'min-h-dvh' : 'mt-(--ui-header-height)'">
				<UDashboardGroup
					storageKey="photo-panel"
					storage="local"
					:persistent="true"
					class="relative w-full h-full overflow-hidden dark:bg-black"
				>
					<PhotoDetails v-if="!is_exif_disabled && !isLeftToRight" :is-map-visible="props.isMapVisible" />
					<LightroomEditDrawer v-if="!isLeftToRight" />
					<!-- Feature 133, D8: comments on the start side. -->
					<PhotoCommentDrawer v-if="isLeftToRight" />
					<!-- Feature 134 (FR-134-18, Q-134-17 A): the versions drawer comes up below the photo on a screen taller
					     than wide and narrower than `lg`, beside it otherwise; the photo or comparison narrows, never covered. -->
					<div class="w-0 flex-auto relative flex flex-col">
						<div class="relative flex-1 min-h-0">
							<!-- Feature 134 (FR-134-19): two versions compared in place of the photo, without what acts on it. -->
							<PhotoVersionCompare v-if="isComparingVersions" />
							<template v-else>
								<!-- Right-click menu, at fit only: once zoomed in the browser's own menu is back.
								     The trigger turns the iOS long-press callout off, even disabled: the photo's own style
								     (merged after it) turns it back on, touch keeps the browser's menu. -->
								<UContextMenu :items="contextMenuItems" :disabled="!isContextMenuEnabled" @update:open="onContextMenuOpenChange">
									<div
										class="animate-zoomIn w-full h-full"
										:style="{ WebkitTouchCallout: 'default' }"
										@pointerdown.capture="onPhotoPointerDown"
										@contextmenu="onPhotoContextMenu"
									>
										<Transition :name="disable_swipe_effect ? '' : photoStore.transition">
											<PhotoBox
												:key="photoStore.photo.id"
												:is-zoom-enabled="true"
												@go-back="emits('goBack')"
												@next="emits('next')"
												@previous="emits('previous')"
												@rotate-overlay="emits('rotateOverlay')"
											/>
										</Transition>
									</div>
								</UContextMenu>
								<NextPrevious
									v-if="photoStore.photo.previous_photo_id !== null && !is_slideshow_active"
									:photo-id="photoStore.photo.previous_photo_id"
									:is_next="false"
									:style="photoStore.previousStyle"
								/>
								<NextPrevious
									v-if="photoStore.photo.next_photo_id !== null && !is_slideshow_active"
									:photo-id="photoStore.photo.next_photo_id"
									:is_next="true"
									:style="photoStore.nextStyle"
								/>
								<Overlay v-if="!is_exif_disabled && photoStore.imageViewMode !== ImageViewMode.Pdf" />
								<PhotoCullBadge />
								<PhotoRatingOverlay
									:can-cull="canCull"
									@set-colour-label="(label) => setColourLabel([photoStore.photo!.id], label)"
								/>
								<Dock
									v-if="isDockShown"
									:can-edit="canEditCurrentPhoto"
									:can-delete="props.canDelete !== false"
									:can-highlight="canHighlightCurrentPhoto"
									:can-cull="canCull"
									@set-cull-status="(status) => setCullStatus([photoStore.photo!.id], status)"
									@toggle-highlight="emits('toggleHighlight')"
									@set-album-header="emits('setAlbumHeader')"
									@rotate-photo-c-c-w="emits('rotatePhotoCCW')"
									@rotate-photo-c-w="emits('rotatePhotoCW')"
									@toggle-move="emits('toggleMove')"
									@toggle-delete="emits('toggleDelete')"
								/>
							</template>
						</div>
						<Transition
							enter-active-class="transition-transform duration-200 ease-out"
							enter-from-class="translate-y-full"
							leave-active-class="transition-transform duration-150 ease-in"
							leave-to-class="translate-y-full"
						>
							<PhotoVersionsDrawer
								v-if="isVersionsDrawerShown && versionsPlacement === 'bottom'"
								placement="bottom"
								:photo-id="photoStore.photo.id"
								:album-id="photoStore.photo.album_id ?? null"
							/>
						</Transition>
					</div>
					<PhotoVersionsDrawer
						v-if="isVersionsDrawerShown && versionsPlacement === 'side'"
						placement="side"
						:photo-id="photoStore.photo.id"
						:album-id="photoStore.photo.album_id ?? null"
					/>
					<PhotoDetails v-if="!is_exif_disabled && isLeftToRight" :is-map-visible="props.isMapVisible" />
					<LightroomEditDrawer v-if="isLeftToRight" />
					<PhotoCommentDrawer v-if="!isLeftToRight" />
				</UDashboardGroup>
			</UMain>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { COLOUR_LABEL_FRAME, useCulling } from "@/v8/composables/photo/culling";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { storeToRefs } from "pinia";
import { computed, onMounted, ref } from "vue";
import NextPrevious from "./NextPrevious.vue";
import Overlay from "./Overlay.vue";
import PhotoRatingOverlay from "./PhotoRatingOverlay.vue";
import PhotoCullBadge from "./PhotoCullBadge.vue";
import PhotoDetails from "@/v8/components/drawers/PhotoDetails.vue";
import { isInScrollingDrawer } from "@/v8/utils/wheelTarget";
import LightroomEditDrawer from "@/v8/components/drawers/LightroomEditDrawer.vue";
import PhotoCommentDrawer from "@/v8/components/comments/PhotoCommentDrawer.vue";
import PhotoHeader from "@/v8/components/headers/PhotoHeader.vue";
import Dock from "./Dock.vue";
import { shouldIgnoreKeystroke } from "@/utils/keybindings-utils";
import { onUnmounted } from "vue";
import { useDebounceFn } from "@vueuse/core";
import PhotoBox from "./PhotoBox.vue";
import PhotoVersionCompare from "./PhotoVersionCompare.vue";
import PhotoVersionsDrawer from "./PhotoVersionsDrawer.vue";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { useVersionsDrawer } from "@/v8/composables/photo/useVersionsDrawer";
import { useVersionUpload } from "@/v8/composables/photo/useVersionUpload";
import { ImageViewMode, usePhotoStore } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useUserStore } from "@/stores/UserState";
import { useLtRorRtL } from "@/utils/Helpers.js";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { photoViewMenu, type PhotoViewAction, type PhotoViewMenuState } from "@/v8/composables/contextMenus/photoViewContextMenu";
import type { ContextMenuItem } from "@nuxt/ui";
import { trans } from "laravel-vue-i18n";

const lycheeStore = useLycheeStateStore();
const togglableStore = useTogglablesStateStore();
const photoStore = usePhotoStore();
const albumStore = useAlbumStore();
const userStore = useUserStore();
const versionsStore = usePhotoVersionsStore();
const { isLTR } = useLtRorRtL();

/** Feature 134 (FR-134-19): two versions of this photo are compared; another photo or closing the view ends it (FR-134-18). */
const isComparingVersions = computed(() => versionsStore.isComparing(photoStore.photo?.id));

const { is_exif_disabled, is_scroll_to_navigate_photos_enabled, disable_swipe_effect } = storeToRefs(lycheeStore);
const { is_photo_edit_open, is_slideshow_active, is_full_screen, is_download_photo_visible, is_photo_context_menu_open } =
	storeToRefs(togglableStore);
const { rights } = useGlobalRights();

const isLeftToRight = computed(() => isLTR());

/**
 * `albumStore.rights.can_edit` is album-wide, not per-photo. That's fine for
 * a regular Album/TagAlbum/PersonAlbum (every photo shown there is already
 * covered by that same right), but not for a smart album: its photos are no
 * longer guaranteed all-owned-by-viewer once `SA_override_visibility` is
 * enabled, yet `AlbumPolicy::canEdit()` always grants smart albums edit
 * rights regardless of which photos it actually surfaces. So the dock also
 * requires an owner-id match (`photoStore.photo.owner_id`, only populated
 * for smart albums - see `PhotoResource.php`) whenever the current album is
 * a smart album.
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

/**
 * Feature 134 (FR-134-18, Q-134-15 A): the versions of the photo are asked for its editors on SE; the server decides.
 * An administrator may edit any photo, another user's in a smart album included, unlike the dock's rule above.
 */
const { placement: versionsPlacement, isShown: isVersionsDrawerShown } = useVersionsDrawer(
	() => photoStore.photo?.id,
	() => lycheeStore.is_se_enabled && userStore.isLoggedIn && (canEditCurrentPhoto.value || userStore.isAdmin),
);

// Feature 129, FR-129-12: highlight and culling in a regular album, for whoever holds the right.
const { canCull, setCullStatus, setColourLabel } = useCulling();
const canHighlightCurrentPhoto = computed(() => albumStore.modelAlbum !== undefined && (albumStore.rights?.can_highlight ?? false));
// UI-129-09: a labelled photo's view gets a soft inner shadow in the label's colour at 50 % (owner 2026-12-09).
// It sits on `::after`, over the children: on the content itself their backgrounds (`dark:bg-black`) would hide it.
const labelFrameClass = computed(() => {
	const label = photoStore.photo?.colour_label ?? null;
	return label === null
		? ""
		: `after:pointer-events-none after:absolute after:inset-0 after:z-50 after:shadow-[inset_0_0_24px_6px] ${COLOUR_LABEL_FRAME[label]}`;
});

/**
 * Editors get the edit buttons; any viewer of a live photo gets its play button (FR-100-06); highlight and cull holders their buttons.
 * The comments button is in the header (Feature 133, FR-133-09).
 */
const isDockShown = computed(
	() =>
		(canEditCurrentPhoto.value || canHighlightCurrentPhoto.value || canCull.value || photoStore.live_photo_controls !== undefined) &&
		!is_photo_edit_open.value &&
		!photoStore.is_zoomed &&
		photoStore.imageViewMode !== ImageViewMode.Pdf,
);

const props = defineProps<{
	isMapVisible: boolean;
	/** False where photos cannot be deleted (views without an album, Feature 119). */
	canDelete?: boolean;
	/** Photo opened in its album (Album view): the right-click menu offers the album header and cover. */
	inAlbum?: boolean;
	/** The view wires no photo action (People): the right-click menu only zooms. */
	noPhotoActions?: boolean;
}>();

const emits = defineEmits<{
	toggleHighlight: [];
	setAlbumHeader: [];
	setAlbumCover: [];
	toggleCopy: [];
	rotatePhotoCCW: [];
	rotatePhotoCW: [];
	toggleMove: [];
	toggleDelete: [];
	updated: [];
	rotateOverlay: [];
	toggleSlideShow: [];
	goBack: [];
	next: [];
	previous: [];
}>();

/**
 * The modal would focus its first tabbable element on open: the header's back
 * button, whose tooltip then pops up. Focus the panel itself instead, so the
 * focus still leaves the album behind.
 */
function focusPanelOnOpen(event: Event) {
	event.preventDefault();
	(event.target as HTMLElement | null)?.focus();
}

// We use debounce to avoid multiple skipping too many pictures in one go via the trackpad
function scrollTo(event: WheelEvent) {
	if (shouldIgnoreKeystroke()) {
		return;
	}

	// Feature 132: the wheel scrolls the Lightroom drawer, it never changes photo.
	if (isInScrollingDrawer(event.target)) {
		return;
	}

	// Like the panel shortcuts, the wheel waits while a dialog, the help or the
	// right-click menu is open: otherwise the photo behind changes without
	// anyone noticing, especially with trackpads.
	// Feature 134 (FR-134-19): the wheel never changes photo while two versions are compared.
	if (togglableStore.is_modal_open || isComparingVersions.value) {
		return;
	}

	if (!is_scroll_to_navigate_photos_enabled.value) {
		return;
	}

	// FR-082-10: the wheel zooms the sphere, it never changes photo.
	if (photoStore.isSphereView && !is_slideshow_active.value) {
		return;
	}

	// FR-099-01: the wheel scrolls the PDF pages, it never changes photo.
	if (photoStore.imageViewMode === ImageViewMode.Pdf) {
		return;
	}

	const delta = Math.sign(event.deltaY);
	if (delta > 0) {
		emits("next");
	} else if (delta < 0) {
		emits("previous");
	}
}
const debouncedScrollTo = useDebounceFn(scrollTo, 10);

onMounted(() => {
	window.addEventListener("wheel", debouncedScrollTo);
});

onUnmounted(() => {
	window.removeEventListener("wheel", debouncedScrollTo);
	is_photo_context_menu_open.value = false;
});

// ---- Right-click menu ----

/** Everything but Zoom is off where the view wires no photo action. */
function withoutActions(state: PhotoViewMenuState): PhotoViewMenuState {
	return {
		...state,
		can_edit: false,
		can_highlight: false,
		can_download: false,
		can_upload_version: false,
		header_id: undefined,
		cover_id: undefined,
	};
}

const contextMenuState = computed<PhotoViewMenuState | undefined>(() => {
	const photo = photoStore.photo;
	if (photo === undefined) {
		return undefined;
	}
	const state: PhotoViewMenuState = {
		photo,
		can_zoom: photoStore.zoom_controls !== undefined,
		can_edit: canEditCurrentPhoto.value,
		can_highlight: canHighlightCurrentPhoto.value,
		can_rotate: lycheeStore.can_rotate,
		can_download: albumStore.rights?.can_download ?? false,
		can_move: albumStore.rights?.can_move_content ?? false,
		can_delete: props.canDelete !== false,
		// Feature 134 (FR-134-21): the list said so for this photo, and no upload is being sent.
		can_upload_version: versionsStore.canStartUpload(photo.id),
		header_id: props.inAlbum ? albumStore.modelAlbum?.header_id : undefined,
		cover_id: props.inAlbum ? (albumStore.modelAlbum ?? albumStore.tagAlbum)?.cover_id : undefined,
	};
	return props.noPhotoActions ? withoutActions(state) : state;
});

/** Feature 134 (FR-134-21, UI-134-08): the drawer opens where the upload shows, then the browser asks for the file. */
const { pick: pickVersionFile } = useVersionUpload();
function uploadVersion() {
	versionsStore.openDrawer();
	pickVersionFile(photoStore.photo?.id, photoStore.photo?.album_id ?? null);
}

/** Viewport point of the last right-click: the Zoom entry zooms there. */
let contextMenuPoint = { x: 0, y: 0 };

const contextMenuActions: Record<PhotoViewAction, () => void> = {
	zoom: () => photoStore.zoom_controls?.zoomAt(contextMenuPoint.x, contextMenuPoint.y),
	download: () => (is_download_photo_visible.value = true),
	copy: () => emits("toggleCopy"),
	move: () => emits("toggleMove"),
	rotate_cw: () => emits("rotatePhotoCW"),
	rotate_ccw: () => emits("rotatePhotoCCW"),
	upload_version: () => uploadVersion(),
	header: () => emits("setAlbumHeader"),
	cover: () => emits("setAlbumCover"),
	highlight: () => emits("toggleHighlight"),
	delete: () => emits("toggleDelete"),
};

const contextMenuItems = computed<ContextMenuItem[][]>(() => {
	if (contextMenuState.value === undefined) {
		return [];
	}
	return photoViewMenu(contextMenuState.value).map((section) =>
		section.map((entry) => ({
			label: trans(entry.label),
			icon: entry.icon,
			color: entry.is_destructive === true ? "error" : undefined,
			onSelect: contextMenuActions[entry.action],
		})),
	);
});

/**
 * A touch long-press keeps the browser's own menu (saving the image, see
 * `is_photo_viewer_highest_quality_enabled`): the menu answers the mouse only.
 */
const isTouchPress = ref(false);

function onPhotoPointerDown(event: PointerEvent) {
	isTouchPress.value = event.pointerType !== "mouse";
}

function onPhotoContextMenu(event: MouseEvent) {
	contextMenuPoint = { x: event.clientX, y: event.clientY };
}

const isContextMenuEnabled = computed(
	() => !photoStore.is_zoomed && !is_slideshow_active.value && !isTouchPress.value && contextMenuItems.value.length > 0,
);

let isContextMenuOpen = false;

function onContextMenuOpenChange(open: boolean) {
	isContextMenuOpen = open;
	if (open) {
		is_photo_context_menu_open.value = true;
		return;
	}
	// Escape closes the menu before the panel shortcuts (on window) see the same keydown:
	// they stay paused until it is dispatched, or it would also close the photo.
	setTimeout(() => {
		if (!isContextMenuOpen) {
			is_photo_context_menu_open.value = false;
		}
	}, 0);
}
</script>

<style lang="css">
[dir="ltr"] {
	--next-enter-from: 5%;
	--next-leave-to: -5%;

	--previous-enter-from: -5%;
	--previous-leave-to: 5%;
}

[dir="rtl"] {
	--next-enter-from: -5%;
	--next-leave-to: 5%;

	--previous-enter-from: 5%;
	--previous-leave-to: -5%;
}
.slide-next-leave-active,
.slide-next-enter-active {
	transition:
		transform 0.5s cubic-bezier(0.165, 0.84, 0.44, 1),
		opacity 0.2s cubic-bezier(0.445, 0.05, 0.55, 0.95);
}
.slide-next-enter-from {
	transform: translate(var(--next-enter-from), 0);
	opacity: 0;
}
.slide-next-enter-to,
.slide-next-leave-from {
	transform: translate(0, 0);
	opacity: 1;
}
.slide-next-leave-to {
	transform: translate(var(--next-leave-to), 0);
	opacity: 0;
}

.slide-previous-leave-active,
.slide-previous-enter-active {
	transition:
		transform 0.5s cubic-bezier(0.165, 0.84, 0.44, 1),
		opacity 0.2s cubic-bezier(0.445, 0.05, 0.55, 0.95);
}
.slide-previous-enter-from {
	transform: translate(var(--previous-enter-from), 0);
	opacity: 0;
}
.slide-previous-enter-to,
.slide-previous-leave-from {
	transform: translate(0, 0);
	opacity: 1;
}
.slide-previous-leave-to {
	transform: translate(var(--previous-leave-to), 0);
	opacity: 0;
}
</style>
