<template>
	<div class="relative w-full h-full flex flex-col gap-2 p-2 dark:bg-black" dir="ltr">
		<!-- Feature 134 (FR-134-19, UI-134-05): two versions of the photo in a before/after slider, in place
		     of the photo (Q-134-13 B). A select above each side shows any version with a file to compare
		     but the other side's (Q-134-14 A). Left to right in every locale, like the slider.
		     The versions sit side by side or one above the other (owner 2026-12-19): the left select
		     then picks the top one. -->
		<!-- In the order they are seen, so Tab follows them. -->
		<div class="flex items-center justify-between gap-2">
			<USelect
				:model-value="compared?.left"
				:items="itemsFor('left')"
				:aria-label="$t(layout.firstLabel)"
				class="w-44"
				@update:model-value="(value: unknown) => pick('left', value)"
				@update:open="onMenuOpenChange"
			/>
			<div class="flex items-center gap-1">
				<UTooltip :text="$t(layout.toggleLabel)">
					<UButton
						:icon="layout.toggleIcon"
						color="neutral"
						variant="ghost"
						:aria-label="$t(layout.toggleLabel)"
						@click="versionsStore.toggleSeparator()"
					/>
				</UTooltip>
				<UButton
					icon="lucide:x"
					:label="$t('dialogs.button.close')"
					color="neutral"
					variant="ghost"
					:aria-label="$t('gallery.photo.versions.compare_close')"
					@click="versionsStore.closeVersions()"
				/>
			</div>
			<USelect
				:model-value="compared?.right"
				:items="itemsFor('right')"
				:aria-label="$t(layout.secondLabel)"
				class="w-44"
				@update:model-value="(value: unknown) => pick('right', value)"
				@update:open="onMenuOpenChange"
			/>
		</div>
		<ImageCompare
			v-if="compared !== undefined"
			ref="slider"
			class="grow min-h-0"
			:label="$t('gallery.photo.versions.compare_slider')"
			:separator="separator"
			@hover="onHover"
		>
			<template v-for="side in SIDES" :key="side" #[side]>
				<img
					v-if="urls[compared[side]] !== undefined"
					:src="urls[compared[side]]"
					:alt="labelOf(compared[side])"
					draggable="false"
					class="w-full h-full object-contain"
				/>
				<div v-else-if="failed[compared[side]]" class="w-full h-full flex items-center justify-center">
					<UIcon name="lucide:image-off" class="size-10 text-muted" />
				</div>
			</template>
		</ImageCompare>
	</div>
</template>
<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import ImageCompare from "@/v8/components/ImageCompare.vue";
import PhotoVersionsService from "@/services/photo-versions-service";
import { isObjectUrl } from "@/services/asset-url";
import { usePhotoVersionsStore, type CompareSeparator, type CompareSide } from "@/stores/PhotoVersionsState";

const SIDES: CompareSide[] = ["left", "right"];

/** The selects' names, and the button that switches to the other layout. */
const LAYOUTS: Record<CompareSeparator, { firstLabel: string; secondLabel: string; toggleLabel: string; toggleIcon: string }> = {
	vertical: {
		firstLabel: "gallery.photo.versions.compare_left",
		secondLabel: "gallery.photo.versions.compare_right",
		toggleLabel: "gallery.photo.versions.compare_top_bottom",
		toggleIcon: "lucide:square-split-vertical",
	},
	horizontal: {
		firstLabel: "gallery.photo.versions.compare_top",
		secondLabel: "gallery.photo.versions.compare_bottom",
		toggleLabel: "gallery.photo.versions.compare_side_by_side",
		toggleIcon: "lucide:square-split-horizontal",
	},
};

const versionsStore = usePhotoVersionsStore();
const { compared, photo_id, separator } = storeToRefs(versionsStore);
const layout = computed(() => LAYOUTS[separator.value]);

/** Files read so far, by version number. */
const urls = ref<Record<number, string>>({});
/** Versions whose file could not be read. */
const failed = ref<Record<number, boolean>>({});
const requested = new Set<number>();
let isClosed = false;

const slider = ref<InstanceType<typeof ImageCompare> | null>(null);

function labelOf(number: number): string {
	return versionsStore.versionOf(number)?.is_current === true
		? trans("gallery.photo.versions.current")
		: trans("gallery.photo.versions.version", { number: String(number) });
}

function itemsFor(side: CompareSide): Array<{ label: string; value: number }> {
	return versionsStore.optionsFor(side).map((version) => ({ label: labelOf(version.version), value: version.version }));
}

function pick(side: CompareSide, value: unknown) {
	if (typeof value === "number") {
		versionsStore.setSide(side, value);
	}
}

function forget(url: string) {
	if (isObjectUrl(url)) {
		URL.revokeObjectURL(url);
	}
}

/** Reads a version's file once; a failure leaves the image icon on its side. */
function load(number: number) {
	const photoId = photo_id.value;
	const file = versionsStore.versionOf(number)?.compare_variant ?? null;
	if (photoId === undefined || file === null || requested.has(number)) {
		return;
	}
	requested.add(number);
	PhotoVersionsService.fileUrl(photoId, number, file)
		.then((url) => {
			if (isClosed) {
				forget(url);
				return;
			}
			urls.value = { ...urls.value, [number]: url };
		})
		.catch(() => {
			failed.value = { ...failed.value, [number]: true };
		});
}

watch(
	compared,
	(pair) => {
		if (pair !== undefined) {
			load(pair.left);
			load(pair.right);
		}
	},
	{ immediate: true },
);

/**
 * Escape closes an open version menu before the panel shortcuts (on window) see the same
 * keydown: they stay paused until it is dispatched, or it would also end the comparison.
 */
function onMenuOpenChange(open: boolean) {
	if (open) {
		versionsStore.is_menu_open = true;
		return;
	}
	setTimeout(() => {
		versionsStore.is_menu_open = false;
	}, 0);
}

onMounted(() => {
	nextTick(() => slider.value?.focus());
});

/** The version under the pointer, for its row in the versions drawer (FR-134-19). */
function onHover(side: CompareSide | undefined) {
	versionsStore.pointed = side === undefined ? undefined : compared.value?.[side];
}

onUnmounted(() => {
	isClosed = true;
	versionsStore.is_menu_open = false;
	versionsStore.pointed = undefined;
	Object.values(urls.value).forEach(forget);
});
</script>
