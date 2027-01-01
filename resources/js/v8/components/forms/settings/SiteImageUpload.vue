<template>
	<UFileUpload v-slot="{ open }" :model-value="null" accept="image/png,image/jpeg,image/webp" :preview="false" reset @update:model-value="upload">
		<UTooltip :text="$t('settings.site_image.upload')">
			<UButton
				icon="lucide:upload"
				color="neutral"
				variant="link"
				size="sm"
				:loading="busy"
				:aria-label="$t('settings.site_image.upload')"
				@click="open()"
			/>
		</UTooltip>
	</UFileUpload>
</template>
<script setup lang="ts">
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import SiteImageService from "@/v8/services/site-image-service";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import { useAppToast } from "@/v8/composables/useAppToast";

// The upload button in a site image input (Feature 146, FR-146-07 … FR-146-09): the server decides what it accepts.
const emits = defineEmits<{
	uploaded: [image: App.Http.Resources.Models.SiteImageResource];
}>();

const toast = useAppToast();
const siteImages = useSiteImagesStore();
const busy = ref(false);

// Nuxt UI types the picked file loosely without a typed v-model; it is a File, or null when cleared.
function upload(file: unknown) {
	if (!(file instanceof File)) {
		return;
	}
	busy.value = true;
	SiteImageService.upload(file)
		.then((response) => {
			siteImages.urls[response.data.value] = response.data.url;
			emits("uploaded", response.data);
		})
		.catch((error) => {
			// No response (network down) gets no global overlay, so it is toasted here with its own message.
			if (!error.response) {
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: error.message, life: 3000 });
			}
			// A rejected or too large file; any other failure already shows the global error overlay.
			if ([422, 413].includes(error.response?.status)) {
				toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans("settings.site_image.upload_failed"), life: 3000 });
			}
		})
		.finally(() => (busy.value = false));
}
</script>
