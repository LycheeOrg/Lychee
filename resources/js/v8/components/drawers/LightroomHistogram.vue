<template>
	<div class="relative shrink-0">
		<svg
			viewBox="0 0 255 100"
			preserveAspectRatio="none"
			class="block h-24 w-full shrink-0"
			role="img"
			:aria-label="$t('gallery.lightroom.histogram')"
			dir="ltr"
			@mousemove="onMove"
			@mouseleave="emit('update:region', null)"
		>
			<rect v-if="lit !== null" data-part="region" :x="lit.from" y="0" :width="lit.to - lit.from + 1" height="100" class="fill-inverted/10" />
			<g class="isolate">
				<path
					v-for="channel in channels"
					:key="channel.name"
					:data-channel="channel.name"
					:d="channel.d"
					:fill="channel.fill"
					class="mix-blend-screen"
				/>
			</g>
		</svg>
		<span v-if="caption && region" data-part="caption" class="pointer-events-none absolute top-1 right-2 text-xs text-highlighted">{{
			caption
		}}</span>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 132, UI-132-01 (Q-132-13 B): the photo's histogram as Lightroom
 * draws it. Pure red, green and blue screened among themselves (an isolated
 * group, on a transparent background) add up where they overlap: yellow,
 * magenta, cyan, and grey where all three meet. The colours are the photo's
 * data, not the app's chrome, so the same in both themes.
 *
 * Hovering reports the region under the pointer (Blacks … Whites); the
 * drawer lights it here with its caption, and the matching Basic row
 * (owner 2026-12-13).
 */
import { computed } from "vue";
import { HISTOGRAM_REGIONS, areaPath, histogramScale, regionAt, smoothBins, type Histogram, type HistogramRegion } from "@/v8/utils/histogram";

const props = withDefaults(defineProps<{ histogram: Histogram; region?: HistogramRegion | null; caption?: string | null }>(), {
	region: null,
	caption: null,
});
const emit = defineEmits<{ "update:region": [region: HistogramRegion | null] }>();

const HEIGHT = 100;
const FILLS = { red: "rgb(200 0 0)", green: "rgb(0 200 0)", blue: "rgb(0 0 200)" } as const;

const channels = computed(() => {
	const smooth = { red: smoothBins(props.histogram.red), green: smoothBins(props.histogram.green), blue: smoothBins(props.histogram.blue) };
	const scale = histogramScale(smooth.red, smooth.green, smooth.blue);
	return (["red", "green", "blue"] as const).map((name) => ({ name, fill: FILLS[name], d: areaPath(smooth[name], scale, HEIGHT) }));
});

const lit = computed(() => HISTOGRAM_REGIONS.find((region) => region.key === props.region) ?? null);

function onMove(event: MouseEvent) {
	const box = (event.currentTarget as Element).getBoundingClientRect();
	if (box.width <= 0) {
		return;
	}
	const region = regionAt(Math.floor(((event.clientX - box.left) / box.width) * 256));
	if (region !== props.region) {
		emit("update:region", region);
	}
}
</script>
