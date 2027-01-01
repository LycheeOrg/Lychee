<template>
	<div class="flex flex-wrap items-center w-full">
		<label
			:for="props.config.key"
			class="w-1/2"
			:class="props.config.require_se ? 'text-primary' : 'text-highlighted'"
			v-html="tDoc(props.config)"
		/>
		<UInput
			:id="props.config.key"
			v-model="val"
			type="text"
			class="w-1/2"
			:ui="{ trailing: 'pe-1 gap-1', base: changed ? 'pe-16' : '' }"
			@update:model-value="update"
		>
			<template #leading>
				<img v-if="preview" :src="preview" :alt="$t('settings.site_image.preview')" class="size-5 rounded-sm object-contain bg-neutral-400" />
				<UIcon v-else name="lucide:image" class="size-5 text-dimmed" />
			</template>
			<template #trailing>
				<ResetField v-if="changed" class="mt-0" @click="reset" />
				<SiteImageUpload @uploaded="uploaded" />
			</template>
		</UInput>
		<div v-if="props.config.details" class="w-full text-muted text-sm" v-html="tDetails(props.config)" />
	</div>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";
import ResetField from "@/v8/components/forms/settings/ResetField.vue";
import SiteImageUpload from "@/v8/components/forms/settings/SiteImageUpload.vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";
import { useSiteImagesStore } from "@/stores/SiteImagesState";

const { tDoc, tDetails } = useTranslation();

const props = defineProps<{
	config: App.Http.Resources.Models.ConfigResource;
}>();

const { startValue } = useSettingsStore();
const siteImages = useSiteImagesStore();
const val = ref<string>(startValue(props.config));

const changed = computed(() => val.value !== props.config.value);
const preview = computed(() => siteImages.preview(val.value, props.config) ?? undefined);

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
	uploaded: [key: string];
}>();

function update() {
	emits("filled", props.config.key, val.value);
}

function uploaded(image: App.Http.Resources.Models.SiteImageResource) {
	val.value = image.value;
	update();
	emits("uploaded", props.config.key);
}

function reset() {
	emits("reset", props.config.key);
	val.value = props.config.value;
}

// We watch props in case of updates.
watch(
	() => props.config,
	(newValue) => (val.value = startValue(newValue)),
);
</script>
