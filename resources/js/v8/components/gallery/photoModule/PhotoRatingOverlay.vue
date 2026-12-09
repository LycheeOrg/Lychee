<template>
	<div
		v-if="(isRatingEnabled || showsColours) && !are_details_open && !photoStore.is_zoomed"
		ref="ratingZone"
		:class="{
			'absolute bottom-0 w-full sm:w-1/2 left-1/2 -translate-x-1/2 z-20 sm:h-1/8 h-14 pointer-events-none': true,
			'opacity-100': isHoverMode && isRevealed,
			'opacity-50 lg:opacity-20': isHoverMode && !isTouchDevice() && !isFullTransparency && !isRevealed,
			'transition-opacity duration-500 ease-in-out': isHoverMode && !isTouchDevice(),
			'opacity-75': isHoverMode && isTouchDevice() && !isFullTransparency,
			'opacity-0': isHoverMode && isFullTransparency && !isRevealed,
			hidden: is_slideshow_active,
		}"
	>
		<div
			v-if="isRatingEnabled && displayedRating > 0"
			class="absolute left-1/2 -translate-x-1/2 bottom-7 text-shadow"
			:class="{ 'opacity-0': isHovered }"
		>
			<StarRow :rating="displayedRating" size="large" />
		</div>
		<div v-if="showsStars || showsColours" class="absolute left-1/2 -translate-x-1/2 bottom-7 text-shadow pointer-events-auto">
			<!-- Star rating buttons (1-5) -->
			<Rating
				v-if="showsStars"
				:loading="loading"
				:selectedRating="photoStore.photo?.rating?.rating_user"
				:handleRatingClick="rate"
				:amber="true"
			/>
			<!-- Feature 129, Q-129-40: the colours right of the stars (which stay centred), alone and centred without them. -->
			<div
				v-if="showsColours"
				data-testid="colour-labels"
				class="flex items-center w-max h-6"
				:class="{ 'absolute left-full top-0 ml-3': showsStars }"
			>
				<UTooltip v-for="colour in COLOUR_LABELS" :key="colour" :text="$t(`gallery.menus.label_${colour}`)">
					<button
						type="button"
						class="inline-block w-4 h-4 mx-1 rounded-full cursor-pointer"
						:class="[
							COLOUR_LABEL_BG[colour],
							photoStore.photo?.colour_label === colour ? 'ring-2 ring-white' : 'opacity-70 hover:opacity-100',
						]"
						:aria-label="$t(`gallery.menus.label_${colour}`)"
						:aria-pressed="photoStore.photo?.colour_label === colour"
						@click="emits('setColourLabel', photoStore.photo?.colour_label === colour ? null : colour)"
					/>
				</UTooltip>
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { usePointerZone } from "@/v8/composables/photo/usePointerZone";
import { ImageViewMode, usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { isTouchDevice } from "@/utils/keybindings-utils";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { storeToRefs } from "pinia";
import StarRow from "@/v8/components/icons/StarRow.vue";
import { useUserStore } from "@/stores/UserState";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useRating } from "@/composables/photo/useRating";
import Rating from "@/v8/components/forms/basic/rating.vue";
import { COLOUR_LABELS, COLOUR_LABEL_BG } from "@/v8/composables/photo/culling";

const props = withDefaults(
	defineProps<{
		/** Colour buttons (Feature 129: the album's `can_cull`, Pro). */
		canCull?: boolean;
	}>(),
	{ canCull: false },
);

const emits = defineEmits<{
	setColourLabel: [colour_label: App.Enum.ColourLabel | null];
}>();

const photoStore = usePhotoStore();
const lycheeStore = useLycheeStateStore();
const togglableStore = useTogglablesStateStore();
const userStore = useUserStore();
const toast = useAppToast();

const { is_slideshow_active, are_details_open } = storeToRefs(togglableStore);

const { loading, handleRatingClick } = useRating(photoStore, toast, userStore);

// The overlay zone ignores pointer events so clicks reach the face overlay below; only the stars are interactive.
const ratingZone = ref<HTMLElement | null>(null);
const { isInside: isHovered } = usePointerZone(ratingZone);
const isRevealed = computed(() => isHovered.value && !isTouchDevice());

function rate(rating: 1 | 2 | 3 | 4 | 5 | 0) {
	if (photoStore?.photo) {
		handleRatingClick(photoStore.photo.id, rating);
	}
}

// Compute which rating should be shown on thumbnails
const displayedRating = computed(() => {
	if (lycheeStore.is_rating_show_avg_in_photo_view_enabled) {
		return photoStore.photo?.rating?.rating_avg ?? 0;
	}
	return photoStore.photo?.rating?.rating_user ?? 0;
});

// Compute if rating should be shown in photo view
const isRatingEnabled = computed(() => {
	// The overlay would sit on top of the native video controls and swallow seek-bar drags.
	if (photoStore.imageViewMode === ImageViewMode.Video) {
		return false;
	}
	if (photoStore.photo?.rating === null) {
		return false;
	}
	if (lycheeStore.rating_photo_view_mode === "never") {
		return false;
	}
	return true;
});

// The interactive stars, for a logged-in user.
const showsStars = computed(() => isRatingEnabled.value && userStore.isLoggedIn && (photoStore.photo?.rating ?? null) !== null);

// Feature 129, Q-129-40: never on videos, where the zone would sit on the native controls.
const showsColours = computed(() => props.canCull && photoStore.photo !== undefined && photoStore.imageViewMode !== ImageViewMode.Video);

const isHoverMode = computed(() => lycheeStore.rating_photo_view_mode === "hover");
const isFullTransparency = computed(() => {
	if (isTouchDevice()) {
		return lycheeStore.is_mobile_dock_full_transparency_enabled;
	}
	return lycheeStore.is_desktop_dock_full_transparency_enabled;
});
</script>
