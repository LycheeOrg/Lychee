<template>
	<div class="relative h-3" dir="ltr" aria-hidden="true">
		<template v-if="gauge.track === null">
			<div data-part="track" class="absolute inset-x-0 top-1 h-0.5 rounded-full bg-accented" />
			<div
				data-part="fill"
				class="absolute top-1 h-0.5 rounded-full bg-primary"
				:style="{ left: percent(Math.min(gauge.position, gauge.origin)), width: percent(Math.abs(gauge.position - gauge.origin)) }"
			/>
		</template>
		<div
			v-else
			data-part="track"
			class="absolute inset-x-0 top-0.5 h-1 rounded-full bg-(image:--lr-track)"
			:style="{ '--lr-track': gauge.track }"
		/>
		<div
			v-if="gauge.origin > 0 && gauge.origin < 1"
			data-part="notch"
			class="absolute top-0 h-2 w-px -translate-x-1/2 bg-inverted/30"
			:style="{ left: percent(gauge.origin) }"
		/>
		<div
			data-part="pointer"
			class="absolute top-1.5 h-1 w-1.5 -translate-x-1/2 bg-inverted [clip-path:polygon(50%_0,100%_100%,0_100%)]"
			:style="{ left: percent(gauge.position) }"
		/>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 131, UI-131-01 (owner 2026-12-13): a Lightroom slider, read-only.
 * A small triangle under the line marks the value; a plain line also has a
 * notch at its origin and its active part (origin to value) in the primary
 * colour. Always left to right, like the numbers it stands for.
 */
import type { Gauge } from "@/v8/utils/lightroomScales";

defineProps<{ gauge: Gauge }>();

function percent(ratio: number): string {
	return `${Math.round(ratio * 10000) / 100}%`;
}
</script>
