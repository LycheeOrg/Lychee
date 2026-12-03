<template>
	<UTooltip :text="$t('gallery.menus.back')">
		<UButton
			:icon="isLTR() ? 'lucide:chevron-left' : 'lucide:chevron-right'"
			:class="isLTR() ? 'mr-2' : 'ml-2'"
			color="neutral"
			variant="ghost"
			:aria-label="$t('gallery.menus.back')"
			@click="emits('goBack')"
		/>
	</UTooltip>
</template>
<script setup lang="ts">
import { useLtRorRtL } from "@/utils/Helpers";

const { isLTR } = useLtRorRtL();

const emits = defineEmits<{
	goBack: [];
}>();
</script>
