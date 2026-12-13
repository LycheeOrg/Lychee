<template>
	<div role="radiogroup" :aria-label="$t('gallery.lightroom.groups.tone_curve')" class="flex items-center gap-1" @keydown="onKeydown">
		<button
			v-for="option in OPTIONS"
			:key="option.key"
			ref="radios"
			type="button"
			role="radio"
			:data-channel="option.key"
			:aria-checked="modelValue === option.key"
			:aria-label="$t(option.label)"
			:title="$t(option.label)"
			:tabindex="modelValue === option.key ? 0 : -1"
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
 * Feature 132 (UI-132-01): which tone curve the drawer shows, All, Red, Green
 * or Blue, on the line of the panel's header (owner 2026-12-13). A radio
 * group: one tab stop, the arrow keys move the selection and the focus
 * together (left and right mirrored in RTL) and never reach the gallery,
 * where they change photo.
 */
import { nextTick, useTemplateRef } from "vue";
import type { CurveChannel } from "@/v8/utils/lightroomScales";
import { useLtRorRtL } from "@/utils/Helpers";

const props = defineProps<{ modelValue: CurveChannel }>();
const emit = defineEmits<{ "update:modelValue": [channel: CurveChannel] }>();
const radios = useTemplateRef<HTMLButtonElement[]>("radios");
const { isLTR } = useLtRorRtL();

const OPTIONS: { key: CurveChannel; label: string; swatch: string }[] = [
	{ key: "all", label: "gallery.lightroom.fields.channel_all", swatch: "bg-inverted/70" },
	{ key: "red", label: "gallery.lightroom.fields.hsl_red", swatch: "bg-red-500" },
	{ key: "green", label: "gallery.lightroom.fields.hsl_green", swatch: "bg-green-500" },
	{ key: "blue", label: "gallery.lightroom.fields.hsl_blue", swatch: "bg-blue-500" },
];

/** How far each arrow key moves the selection, in the order of `OPTIONS`. */
function step(key: string): number {
	const forward = isLTR() ? "ArrowRight" : "ArrowLeft";
	const backward = isLTR() ? "ArrowLeft" : "ArrowRight";
	return { ArrowDown: 1, ArrowUp: -1, [forward]: 1, [backward]: -1 }[key] ?? 0;
}

function onKeydown(event: KeyboardEvent) {
	const delta = step(event.key);
	if (delta === 0) {
		return;
	}
	event.preventDefault();
	event.stopPropagation();
	const current = OPTIONS.findIndex((option) => option.key === props.modelValue);
	const next = (current + delta + OPTIONS.length) % OPTIONS.length;
	emit("update:modelValue", OPTIONS[next].key);
	// The new channel is rendered checked, and so focusable, on the next tick.
	nextTick(() => radios.value?.[next]?.focus());
}
</script>
