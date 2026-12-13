<template>
	<svg
		data-part="graph"
		viewBox="0 0 255 255"
		class="group w-full aspect-square rounded border border-default bg-(image:--lr-tint)"
		:style="tint === null ? undefined : { '--lr-tint': tint }"
		role="img"
		:aria-label="$t('gallery.lightroom.groups.tone_curve')"
		dir="ltr"
	>
		<path v-if="backdrop !== null" data-part="curve-histogram" :data-channel="backdrop.channel" :d="backdrop.d" :class="backdrop.fill" />
		<g class="stroke-current text-neutral-400/35" stroke-width="1">
			<line v-for="q in QUARTERS" :key="`v${q}`" :x1="q" y1="0" :x2="q" y2="255" />
			<line v-for="q in QUARTERS" :key="`h${q}`" x1="0" :y1="q" x2="255" :y2="q" />
		</g>
		<line x1="0" y1="255" x2="255" y2="0" class="stroke-current text-neutral-400/50" stroke-width="1" stroke-dasharray="4 4" />
		<path
			v-for="channel in shown"
			:key="channel.name"
			:data-channel="channel.name"
			:d="channel.d"
			fill="none"
			stroke-width="2"
			stroke-linecap="round"
			:class="['stroke-current', COLOURS[channel.name]]"
		/>
		<g data-part="points" class="opacity-0 transition-opacity duration-150 group-hover:opacity-100">
			<template v-for="channel in shown" :key="`points-${channel.name}`">
				<circle
					v-for="(point, i) in channel.points"
					:key="i"
					:data-channel="channel.name"
					:cx="point.input"
					:cy="255 - point.output"
					r="2.5"
					stroke-width="1"
					:class="['fill-(--ui-bg) stroke-current', COLOURS[channel.name]]"
				/>
			</template>
		</g>
	</svg>
</template>

<script setup lang="ts">
/**
 * Feature 132 (UI-132-01): the tone curves of a Lightroom edit, 0–255 on both
 * axes, drawn smooth through their points as Lightroom does. All overlays the
 * curves the edit bends; a colour shows only its curve over its tint; the
 * points show, small, while the graph is hovered. The channel is picked on
 * the panel's header line (`LightroomCurveChannels`, owner 2026-12-13); the
 * photo's histogram of that channel sits behind the curves.
 */
import { computed } from "vue";
import type { CurvePoint, LightroomCurves } from "@/v8/utils/lightroomEdit";
import { curveTint, type CurveChannel } from "@/v8/utils/lightroomScales";
import { smoothCurvePath } from "@/v8/utils/toneCurvePath";
import { areaPath, combined, histogramScale, smoothBins, type Histogram } from "@/v8/utils/histogram";

type Name = keyof LightroomCurves;

const props = withDefaults(defineProps<{ curves: LightroomCurves; channel: CurveChannel; histogram?: Histogram | null }>(), { histogram: null });

const COLOURS: Record<Name, string> = {
	master: "text-neutral-700 dark:text-neutral-200",
	red: "text-red-500",
	green: "text-green-500",
	blue: "text-blue-500",
};
const QUARTERS = [63.75, 127.5, 191.25];
/** The histogram behind the curves: all channels in grey, or the selected one in its colour (owner 2026-12-13). */
const BACKDROP_FILLS: Record<CurveChannel, string> = {
	all: "fill-neutral-400/25",
	red: "fill-red-500/25",
	green: "fill-green-500/25",
	blue: "fill-blue-500/25",
};
/** A channel the edit leaves alone: the straight line. */
const STRAIGHT: CurvePoint[] = [
	{ input: 0, output: 0 },
	{ input: 255, output: 255 },
];

const tint = computed(() => curveTint(props.channel));

const backdrop = computed(() => {
	if (props.histogram === null) {
		return null;
	}
	const bins = smoothBins(props.channel === "all" ? combined(props.histogram) : props.histogram[props.channel]);
	return { channel: props.channel, fill: BACKDROP_FILLS[props.channel], d: areaPath(bins, histogramScale(bins), 255) };
});

const shown = computed(() => {
	const names: Name[] = props.channel === "all" ? ["master", "red", "green", "blue"] : [props.channel];
	return names.flatMap((name) => {
		const points = props.curves[name] ?? (props.channel === "all" ? undefined : STRAIGHT);
		return points === undefined ? [] : [{ name, points, d: smoothCurvePath(points) }];
	});
});
</script>
