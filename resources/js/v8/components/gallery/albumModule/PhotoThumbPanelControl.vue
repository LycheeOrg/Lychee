<template>
	<!-- Tag filtering -->
	<div class="inline-flex items-center gap-0.5 pr-2 mr-2 border-r border-accented h-8" v-if="albumStore.modelAlbum">
		<UTooltip :text="$t('gallery.filter.by_tags')">
			<UButton
				icon="lucide:tag"
				color="neutral"
				variant="ghost"
				class="hover:text-default"
				:aria-label="$t('gallery.filter.by_tags')"
				@click="modalStore.toggleFilters"
			/>
		</UTooltip>
	</div>
	<!-- Star Rating Filter (visible only when rated photos exist) -->
	<div
		class="inline-flex items-center gap-0.5 pr-2 mr-2 border-r border-accented h-8"
		v-if="lycheeStore.is_se_enabled && (albumStore.album?.rights?.can_highlight || albumStore.album?.rights?.can_edit)"
	>
		<UTooltip :text="$t('gallery.album.show_highlighted')">
			<UButton
				icon="lucide:flag"
				:ui="{ leadingIcon: photosStore.photoRatingFilter === 'highlighted' ? FILL_OVERRIDE_CLASS : '' }"
				:label="String(photosStore.highlightedPhotosCount)"
				color="neutral"
				variant="ghost"
				class="hover:text-default"
				@click="handleShowHighlightedClick"
			/>
		</UTooltip>
	</div>
	<div
		v-if="photosStore.hasRatedPhotos"
		role="group"
		:aria-label="$t('gallery.filter.by_rating')"
		class="inline-flex items-center gap-0.5 pr-2 mr-2 border-r border-accented h-8"
	>
		<UTooltip v-for="star in 5" :key="star" :text="$t('gallery.filter.n_stars_or_higher', { n: star.toString() })">
			<button
				ref="starButtons"
				type="button"
				:aria-label="$t('gallery.filter.n_stars_or_higher', { n: star.toString() })"
				:aria-pressed="photosStore.photoRatingFilter === star"
				class="p-1 cursor-pointer transition-transform duration-150 hover:scale-110 rounded outline-primary/25 focus-visible:outline-3 focus-visible:ring-primary"
				@click="handleStarClick(star)"
				@keydown="handleKeyDown($event, star)"
			>
				<UIcon name="lucide:star" :class="starIconClass(star)" />
			</button>
		</UTooltip>
	</div>
	<!-- Feature 129 (FR-129-11): colour group, OR'ed -->
	<div
		v-if="isCullingFilterShown"
		role="group"
		:aria-label="$t('gallery.filter.by_colour')"
		class="inline-flex items-center gap-0.5 pr-2 mr-2 border-r border-accented h-8"
	>
		<UTooltip v-for="colour in COLOUR_FILTERS" :key="colour" :text="$t(COLOUR_FILTER_LABEL[colour])">
			<button
				type="button"
				:aria-label="$t(COLOUR_FILTER_LABEL[colour])"
				:aria-pressed="photosStore.colourFilter.includes(colour)"
				class="p-1 cursor-pointer rounded outline-primary/25 focus-visible:outline-3"
				@click="photosStore.toggleColourFilter(colour)"
			>
				<span class="block size-3 rounded-full" :class="colourDotClass(colour)" />
			</button>
		</UTooltip>
	</div>
	<!-- Feature 129 (FR-129-11): one cull choice -->
	<div
		v-if="isCullingFilterShown"
		role="group"
		:aria-label="$t('gallery.filter.by_cull')"
		class="inline-flex items-center gap-0.5 pr-2 mr-2 border-r border-accented h-8"
	>
		<UTooltip v-for="choice in CULL_CHOICES" :key="choice.value" :text="$t(choice.label)">
			<UButton
				:icon="choice.icon"
				color="neutral"
				:variant="photosStore.cullFilter === choice.value ? 'soft' : 'ghost'"
				class="hover:text-default"
				:aria-label="$t(choice.label)"
				:aria-pressed="photosStore.cullFilter === choice.value"
				@click="photosStore.setCullFilter(photosStore.cullFilter === choice.value ? null : choice.value)"
			/>
		</UTooltip>
	</div>
	<!-- Feature 129 (FR-129-18, UI-129-07): show rejected, off on every album load -->
	<div v-if="isShowRejectedShown" class="inline-flex items-center pr-2 mr-2 border-r border-accented h-8">
		<UTooltip :text="$t('gallery.filter.show_rejected')">
			<UButton
				:icon="photosStore.showRejected ? 'lucide:eye' : 'lucide:eye-off'"
				color="neutral"
				:variant="photosStore.showRejected ? 'soft' : 'ghost'"
				class="hover:text-default"
				:aria-label="$t('gallery.filter.show_rejected')"
				:aria-pressed="photosStore.showRejected"
				@click="photosStore.setShowRejected(!photosStore.showRejected)"
			/>
		</UTooltip>
	</div>
	<!-- Layout buttons -->
	<UTooltip :text="$t('gallery.layout.squares')">
		<a class="px-1 cursor-pointer group hidden sm:inline-block h-8" :aria-label="$t('gallery.layout.squares')" @click="layout = 'square'">
			<MiniIcon icon="squares" fill="fill-transparent" :class="layoutStore.squareClass" />
		</a>
	</UTooltip>
	<UTooltip :text="$t('gallery.layout.justified')">
		<a class="px-1 cursor-pointer group hidden sm:inline-block h-8" :aria-label="$t('gallery.layout.justified')" @click="layout = 'justified'">
			<MiniIcon icon="justified" fill="" :class="layoutStore.justifiedClass" />
		</a>
	</UTooltip>
	<UTooltip :text="$t('gallery.layout.masonry')">
		<a class="px-1 cursor-pointer group hidden sm:inline-block h-8" :aria-label="$t('gallery.layout.masonry')" @click="layout = 'masonry'">
			<MiniIcon icon="masonry" fill="fill-transparent" :class="layoutStore.masonryClass" />
		</a>
	</UTooltip>
	<UTooltip :text="$t('gallery.layout.grid')">
		<a class="px-1 cursor-pointer group hidden sm:inline-block h-8" :aria-label="$t('gallery.layout.grid')" @click="layout = 'grid'">
			<MiniIcon icon="grid" fill="fill-transparent" :class="layoutStore.gridClass" />
		</a>
	</UTooltip>
	<UTooltip :text="$t('gallery.layout.list')">
		<a class="px-1 cursor-pointer group hidden sm:inline-block h-8" :aria-label="$t('gallery.layout.list')" @click="layout = 'list'">
			<MiniIcon icon="list" fill="" :class="layoutStore.listClass" />
		</a>
	</UTooltip>
