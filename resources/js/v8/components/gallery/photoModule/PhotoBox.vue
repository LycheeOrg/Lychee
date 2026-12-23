<template>
	<div
		v-if="photoStore.photo"
		id="imageview"
		ref="containerEl"
		class="absolute top-0 left-0 w-full h-full flex items-center justify-center overflow-hidden"
		:class="{
			'pt-14': viewMode === ImageViewMode.Pdf && !is_full_screen,
			'touch-none': isZoomable,
		}"
		:style="{ cursor }"
	>
		<!-- FR-103-07: details or image on their way. -->
		<div
			v-if="isLoadingShown"
			class="absolute inset-0 z-10 flex items-center justify-center pointer-events-none"
			role="status"
			:aria-label="$t('dialogs.upload.loading')"
		>
			<LycheeLoadingIcon class="w-16 h-16 sm:w-20 sm:h-20" />
		</div>
		<!-- FR-103-07: details request or image failed. -->
		<img
			v-if="isFailed"
			id="image"
			alt="placeholder"
			class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
			:src="getPlaceholderIcon()"
		/>
		<!--  This is a video file: Video.js player. Mounted with its URL, and again for another one:
		      a <video> does not reload when its source changes (FR-103-07). -->
		<VideoView
			v-if="viewMode == ImageViewMode.Video && isMediaReady"
			:key="photoStore.photo.size_variants.original?.url ?? ''"
			:src="photoStore.photo.size_variants.original?.url ?? ''"
			:width="photoStore.photo.size_variants.original?.width ?? 0"
			:height="photoStore.photo.size_variants.original?.height ?? 0"
			:autoplay="lycheeStore.can_autoplay"
			:loop="lycheeStore.is_video_loop_enabled"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
		/>
		<!-- This is a raw file: put a place holder -->
		<embed
			v-if="viewMode == ImageViewMode.Pdf && isMediaReady"
			id="image"
			alt="pdf"
			:title="photoStore.photo.title"
			:aria-label="$t('gallery.photo.pdf_preview')"
			:src="photoStore.photo.size_variants.original?.url ?? ''"
			type="application/pdf"
			frameBorder="0"
			scrolling="auto"
			class="absolute m-auto bg-contain bg-center bg-no-repeat"
			height="90%"
			width="100%"
		/>
		<!-- This is a raw file: put a place holder -->
		<img
			v-if="viewMode == ImageViewMode.Raw && isMediaReady"
			id="image"
			alt="placeholder"
			class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
			:src="getPlaceholderIcon()"
		/>
		<!-- Zoom layer (Feature 078): the image and the boxes drawn on it are panned and zoomed together.
		     It lies over the video player, the PDF and the live photo, so it only takes the pointer when it
		     holds the picture: they need it for their controls, scrolling and LIVE badge. -->
		<div
			class="absolute inset-0 flex items-center justify-center select-none"
			:class="{ 'pointer-events-none': !isImageMode }"
			:style="layerStyle"
		>
			<!-- This is a normal image: medium or original -->
			<img
				v-if="viewMode == ImageViewMode.Medium && isMediaReady"
				ref="imageEl"
				id="image"
				alt="medium"
				draggable="false"
				class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
				:src="zoomSrc ?? photoStore.photo.size_variants.medium?.url ?? ''"
				:class="
					is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'
				"
				:style="lockedSize"
				:srcset="zoomSrc === null ? photoStore.srcSetMedium : undefined"
				:sizes="zoomSrc === null ? photoStore.sizesMedium : undefined"
				@load="onImageLoad"
				@error="onImageError"
			/>
			<img
				v-if="viewMode == ImageViewMode.Original && isMediaReady"
				ref="imageEl"
				id="image"
				alt="big"
				draggable="false"
				class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
				:class="
					is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'
				"
				:style="[photoStore.style, lockedSize]"
				:src="zoomSrc ?? photoStore.photo.size_variants.original?.url ?? ''"
				@load="onImageLoad"
				@error="onImageError"
			/>
			<!-- Face overlay: positioned to exactly match the rendered image via its layout offsets -->
			<div
				v-if="isFaceEnabled && viewMode !== ImageViewMode.Sphere && (loadedFaces.length > 0 || hiddenFaceCount > 0)"
				class="absolute z-10 pointer-events-none"
				:style="faceOverlayStyle"
			>
				<FaceOverlay :faces="loadedFaces" :hidden-face-count="hiddenFaceCount" @faces-updated="handleFacesUpdated" />
			</div>
			<!-- NSFW detection overlay: positioned to match the rendered image -->
			<div
				v-if="isNsfwEnabled && viewMode !== ImageViewMode.Sphere && loadedNsfwDetections.length > 0"
				class="absolute z-10 pointer-events-none"
				:style="faceOverlayStyle"
			>
				<NsfwDetectionOverlay :detections="loadedNsfwDetections" :image-width="nsfwImageWidth" :image-height="nsfwImageHeight" />
			</div>
		</div>
		<!-- This is a 360° photo: sphere view (Feature 082) -->
		<SphereView
			v-if="viewMode === ImageViewMode.Sphere && isMediaReady"
			:photo="photoStore.photo"
			@unavailable="photoStore.markSphereFailed(photoStore.photo.id)"
		/>
		<!-- This is a livephoto : medium -->
		<div
			v-if="viewMode == ImageViewMode.LivePhotoMedium && isMediaReady"
			ref="livePhotoEl"
			id="livephoto"
			data-live-photo
			data-proactively-loads-video="true"
			:data-photo-src="photoStore.photo.size_variants.medium?.url"
			:data-video-src="photoStore.photo.size_variants.live?.url"
			class="absolute m-auto w-auto h-auto isolate"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			:style="photoStore.style"
		></div>
		<!-- This is a livephoto : full -->
		<div
			v-if="viewMode == ImageViewMode.LivePhotoOriginal && isMediaReady"
			ref="livePhotoEl"
			id="livephoto"
			data-live-photo
			data-proactively-loads-video="true"
			:data-photo-src="photoStore.photo.size_variants.original?.url"
			:data-video-src="photoStore.photo.size_variants.live?.url"
			class="absolute m-auto w-auto h-auto isolate"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			:style="photoStore.style"
		></div>
		<!-- FR-100-06: the dock plays the live photo's motion over the still, looping until stopped.
		     The live photo divs are `isolate`: LivePhotosKit's z-indexed layers stay below this video. -->
		<video
			v-if="isLivePlaying && liveVideoUrl !== null"
			:src="liveVideoUrl"
			class="absolute m-auto w-auto h-auto object-contain pointer-events-none"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			:style="photoStore.style"
			muted
			loop
			autoplay
			playsinline
			disablepictureinpicture
			aria-hidden="true"
			@error="stopLivePhoto"
		></video>
		<ZoomMinimap
			v-if="isMinimapVisible && panZoom.fit.value !== undefined"
			:src="minimapSrc"
			:srcset="minimapSrcset"
			:aspect="panZoom.fit.value.width / panZoom.fit.value.height"
			:visible="visibleRect(panZoom.state.value, panZoom.fit.value, panZoom.containerSize.value)"
			:scale="panZoom.state.value.scale"
			:activity="panZoom.activity.value"
			:idle-opacity="minimapIdleOpacity"
			:fade-delay="lycheeStore.photo_minimap_fade_delay"
			@centre="panZoom.centreOnPhoto"
		/>
		<!-- Single face assignment modal, opened from FaceOverlay or PhotoDetails through the shared modal state -->
		<FaceAssignmentModal
			v-if="face_for_assignment"
			v-model:open="is_face_assignment_visible"
			:face="face_for_assignment"
			@assigned="handleFacesUpdated"
			@dismissed="handleFacesUpdated"
		/>
	</div>
