<template>
	<UTooltip :text="$t('settings.all.reset_tooltip')">
		<UButton
			icon="lucide:circle-alert"
			color="warning"
			variant="link"
			size="xs"
			class="mt-1 p-0"
			:aria-label="$t('settings.all.reset_tooltip')"
		/>
	</UTooltip>
</template>
