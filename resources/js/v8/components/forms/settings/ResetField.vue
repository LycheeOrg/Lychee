<template>
	<UTooltip :text="$t('settings.all.reset_tooltip')">
		<UButton
			icon="lucide:circle-alert"
			color="warning"
			variant="link"
			size="xs"
			class="mt-1 p-0"
			:aria-label="$t('settings.all.reset_tooltip')"
			@click="emits('click')"
		/>
	</UTooltip>
</template>
<script setup lang="ts">
// Emitted by the button itself: a listener falling through to the tooltip is skipped by Vue
// when the click comes in the same millisecond as the reset action appears.
const emits = defineEmits<{ click: [] }>();
</script>