</template>
<script setup lang="ts">
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotoFacesStore } from "@/stores/PhotoFacesState";
import { usePhotoNsfwDetectionsStore } from "@/stores/PhotoNsfwDetectionsState";
import { useImageHelpers } from "@/utils/Helpers";
import { useSwipe, type UseSwipeDirection } from "@vueuse/core";
import * as LivePhotosKit from "livephotoskit";
import { storeToRefs } from "pinia";
import { computed, defineAsyncComponent, markRaw, nextTick, reactive, watch, watchEffect, onUnmounted, ref } from "vue";
import { useLtRorRtL } from "@/utils/Helpers";
import { ImageViewMode, usePhotoStore, type ZoomControls } from "@/stores/PhotoState";
import { useLivePhotoToggle } from "@/composables/photo/useLivePhotoToggle";
import FaceOverlay from "./FaceOverlay.vue";
import FaceAssignmentModal from "@/v8/components/modals/faceRecog/FaceAssignmentModal.vue";
import NsfwDetectionOverlay from "./NsfwDetectionOverlay.vue";
import ZoomMinimap from "./ZoomMinimap.vue";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import { isTouchDevice } from "@/utils/keybindings-utils";
import { usePanZoom } from "@/v8/composables/usePanZoom";
import {
	DOUBLE_TAP_MS,
	classifyHitTarget,
	imageRect,
	isDoubleTap,
	pickZoomSource,
	rectContains,
	visibleRect,
	type HitTarget,
	type Point,
	type Rect,
	type TapRecord,
} from "@/v8/utils/panZoom";
import { isOnPlayerControls } from "@/v8/utils/videoPlayer";

