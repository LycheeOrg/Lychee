<template>
	<div
		class="relative overflow-hidden select-none touch-none"
		:class="layout.root"
		dir="ltr"
		@pointerdown="onPointerDown"
		@pointermove="onPointerMove"
		@pointerup="onPointerUp"
		@pointercancel="onPointerUp"
		@pointerleave="onPointerLeave"
		@wheel="onWheel"
	>
		<!-- Feature 134 (FR-134-19, NFR-134-08): a before/after slider, the behaviour of OpenVue's
		     (PrimeVue 4.5.5's) ImageCompare rebuilt with Tailwind. The left image lies over the right one,
		     cut at the handle. A press anywhere moves the handle and a drag follows it (touch included:
		     there the native range answers on its thumb only); the range keeps the keys and the label.
		     The wheel moves the handle too, down or right to the right (owner 2026-12-19).
		     It tells which side the pointer is over, for the versions drawer to emphasise its row (owner 2026-12-19).
		     The separator is vertical (left and right) or horizontal (owner 2026-12-19): then the left
		     image is on top, and the range is vertical, counted from the bottom, so the up key moves
		     the handle up. Laid out left to right in every locale. -->
		<div data-side="right" class="absolute inset-0">
			<slot name="right" />
		</div>
		<div data-side="left" class="absolute inset-0" :style="{ clipPath: layout.clip(position) }">
			<slot name="left" />
		</div>
		<input
			ref="range"
			v-model.number="rangeValue"
			type="range"
			min="0"
			max="100"
			step="1"
			:aria-label="props.label"
			:aria-orientation="layout.ariaOrientation"
			class="peer absolute inset-0 w-full h-full opacity-0 pointer-events-none"
		/>
		<div
			data-handle
			class="absolute bg-white/90 dark:bg-neutral-800 shadow-[0_0_4px_rgba(0,0,0,0.6)] dark:shadow-[0_0_0_1px_rgba(255,255,255,0.15)] pointer-events-none peer-focus-visible:[&>div]:ring-2 peer-focus-visible:[&>div]:ring-primary-500"
			:class="layout.bar"
			:style="{ [layout.edge]: `${position}%` }"
		>
			<!-- Dark in dark mode, with a faint edge so it stays visible on a dark photo. -->
			<div
				class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 size-10 rounded-full bg-white/90 dark:bg-neutral-800 text-neutral-900 dark:text-neutral-100 shadow dark:ring-1 dark:ring-white/15 flex items-center justify-center"
			>
				<UIcon :name="layout.icon" class="size-5" />
			</div>
		</div>
	</div>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";

type Separator = "vertical" | "horizontal";

const props = withDefaults(
	defineProps<{
		/** Name of the range for assistive technologies. */
		label: string;
		/** Vertical: the images side by side; horizontal: one above the other. */
		separator?: Separator;
	}>(),
	{ separator: "vertical" },
);

/** Position of the handle, in percent of the width from the left (of the height from the top when horizontal). */
const position = defineModel<number>({ default: 50 });

type Side = "left" | "right";

const emit = defineEmits<{
	/** The side under the pointer when it changes (the top one is `left`), undefined once the pointer leaves. */
	hover: [side: Side | undefined];
}>();

/** The side last told. */
let shownSide: Side | undefined = undefined;
/** Where the pointer rests over the slider, in percent along its axis; undefined once it leaves. */
let pointerAt: number | undefined = undefined;

const LAYOUTS = {
	vertical: {
		root: "cursor-ew-resize",
		bar: "inset-y-0 w-0.5 -translate-x-1/2",
		edge: "left",
		icon: "lucide:chevrons-left-right",
		ariaOrientation: "horizontal",
		clip: (at: number) => `inset(0 ${100 - at}% 0 0)`,
	},
	horizontal: {
		root: "cursor-ns-resize",
		bar: "inset-x-0 h-0.5 -translate-y-1/2",
		edge: "top",
		icon: "lucide:chevrons-up-down",
		ariaOrientation: "vertical",
		clip: (at: number) => `inset(0 0 ${100 - at}% 0)`,
	},
} as const;

const isHorizontal = computed(() => props.separator === "horizontal");
const layout = computed(() => LAYOUTS[props.separator]);

/** A vertical range counts from the bottom: its value is the share of the bottom image. */
const rangeValue = computed({
	get: () => (isHorizontal.value ? 100 - position.value : position.value),
	set: (value: number) => (position.value = isHorizontal.value ? 100 - value : value),
});

const range = ref<HTMLInputElement | null>(null);

/** The pointer that pressed the slider, while it is pressed. */
let pressingPointer: number | null = null;

function clampPercent(value: number): number {
	return Math.min(100, Math.max(0, value));
}

/** Where the slider starts and how long it is, along the axis the handle moves on. */
function axisOf(element: HTMLElement): { start: number; size: number } {
	const box = element.getBoundingClientRect();
	return isHorizontal.value ? { start: box.top, size: box.height } : { start: box.left, size: box.width };
}

/** The position under the pointer; unchanged when the slider has no length. */
function percentAt(event: PointerEvent): number {
	const axis = axisOf(event.currentTarget as HTMLElement);
	if (axis.size <= 0) {
		return position.value;
	}
	const pointer = isHorizontal.value ? event.clientY : event.clientX;
	return clampPercent(((pointer - axis.start) / axis.size) * 100);
}

/** Pixels of one line when the wheel counts in lines (Firefox with a mouse). */
const LINE_HEIGHT_PX = 16;

/** The axis scrolled the most: a trackpad gives both. */
function dominantDelta(event: WheelEvent): number {
	return Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : event.deltaY;
}

function toPixels(delta: number, mode: number, size: number): number {
	if (mode === WheelEvent.DOM_DELTA_LINE) {
		return delta * LINE_HEIGHT_PX;
	}
	if (mode === WheelEvent.DOM_DELTA_PAGE) {
		return delta * size;
	}
	return delta;
}

/** The handle follows the distance scrolled; the page and the photo view do not scroll. */
function onWheel(event: WheelEvent) {
	const size = axisOf(event.currentTarget as HTMLElement).size;
	if (size <= 0) {
		return;
	}
	event.preventDefault();
	const pixels = toPixels(dominantDelta(event), event.deltaMode, size);
	position.value = clampPercent(position.value + (pixels / size) * 100);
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

function reportSide(side: Side | undefined) {
	if (side === shownSide) {
		return;
	}
	shownSide = side;
	emit("hover", side);
}

/** While a press drags the handle the pointer sits on it: no side is told then. */
function sideAt(at: number): Side {
	return at < position.value ? "left" : "right";
}

function onPointerMove(event: PointerEvent) {
	if (pressingPointer === null) {
		pointerAt = percentAt(event);
		reportSide(sideAt(pointerAt));
		return;
	}
	if (event.pointerId !== pressingPointer) {
		return;
	}
	position.value = percentAt(event);
}

function onPointerLeave() {
	pointerAt = undefined;
	reportSide(undefined);
}

/** The handle moved by wheel or keys under a pointer at rest: the side under it may have changed. */
watch(position, () => {
	if (pointerAt !== undefined && pressingPointer === null) {
		reportSide(sideAt(pointerAt));
	}
});

/** A drag ends where the pointer now rests: the side under it is told from there. */
function onPointerUp(event: PointerEvent) {
	if (event.pointerId !== pressingPointer) {
		return;
	}
	pressingPointer = null;
	pointerAt = percentAt(event);
	reportSide(sideAt(pointerAt));
}

defineExpose({ focus });
</script>
