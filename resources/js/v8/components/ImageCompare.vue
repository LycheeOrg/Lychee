<template>
	<div
		class="relative overflow-hidden select-none touch-none cursor-ew-resize"
		dir="ltr"
		@pointerdown="onPointerDown"
		@pointermove="onPointerMove"
		@pointerup="onPointerUp"
		@pointercancel="onPointerUp"
	>
		<!-- Feature 134 (FR-134-19, NFR-134-08): a before/after slider, the behaviour of OpenVue's
		     (PrimeVue 4.5.5's) ImageCompare rebuilt with Tailwind. The left image lies over the right one,
		     cut at the handle. A press anywhere moves the handle and a drag follows it (touch included:
		     there the native range answers on its thumb only); the range keeps the keys and the label.
		     Laid out left to right in every locale. -->
		<div data-side="right" class="absolute inset-0">
			<slot name="right" />
		</div>
		<div data-side="left" class="absolute inset-0" :style="{ clipPath: `inset(0 ${100 - position}% 0 0)` }">
			<slot name="left" />
		</div>
		<input
			ref="range"
			v-model.number="position"
			type="range"
			min="0"
			max="100"
			step="1"
			:aria-label="props.label"
			class="peer absolute inset-0 w-full h-full opacity-0 pointer-events-none"
		/>
		<div
			data-handle
			class="absolute inset-y-0 w-0.5 -translate-x-1/2 bg-white/90 shadow-[0_0_4px_rgba(0,0,0,0.6)] pointer-events-none peer-focus-visible:[&>div]:ring-2 peer-focus-visible:[&>div]:ring-primary-500"
			:style="{ left: `${position}%` }"
		>
			<div
				class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 size-10 rounded-full bg-white/90 text-neutral-900 shadow flex items-center justify-center"
			>
				<UIcon name="lucide:chevrons-left-right" class="size-5" />
			</div>
		</div>
	</div>
</template>
<script setup lang="ts">
import { ref } from "vue";

const props = defineProps<{
	/** Name of the range for assistive technologies. */
	label: string;
}>();

/** Position of the handle, in percent of the width from the left. */
const position = defineModel<number>({ default: 50 });

const range = ref<HTMLInputElement | null>(null);

/** The pointer that pressed the slider, while it is pressed. */
let pressingPointer: number | null = null;

function clampPercent(value: number): number {
	return Math.min(100, Math.max(0, value));
}

/** The position under the pointer; unchanged when the slider has no width. */
function percentAt(event: PointerEvent): number {
	const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
	if (box.width <= 0) {
		return position.value;
	}
	return clampPercent(((event.clientX - box.left) / box.width) * 100);
}

function focus() {
	range.value?.focus({ preventScroll: true });
}

function onPointerDown(event: PointerEvent) {
	if (event.button > 0) {
		return;
	}
	// No mouse events follow: the focus stays on the range and the image is not dragged away.
	event.preventDefault();
	pressingPointer = event.pointerId;
	(event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId);
	position.value = percentAt(event);
	focus();
}

function onPointerMove(event: PointerEvent) {
	if (pressingPointer === null || event.pointerId !== pressingPointer) {
		return;
	}
	position.value = percentAt(event);
}

function onPointerUp(event: PointerEvent) {
	if (event.pointerId !== pressingPointer) {
		return;
	}
	pressingPointer = null;
}

defineExpose({ focus });
</script>