const { isLTR } = useLtRorRtL();

// Lazy chunk: only fetched when a 360° photo is shown (NFR-082-02).
const SphereView = defineAsyncComponent(() => import("./SphereView.vue"));
// Lazy chunk: Video.js is only fetched when a video is shown.
const VideoView = defineAsyncComponent(() => import("./VideoView.vue"));

const containerEl = ref<HTMLElement | null>(null);
const livePhotoEl = ref<HTMLElement | null>(null);
const togglableStore = useTogglablesStateStore();

const lycheeStore = useLycheeStateStore();
const photoStore = usePhotoStore();

const isFaceEnabled = computed(() => lycheeStore.is_face_recognition_enabled);
const isNsfwEnabled = computed(() => lycheeStore.is_nsfw_classifier_enabled);

const { is_swipe_vertically_to_go_back_enabled } = storeToRefs(lycheeStore);
const { is_slideshow_active, is_full_screen, is_face_assignment_visible, face_for_assignment } = storeToRefs(togglableStore);

const { getPlaceholderIcon } = useImageHelpers();

// Face overlay: tracks the actual rendered image position/size
const imageEl = ref<HTMLImageElement | null>(null);
const faceOverlayStyle = reactive({ top: "0px", left: "0px", width: "0px", height: "0px" });
let imageResizeObserver: ResizeObserver | null = null;

const facesStore = usePhotoFacesStore();
const faceData = computed(() => facesStore.get(photoStore.photo?.id ?? ""));
const loadedFaces = computed(() => faceData.value.faces);
const hiddenFaceCount = computed(() => faceData.value.hiddenFaceCount);

const nsfwDetectionsStore = usePhotoNsfwDetectionsStore();
const nsfwData = computed(() => nsfwDetectionsStore.get(photoStore.photo?.id ?? ""));
const loadedNsfwDetections = computed(() => nsfwData.value.detections);
const nsfwImageWidth = computed(() => nsfwData.value.imageWidth);
const nsfwImageHeight = computed(() => nsfwData.value.imageHeight);

const props = defineProps<{
	/** Pan & zoom (Feature 078) is on in the main lightbox only; Flow and Moderation keep their click handlers. */
	isZoomEnabled?: boolean;
}>();

const emits = defineEmits<{
	rotateOverlay: [];
	goBack: [];
	next: [];
	previous: [];
	facesUpdated: [];
}>();

// ---- Pan & zoom (Feature 078) ----

/** FR-078-02. */
/**
 * Feature 082 (FR-082-08): the main lightbox draws 360° photos as a sphere;
 * the Flow and Moderation previews and the slideshow keep the store's flat mode.
 */
