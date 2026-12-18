<template>
	<UPopover mode="hover" enable-touch>
		<button
			type="button"
			class="flex items-center rounded-full text-muted hover:text-default focus-visible:outline-2 focus-visible:outline-primary"
			data-part="field-help"
		>
			<UIcon name="lucide:circle-question-mark" class="size-4" />
			<span class="sr-only">{{ text }}</span>
		</button>
		<template #content>
			<p class="max-w-64 px-2.5 py-1.5 text-xs text-highlighted">{{ text }}</p>
		</template>
	</UPopover>
</template>

<script setup lang="ts">
/**
 * A form field's help as a question mark in a circle, the text in a small
 * card, for the `hint` slot of `UFormField`. Reka UI's hover card opens it on
 * mouse hover and keyboard focus, and with `enable-touch` a tap opens and
 * closes it; Escape or a tap outside closes it (Q-133-16 A). Screen readers
 * read the text from the button.
 */
defineProps<{ text: string }>();
</script>
