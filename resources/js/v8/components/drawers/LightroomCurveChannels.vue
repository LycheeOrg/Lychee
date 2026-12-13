<template>
	<div role="radiogroup" :aria-label="$t('gallery.lightroom.groups.tone_curve')" class="flex items-center gap-1">
		<button
			v-for="option in OPTIONS"
			:key="option.key"
			type="button"
			role="radio"
			:data-channel="option.key"
			:aria-checked="modelValue === option.key"
			:aria-label="$t(option.label)"
			:title="$t(option.label)"
			class="grid size-6 cursor-pointer place-items-center rounded-full hover:bg-elevated focus-visible:outline-2 focus-visible:outline-primary"
			:class="modelValue === option.key ? 'ring-1 ring-inverted' : ''"
			@click="emit('update:modelValue', option.key)"
		>
			<span class="size-3 rounded-full" :class="option.swatch" />
		</button>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 131 (UI-131-01): which tone curve the drawer shows, All, Red, Green
 * or Blue, on the line of the panel's header (owner 2026-12-13).
 */
import type { CurveChannel } from "@/v8/utils/lightroomScales";

defineProps<{ modelValue: CurveChannel }>();
const emit = defineEmits<{ "update:modelValue": [channel: CurveChannel] }>();

const OPTIONS: { key: CurveChannel; label: string; swatch: string }[] = [
	{ key: "all", label: "gallery.lightroom.fields.channel_all", swatch: "bg-inverted/70" },
	{ key: "red", label: "gallery.lightroom.fields.hsl_red", swatch: "bg-red-500" },
	{ key: "green", label: "gallery.lightroom.fields.hsl_green", swatch: "bg-green-500" },
	{ key: "blue", label: "gallery.lightroom.fields.hsl_blue", swatch: "bg-blue-500" },
];
</script>