const viewMode = computed(() =>
	props.isZoomEnabled === true && !is_slideshow_active.value && photoStore.isSphereView ? ImageViewMode.Sphere : photoStore.imageViewMode,
);

// --- FR-103-07: loading and error states ---

/** The shown image fired `load` / `error` (reset for every photo and source). */
const imageLoaded = ref(false);
const imageFailed = ref(false);
const isImageMode = computed(() => viewMode.value === ImageViewMode.Medium || viewMode.value === ImageViewMode.Original);
const shownImageSrc = computed(() => {
	if (viewMode.value === ImageViewMode.Medium) {
		return photoStore.photo?.size_variants.medium?.url ?? null;
	}
	return viewMode.value === ImageViewMode.Original ? (photoStore.photo?.size_variants.original?.url ?? null) : null;
});
watch([() => photoStore.photo?.id, shownImageSrc], () => {
	imageLoaded.value = false;
	imageFailed.value = false;
});

const isFailed = computed(
	() => (photoStore.photo !== undefined && photoStore.details_failed_photo_id === photoStore.photo.id) || (isImageMode.value && imageFailed.value),
);
/** No media element until the photo's URLs are there (details merged) and nothing failed. */
const isMediaReady = computed(() => !photoStore.isDetailPending && !isFailed.value);
const isLoadingShown = computed(() => !isFailed.value && (photoStore.isDetailPending || (isImageMode.value && !imageLoaded.value)));

function onImageLoad() {
	imageLoaded.value = true;
	updateFaceOverlay();
}

function onImageError() {
	// A failed zoom source keeps the regular image (FR-078-12).
	if (zoomSrc.value === null) {
		imageFailed.value = true;
	}
}

const isZoomable = computed(
	() =>
		props.isZoomEnabled === true &&
		(viewMode.value === ImageViewMode.Medium || viewMode.value === ImageViewMode.Original) &&
		!is_slideshow_active.value,
);
const isClickZoom = computed(() => lycheeStore.photo_click_action === "zoom");
const zoomSource = computed(() => (photoStore.photo === undefined ? undefined : pickZoomSource(photoStore.photo)));

/** Sharper source swapped in while zoomed (FR-078-12); `null` while the regular variant is shown. */
const zoomSrc = ref<string | null>(null);
let loadingZoomSrc = false;
let failedZoomSrc = false;
/** Bumped when a resize resets the zoom: a decode started before it must not apply its result. */
let zoomSrcGeneration = 0;

const panZoom = usePanZoom({
	container: containerEl,
	image: imageEl,
	zoomable: () => isZoomable.value,
	sourceWidth: () => zoomSource.value?.width ?? 0,
	wheelNavigates: () => lycheeStore.is_scroll_to_navigate_photos_enabled,
	onTap,
	onContainerResize: () => {
		// Zoom was reset: release the locked size so the image fits the new container,
		// and drop any decode still in flight for the previous fit.
		zoomSrcGeneration++;
		loadingZoomSrc = false;
		zoomSrc.value = null;
		nextTick(updateFaceOverlay);
	},
});

const layerStyle = computed(() => {
	if (!isZoomable.value) {
		return undefined;
	}
	const { scale, x, y } = panZoom.state.value;
	return { transform: `translate(${x}px, ${y}px) scale(${scale})`, transformOrigin: "0 0" };
});

/** Once a larger source is shown, keep the image at its fitted size so nothing jumps. */
const lockedSize = computed(() => {
	const fit = panZoom.fit.value;
	if (zoomSrc.value === null || fit === undefined) {
		return undefined;
	}
	return { width: `${fit.width}px`, height: `${fit.height}px` };
});

function maybeLoadZoomSource(scale: number) {
	const image = imageEl.value;
	const fit = panZoom.fit.value;
	const source = zoomSource.value;
	if (image === null || fit === undefined || source === undefined || zoomSrc.value !== null || loadingZoomSrc || failedZoomSrc) {
		return;
	}
	if (source.width <= image.naturalWidth || scale * fit.width * window.devicePixelRatio <= image.naturalWidth) {
		return;
	}
	loadingZoomSrc = true;
	const generation = zoomSrcGeneration;
	const isCurrent = () => generation === zoomSrcGeneration;
	const loader = new Image();
	loader.src = source.url;
	loader
		.decode()
		.then(() => isCurrent() && (zoomSrc.value = source.url))
		.catch(() => isCurrent() && (failedZoomSrc = true))
		.finally(() => isCurrent() && (loadingZoomSrc = false));
}

