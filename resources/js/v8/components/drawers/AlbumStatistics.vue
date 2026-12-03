<template>
	<Collapse class="w-full flex flex-wrap justify-center" :when="areStatisticsOpen">
		<UCard
			v-if="albumStore.album"
			class="border-0 w-full max-w-7xl"
			:ui="{ header: 'hidden', body: 'flex sm:justify-center flex-wrap lg:flex-nowrap justify-start items-start' }"
		>
			<TotalCard v-if="total !== undefined" :total="total" />
			<SizeVariantMeter v-if="albumStore.config?.is_model_album" />
		</UCard>
		<UCard
			v-if="photosStore.photos.length > 0 && exifTables !== undefined"
			class="border-0 w-full max-w-7xl"
			:ui="{
				header: 'hidden',
				body: 'flex justify-evenly flex-wrap lg:flex-nowrap shadow-inner shad shadow-black/10 rounded-xl p-4 bg-elevated/50',
			}"
		>
			<StatTable :value="exifTables.lens" :header="$t('gallery.album.stats.lens')" />
			<StatTable :value="exifTables.shutter" :header="$t('gallery.album.stats.shutter')" />
			<StatTable :value="exifTables.aperture" :header="$t('gallery.album.stats.aperture')" />
			<StatTable :value="exifTables.iso" :header="$t('gallery.album.stats.iso')" />
			<StatTable :value="exifTables.model" :header="$t('gallery.album.stats.model')" :is-last="true" />
		</UCard>
	</Collapse>
</template>
<script setup lang="ts">
import PhotoChildrenV3Service from "@/services/photo-children-v3-service";
import StatisticsService from "@/services/statistics-service";
import { Ref, ref, watch } from "vue";
import { Collapse } from "vue-collapsed";
import TotalCard from "@/v8/components/statistics/TotalCard.vue";
import { DataForTable, TotalAlbum } from "@/composables/album/albumStatistics";
import SizeVariantMeter from "@/v8/components/statistics/SizeVariantMeter.vue";
import StatTable from "./StatTable.vue";
import { usePhotosStore } from "@/stores/PhotosState";
import { useAlbumStore } from "@/stores/AlbumState";

type ExifTables = Record<"lens" | "shutter" | "aperture" | "iso" | "model", DataForTable[]>;

const areStatisticsOpen = defineModel("open", { default: false }) as Ref<boolean>;

const photosStore = usePhotosStore();
const albumStore = useAlbumStore();

const exifTables = ref<ExifTables | undefined>(undefined);
const total = ref<TotalAlbum | undefined>(undefined);
/** Bumped by every load, so only the responses of the latest one are shown. */
let loadGeneration = 0;

function toTable(counts: App.Http.Resources.V3.ExifCountsResource, prefix: string = ""): DataForTable[] {
	return counts.keys.map((key, i) => ({ key: prefix + key, value: counts.counts[i] }));
}

function isCurrent(generation: number, albumId: string): boolean {
	return generation === loadGeneration && albumStore.album?.id === albumId;
}

/**
 * The EXIF counts come from the server (Feature 122, ADR-122-01): the photo
 * tiles carry no EXIF until their details are fetched one by one. The
 * previous results are hidden until the new ones arrive, and responses of an
 * earlier load or of an album no longer shown are dropped.
 */
function load(albumId: string) {
	const generation = ++loadGeneration;
	exifTables.value = undefined;
	total.value = undefined;

	StatisticsService.getTotalAlbumSpace(albumId).then((response) => {
		if (!isCurrent(generation, albumId)) {
			return;
		}
		const stats = response.data[0];
		total.value = {
			num_photos: stats.num_photos,
			num_albums: stats.num_descendants,
			size: stats.size,
		};
	});
	PhotoChildrenV3Service.getStatistics(albumId).then((response) => {
		if (!isCurrent(generation, albumId)) {
			return;
		}
		const counts = response.data;
		exifTables.value = {
			lens: toTable(counts.lens),
			shutter: toTable(counts.shutter),
			aperture: toTable(counts.aperture, "ƒ / "),
			iso: toTable(counts.iso),
			model: toTable(counts.model),
		};
	});
}

// Asked again on every opening (FR-122-07), so uploads and edits show; nothing while closed.
watch(
	[areStatisticsOpen, () => albumStore.config?.is_model_album ?? false, () => albumStore.album?.id],
	([isOpen, isModelAlbum, albumId]) => {
		if (!isModelAlbum || albumId === undefined) {
			loadGeneration++;
			exifTables.value = undefined;
			total.value = undefined;
			return;
		}
		if (isOpen) {
			load(albumId);
		}
	},
	{ immediate: true },
);
</script>
