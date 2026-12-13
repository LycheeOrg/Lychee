<template>
	<svg
		viewBox="0 0 255 255"
		class="w-full max-w-48 aspect-square rounded border border-default"
		role="img"
		:aria-label="$t('gallery.lightroom.groups.tone_curve')"
	>
		<line x1="0" y1="255" x2="255" y2="0" class="stroke-current text-neutral-400/40" stroke-width="1" stroke-dasharray="4 4" />
		<polyline
			v-for="channel in channels"
			:key="channel.name"
			:points="channel.points"
			fill="none"
			stroke-width="2"
			:class="['stroke-current', channel.colour]"
		/>
	</svg>
</template>

<script setup lang="ts">
/** Feature 131 (UI-131-01): the tone curves of a Lightroom edit, 0–255 on both axes. */
import { computed } from "vue";
import type { LightroomCurves } from "@/v8/utils/lightroomEdit";

const props = defineProps<{ curves: LightroomCurves }>();

const COLOURS: Record<string, string> = {
	master: "text-neutral-700 dark:text-neutral-200",
	red: "text-red-500",
	green: "text-green-500",
	blue: "text-blue-500",
};

const channels = computed(() =>
	(["master", "red", "green", "blue"] as const).flatMap((name) => {
		const points = props.curves[name];
		return points === undefined ? [] : [{ name, colour: COLOURS[name], points: points.map((p) => `${p.input},${255 - p.output}`).join(" ") }];
	}),
);
</script>