watch(() => panZoom.state.value.scale, maybeLoadZoomSource);

/** Overlay rectangle relative to the container, `undefined` when no overlay is rendered. */
function overlayRect(): Rect | undefined {
	const overlay = document.getElementById("image_overlay");
	const container = containerEl.value;
	if (overlay === null || container === null) {
		return undefined;
	}
	const o = overlay.getBoundingClientRect();
	const c = container.getBoundingClientRect();
	return { left: o.left - c.left, top: o.top - c.top, width: o.width, height: o.height };
}

let cachedOverlayRect: Rect | undefined = undefined;

function hitTarget(point: Point, overlay: Rect | undefined): HitTarget {
	const fit = panZoom.fit.value;
	if (fit === undefined) {
		return "nothing";
	}
	return classifyHitTarget({
		point,
		container: panZoom.containerSize.value,
		image: imageRect(panZoom.state.value, fit),
		overlay,
		isOverlayNone: lycheeStore.image_overlay_type === "none",
		isExifDisabled: lycheeStore.is_exif_disabled,
		isLTR: isLTR(),
	});
}

/** FR-078-06: magnifier over the picture in zoom mode, grab while panning or zoomed in overlay mode. */
const cursor = computed(() => {
	if (!isZoomable.value) {
		return undefined;
	}
	if (panZoom.isPanning.value) {
		return "grabbing";
	}
	if (!isClickZoom.value) {
		return panZoom.zoomed.value ? "grab" : undefined;
	}
	const point = panZoom.hoverPoint.value;
	if (point === undefined || hitTarget(point, cachedOverlayRect) !== "picture") {
		return undefined;
	}
	return panZoom.zoomed.value ? "zoom-out" : "zoom-in";
});

watch(
	() => panZoom.hoverPoint.value === undefined,
	(isOutside) => {
		if (!isOutside) {
			cachedOverlayRect = overlayRect();
		}
	},
);

let pendingTap: { record: TapRecord; timer: ReturnType<typeof setTimeout> } | undefined = undefined;

function clearPendingTap() {
	if (pendingTap !== undefined) {
		clearTimeout(pendingTap.timer);
		pendingTap = undefined;
	}
}

function rotateOverlay() {
	emits("rotateOverlay");
	nextTick(() => (cachedOverlayRect = overlayRect()));
}

/** FR-078-05: in zoom mode the click target decides. */
function onZoomModeTap(point: Point) {
	const target = hitTarget(point, overlayRect());
	if (target === "picture") {
		panZoom.toggleAt(point);
		return;
	}
	if (target !== "nothing") {
		rotateOverlay();
	}
}

/** FR-078-04: in overlay mode a tap rotates after the double-tap window, a double-tap toggles zoom. */
function onOverlayModeTap(point: Point) {
	const record = { time: performance.now(), point };
	if (pendingTap !== undefined && isDoubleTap(pendingTap.record, record)) {
		clearPendingTap();
		const fit = panZoom.fit.value;
		if (panZoom.zoomed.value || (fit !== undefined && rectContains(imageRect(panZoom.state.value, fit), point))) {
			panZoom.toggleAt(point);
		}
		return;
	}
	clearPendingTap();
	pendingTap = {
		record,
		timer: setTimeout(() => {
			pendingTap = undefined;
			rotateOverlay();
		}, DOUBLE_TAP_MS),
	};
}

function onTap(point: Point) {
	if (!isZoomable.value || panZoom.fit.value === undefined) {
		rotateOverlay();
		return;
	}
	if (isClickZoom.value) {
		onZoomModeTap(point);
		return;
	}
	onOverlayModeTap(point);
}

