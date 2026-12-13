<template>
	<figure class="flex min-w-0 flex-col items-center gap-1.5">
		<figcaption class="max-w-full truncate text-xs text-toned">{{ wheel.label }}</figcaption>
		<div
			role="img"
			:aria-label="wheel.aria"
			class="relative aspect-square w-full max-w-24 rounded-full border border-default bg-(image:--lr-wheel)"
			:style="{ '--lr-wheel': HUE_WHEEL }"
		>
			<svg v-if="wheel.direction !== null" viewBox="0 0 100 100" class="absolute inset-0 size-full text-white/85" aria-hidden="true">
				<line
					data-part="direction"
					x1="50"
					y1="50"
					:x2="wheel.direction.x"
					:y2="wheel.direction.y"
					stroke="currentColor"
					stroke-width="1"
					stroke-dasharray="3 2.5"
					vector-effect="non-scaling-stroke"
				/>
			</svg>
			<span class="absolute top-1/2 left-1/2 size-1 -translate-1/2 rounded-full bg-inverted/40" />
			<span
				data-part="dot"
				class="absolute size-2.5 -translate-1/2 rounded-full border-2 border-white shadow-[0_0_0_1px_rgb(0_0_0/0.6)]"
				:style="{ left: `${wheel.dot.x}%`, top: `${wheel.dot.y}%` }"
			/>
		</div>
		<span class="text-xs tabular-nums text-muted" dir="ltr">{{ wheel.value }}</span>
		<div class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-2">
			<LightroomGauge :gauge="wheel.luminance.gauge" />
			<span class="w-6 text-end text-xs tabular-nums" dir="ltr">{{ wheel.luminance.value }}</span>
		</div>
	</figure>
</template>

<script setup lang="ts">
/**
 * Feature 131, UI-131-01 (owner 2026-12-13): a colour grading wheel as in
 * Lightroom, the dot at the hue (angle) and saturation (radius), the
 * luminance below.
 */
import LightroomGauge from "@/v8/components/drawers/LightroomGauge.vue";
import type { ColourWheel } from "@/v8/utils/lightroomEdit";
import { HUE_WHEEL } from "@/v8/utils/lightroomScales";

defineProps<{ wheel: ColourWheel }>();
</script>
