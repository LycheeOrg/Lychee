<template>
	<UTooltip :text="text">
		<button
			type="button"
			class="flex items-center rounded-full text-muted hover:text-default focus-visible:outline-2 focus-visible:outline-primary"
			data-part="field-help"
		>
			<UIcon name="lucide:circle-question-mark" class="size-4" />
			<span class="sr-only">{{ text }}</span>
		</button>
	</UTooltip>
</template>

<script setup lang="ts">
/**
 * A form field's help as a question mark in a circle, the text in a tooltip,
 * for the `hint` slot of `UFormField`. The button takes the keyboard focus,
 * which opens the tooltip; screen readers read the text.
 */
defineProps<{ text: string }>();
</script>