</template>
<script setup lang="ts">
import MiniIcon from "@/v8/components/icons/MiniIcon.vue";
import { useAlbumsStore } from "@/stores/AlbumsState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLayoutStore } from "@/stores/LayoutState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotosStore, type ColourFilter, type CullFilter, type PhotoRatingFilter } from "@/stores/PhotosState";
import { CullStatus } from "@/utils/cullStatus";
import { storeToRefs } from "pinia";
import { computed, ref, type Ref } from "vue";
import { FILL_OVERRIDE_CLASS } from "@/v8/icons";
import { COLOUR_LABEL_BG, COLOUR_LABELS } from "@/v8/composables/photo/culling";

const layoutStore = useLayoutStore();
const photosStore = usePhotosStore();
const lycheeStore = useLycheeStateStore();
const albumsStore = useAlbumsStore();
const albumStore = useAlbumStore();
const { layout } = storeToRefs(layoutStore);
const modalStore = useTogglablesStateStore();
const starButtons: Ref<HTMLButtonElement[]> = ref([]);

const COLOUR_FILTERS: ColourFilter[] = [...COLOUR_LABELS, "none"];
const COLOUR_FILTER_LABEL: Record<ColourFilter, string> = {
	red: "gallery.filter.colour_red",
	yellow: "gallery.filter.colour_yellow",
	green: "gallery.filter.colour_green",
	blue: "gallery.filter.colour_blue",
	none: "gallery.filter.no_label",
};
const CULL_CHOICES: { value: CullFilter; icon: string; label: string }[] = [
	{ value: CullStatus.PICKED, icon: "lucide:check", label: "gallery.filter.picked" },
	{ value: CullStatus.REJECTED, icon: "lucide:x", label: "gallery.filter.rejected" },
	{ value: CullStatus.UNFLAGGED, icon: "lucide:minus", label: "gallery.filter.unflagged" },
];

/** Pro only; the values reach curators only, so `hasCullingValues` also gates on FR-129-08. */
const isCullingFilterShown = computed(() => lycheeStore.is_pro_enabled && photosStore.hasCullingValues);
const isShowRejectedShown = computed(() => lycheeStore.is_pro_enabled && photosStore.hidesRejected && photosStore.hasRejectedPhotos);

/** Filled dot for a colour, hollow ring for "no label"; a ring marks the active ones. */
function colourDotClass(colour: ColourFilter): string {
	const fill = colour === "none" ? "border border-neutral-400 dark:border-neutral-500" : COLOUR_LABEL_BG[colour];
	const ring = photosStore.colourFilter.includes(colour) ? "ring-2 ring-offset-1 ring-offset-default ring-primary" : "opacity-70 hover:opacity-100";
	return `${fill} ${ring}`;
}

/**
 * Handle star click - toggle filter on/off
 */
function handleStarClick(star: number): void {
	const current = photosStore.photoRatingFilter;
	if (current === star) {
		photosStore.setPhotoRatingFilter(null);
	} else {
		photosStore.setPhotoRatingFilter(star as PhotoRatingFilter);
	}
}

function handleShowHighlightedClick(): void {
	if (photosStore.photoRatingFilter === "highlighted") {
		photosStore.setPhotoRatingFilter(null);
	} else {
		photosStore.setPhotoRatingFilter("highlighted");
	}
}

/**
 * Handle keyboard navigation within star filter group
 */
function handleKeyDown(event: KeyboardEvent, star: number): void {
	if (event.key === "ArrowRight" && star < 5) {
		event.preventDefault();
		starButtons.value[star]?.focus();
	} else if (event.key === "ArrowLeft" && star > 1) {
		event.preventDefault();
		starButtons.value[star - 2]?.focus();
	} else if (event.key === "Enter" || event.key === " ") {
		event.preventDefault();
		handleStarClick(star);
	}
}

function starIconClass(star: number): string {
	const filter = photosStore.photoRatingFilter;
	const filled = typeof filter === "number" && star <= filter;
	return filled ? `text-yellow-500 text-base ${FILL_OVERRIDE_CLASS}` : "text-neutral-400 dark:text-neutral-500 hover:text-yellow-400 text-base";
}
</script>