/** Click zoom centred on a viewport point (the right-click menu's Zoom). */
function zoomAt(clientX: number, clientY: number) {
	const rect = containerEl.value?.getBoundingClientRect();
	if (rect === undefined || panZoom.zoomed.value) {
		return;
	}
	panZoom.toggleAt({ x: clientX - rect.left, y: clientY - rect.top });
}

// Keyboard (FR-078-11): the panel shortcuts drive the zoom through these controls.
const zoomControls: ZoomControls = markRaw({
	toggle: panZoom.toggle,
	zoomAt,
	zoomIn: panZoom.zoomIn,
	zoomOut: panZoom.zoomOut,
	reset: panZoom.reset,
});

watch(
	isZoomable,
	(zoomable) => {
		if (zoomable) {
			photoStore.zoom_controls = zoomControls;
			return;
		}
		panZoom.reset();
		if (photoStore.zoom_controls === zoomControls) {
			photoStore.zoom_controls = undefined;
		}
	},
	{ immediate: true },
);

watch(panZoom.zoomed, (zoomed) => {
	if (photoStore.zoom_controls === zoomControls) {
		photoStore.is_zoomed = zoomed;
	}
});

// Minimap (FR-078-16..20)
const isTouch = isTouchDevice();
const isMinimapEnabled = computed(() => (isTouch ? lycheeStore.is_photo_minimap_enabled_mobile : lycheeStore.is_photo_minimap_enabled));
const minimapIdleOpacity = computed(() => (isTouch ? lycheeStore.photo_minimap_idle_opacity_mobile : lycheeStore.photo_minimap_idle_opacity));
const isMinimapVisible = computed(() => isMinimapEnabled.value && isZoomable.value && panZoom.zoomed.value);
const minimapSrc = computed(() => {
	const variants = photoStore.photo?.size_variants;
	return variants?.small?.url ?? imageEl.value?.currentSrc ?? "";
});
const minimapSrcset = computed(() => {
	const small = photoStore.photo?.size_variants.small ?? null;
	const small2x = photoStore.photo?.size_variants.small2x ?? null;
	if (small?.url === undefined || small.url === null || small2x?.url === undefined || small2x.url === null) {
		return undefined;
	}
	return `${small.url} ${small.width}w, ${small2x.url} ${small2x.width}w`;
});

onUnmounted(() => {
	clearPendingTap();
	// The next photo's box mounts before this one leaves (slide transition): only clear our own registration.
	if (photoStore.zoom_controls === zoomControls) {
		photoStore.zoom_controls = undefined;
		photoStore.is_zoomed = false;
	}
});

// ---- Faces & NSFW ----

function handleFacesUpdated() {
	emits("facesUpdated");
	const photoId = photoStore.photo?.id;
	if (photoId !== undefined) {
		facesStore.invalidate(photoId);
	}
}

function updateFaceOverlay() {
	panZoom.measure();
	const img = imageEl.value;
	if (!img) return;
	// Use layout offset values (not getBoundingClientRect) so CSS transforms on
	// parent containers (e.g. animate-zoomIn on first open, the zoom layer) don't
	// affect positioning. img.offsetParent is the zoom layer, which also holds the overlay.
	faceOverlayStyle.top = img.offsetTop + "px";
	faceOverlayStyle.left = img.offsetLeft + "px";
	faceOverlayStyle.width = img.offsetWidth + "px";
	faceOverlayStyle.height = img.offsetHeight + "px";
}

// Re-runs whenever imageEl changes (photo/mode switch) — flush:'post' ensures DOM is ready.
watchEffect(
	() => {
		imageResizeObserver?.disconnect();
		const img = imageEl.value;
		if (!img) return;
		imageResizeObserver = new ResizeObserver(updateFaceOverlay);
		imageResizeObserver.observe(img);
		// Also observe the container so that sidebar open/close (which resizes the
		// imageview container but may not resize the image itself when it is
		// height-constrained) still triggers an overlay recompute.
		if (containerEl.value) {
			imageResizeObserver.observe(containerEl.value);
		}
		// rAF ensures browser layout is complete (handles both cached and uncached images)
		requestAnimationFrame(updateFaceOverlay);
	},
	{ flush: "post" },
);

