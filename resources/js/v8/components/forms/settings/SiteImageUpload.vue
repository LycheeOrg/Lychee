<template>
	<UFileUpload v-slot="{ open }" :model-value="null" accept="image/png,image/jpeg,image/webp" :preview="false" reset @update:model-value="upload">
		<UButton
			icon="lucide:upload"
			color="neutral"
			variant="ghost"
			:label="props.label"
			:aria-label="$t('settings.site_image.upload')"
			@click="open()"
		/>
	</UFileUpload>
</template>
<script setup lang="ts">
import { trans } from "laravel-vue-i18n";
import SiteImageService from "@/v8/services/site-image-service";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import { useAppToast } from "@/v8/composables/useAppToast";

// The upload button of a site image input (Feature 146, FR-146-07 … FR-146-09): the server decides what it accepts.
const props = defineProps<{
	label?: string;
}>();

const emits = defineEmits<{
	uploaded: [image: App.Http.Resources.Models.SiteImageResource];
}>();

const toast = useAppToast();
const siteImages = useSiteImagesStore();

// Nuxt UI types the picked file loosely without a typed v-model; it is a File, or null when cleared.
function upload(file: unknown) {
	if (!(file instanceof File)) {
		return;
	}
	SiteImageService.upload(file)
		.then((response) => {
			siteImages.urls[response.data.value] = response.data.url;
			emits("uploaded", response.data);
		})
		.catch(() => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans("settings.site_image.upload_failed"), life: 3000 });
		});
}
</script>
