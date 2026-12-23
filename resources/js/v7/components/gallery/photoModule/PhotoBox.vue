<template>
	<div
		v-if="photoStore.photo"
		id="imageview"
		ref="swipe"
		class="absolute top-0 left-0 w-full h-full flex items-center justify-center overflow-hidden"
		:class="{
			'pt-14': photoStore.imageViewMode === ImageViewMode.Pdf && !is_full_screen,
		}"
		@click="emits('rotateOverlay')"
	>
		<!--  This is a video file: put html5 player -->
		<video
			v-if="photoStore.imageViewMode == ImageViewMode.Video"
			id="image"
			ref="videoElement"
			width="auto"
			height="auto"
			controls
			class="absolute m-auto w-auto h-auto"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			autobuffer
			:autoplay="lycheeStore.can_autoplay"
			:loop="lycheeStore.is_video_loop_enabled"
		>
			<source :src="photoStore.photo.size_variants.original?.url ?? ''" />
			Your browser does not support the video tag.
		</video>
		<!-- This is a raw file: put a place holder -->
		<embed
			v-if="photoStore.imageViewMode == ImageViewMode.Pdf"
			id="image"
			alt="pdf"
			:title="photoStore.photo.title"
			aria-label="PDF preview"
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
			v-if="photoStore.imageViewMode == ImageViewMode.Raw"
			id="image"
			alt="placeholder"
			class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
			:src="getPlaceholderIcon()"
		/>
		<!-- This is a normal image: medium or original -->
		<img
			v-if="photoStore.imageViewMode == ImageViewMode.Medium"
			id="image"
			alt="medium"
			class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
			:src="photoStore.photo.size_variants.medium?.url ?? ''"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			:srcset="photoStore.srcSetMedium"
			:sizes="photoStore.sizesMedium"
		/>
		<img
			v-if="photoStore.imageViewMode == ImageViewMode.Original"
			id="image"
			alt="big"
			class="absolute m-auto w-auto h-auto bg-contain bg-center bg-no-repeat"
			:class="is_full_screen || is_slideshow_active ? 'max-w-full max-h-full' : 'max-w-full md:max-w-[calc(100%-56px)] max-h-[calc(100%-56px)]'"
			:style="photoStore.style"
			:src="photoStore.photo.size_variants.original?.url ?? ''"
		/>
		<!-- This is a livephoto : medium -->
		<div
			v-if="photoStore.imageViewMode == ImageViewMode.LivePhotoMedium"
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
			v-if="photoStore.imageViewMode == ImageViewMode.LivePhotoOriginal"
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
	</div>
</template>
<script setup lang="ts">
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useImageHelpers } from "@/utils/Helpers";
import { useSwipe, type UseSwipeDirection } from "@vueuse/core";
import * as LivePhotosKit from "livephotoskit";
import { storeToRefs } from "pinia";
import { computed, watchEffect, ref } from "vue";
import { useLtRorRtL } from "@/utils/Helpers";
import { ImageViewMode, usePhotoStore } from "@/stores/PhotoState";
import { useLivePhotoToggle } from "@/composables/photo/useLivePhotoToggle";

const { isLTR } = useLtRorRtL();

const swipe = ref<HTMLElement | null>(null);
const videoElement = ref<HTMLVideoElement | null>(null);
const livePhotoEl = ref<HTMLElement | null>(null);
const togglableStore = useTogglablesStateStore();

const lycheeStore = useLycheeStateStore();
const photoStore = usePhotoStore();

const props = defineProps<{
	/** Main lightbox: the dock plays Live Photos (FR-100-06); Flow and Moderation keep the native controls. */
	isLiveDockEnabled?: boolean;
}>();

const { is_swipe_vertically_to_go_back_enabled } = storeToRefs(lycheeStore);
const { is_slideshow_active, is_full_screen } = storeToRefs(togglableStore);

const { getPlaceholderIcon } = useImageHelpers();

// In the main lightbox the dock plays the Live Photo (FR-100-06): a looping `<video>` over the
// still, so LivePhotosKit only shows the still there, without its native "LIVE" badge.
const isLiveDockControlled = computed(() => props.isLiveDockEnabled === true);
const isLivePhotoMode = computed(
	() => photoStore.imageViewMode === ImageViewMode.LivePhotoMedium || photoStore.imageViewMode === ImageViewMode.LivePhotoOriginal,
);
const liveVideoUrl = computed(() => (isLivePhotoMode.value ? (photoStore.photo?.size_variants.live?.url ?? null) : null));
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

const emits = defineEmits<{
	rotateOverlay: [];
	goBack: [];
	next: [];
	previous: [];
}>();

useSwipe(swipe, {
	onSwipe(_e: TouchEvent) {},
	onSwipeEnd(_e: TouchEvent, direction: UseSwipeDirection) {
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