onUnmounted(() => imageResizeObserver?.disconnect());

// In the main lightbox the dock plays the Live Photo (FR-100-06): a looping `<video>` over the
// still, so LivePhotosKit only shows the still there, without its native "LIVE" badge.
const isLiveDockControlled = computed(() => props.isZoomEnabled === true);
const isLivePhotoMode = computed(() => viewMode.value === ImageViewMode.LivePhotoMedium || viewMode.value === ImageViewMode.LivePhotoOriginal);
const liveVideoUrl = computed(() => (isLivePhotoMode.value && isMediaReady.value ? (photoStore.photo?.size_variants.live?.url ?? null) : null));
const { isPlaying: isLivePlaying, stop: stopLivePhoto } = useLivePhotoToggle(() => isLiveDockControlled.value && liveVideoUrl.value !== null);

// Live Photos aren't scanned for automatically past initial page load (LivePhotosKit only
// auto-augments `[data-live-photo]` elements present at DOMContentLoaded), and the div here
// is destroyed/recreated by v-if on every mode switch, so it must be augmented explicitly
// each time it (re)appears. flush:'post' ensures the data-photo-src/data-video-src attribute
// bindings have already been applied to the element before LivePhotosKit reads them.
watchEffect(
	() => {
		const el = livePhotoEl.value;
		if (!el) {
			return;
		}
		LivePhotosKit.augmentElementAsPlayer(el, { showsNativeControls: !isLiveDockControlled.value });
	},
	{ flush: "post" },
);

watch(
	[() => photoStore.photo?.id, isFaceEnabled, () => photoStore.photo?.face_count ?? 0],
	([photoId, faceEnabled, faceCount]) => {
		// face_count is a source too: on the SoA path it only arrives once the tier-3 details resolve.
		if (!faceEnabled || photoId === undefined || faceCount <= 0) {
			return;
		}

		facesStore.fetch(photoId);
	},
	{ immediate: true },
);

// Lazy fetch: only load NSFW detections when the overlay is toggled visible
watch(
	[() => photoStore.photo?.id, () => lycheeStore.nsfw_overlay_mode, isNsfwEnabled],
	([photoId, mode, nsfwEnabled]) => {
		if (!nsfwEnabled || photoId === undefined || mode === "hidden") {
			return;
		}
		nsfwDetectionsStore.fetch(photoId);
	},
	{ immediate: true },
);

// ---- Swipe navigation ----

// While the user has pinch-zoomed the page (native viewport zoom, see meta.blade.php
// `maximum-scale=4.0 user-scalable=yes`, kept on non-zoomable photos), a single-finger
// drag is panning around the page, not a navigation swipe. Gestures that started
// zoomed or used two fingers belong to pan & zoom (FR-078-09).
function isPageZoomed(): boolean {
	return typeof window !== "undefined" && window.visualViewport !== null && window.visualViewport.scale > 1.01;
}

// A drag that starts on the video controls (scrubbing the time or volume slider) belongs to them.
let isSwipeOnPlayerControls = false;

useSwipe(containerEl, {
	onSwipeStart(e: TouchEvent) {
		isSwipeOnPlayerControls = isOnPlayerControls(e.composedPath());
	},
	onSwipe(_e: TouchEvent) {},
	onSwipeEnd(_e: TouchEvent, direction: UseSwipeDirection) {
		// FR-082-10: in the sphere a drag looks around, never navigates.
		if (viewMode.value === ImageViewMode.Sphere || isPageZoomed() || panZoom.isSwipeBlocked() || isSwipeOnPlayerControls) {
			return;
		}
		if (direction === "left" && isLTR()) {
			emits("next");
		} else if (direction === "right" && isLTR()) {
			emits("previous");
		} else if (direction === "left" && !isLTR()) {
			emits("previous");
		} else if (direction === "right" && !isLTR()) {
			emits("next");
		} else if (is_swipe_vertically_to_go_back_enabled.value) {
			emits("goBack");
		}
	},
});
</script>
