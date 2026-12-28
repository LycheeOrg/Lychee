<template>
	<div class="flex flex-wrap items-center w-full">
		<label
			:for="props.config.key"
			class="w-1/2"
			:class="props.config.require_se ? 'text-primary' : 'text-highlighted'"
			v-html="tDoc(props.config)"
		/>
		<div class="flex items-center gap-2 w-1/2">
			<UInput :id="props.config.key" v-model="val" type="text" class="flex-1 min-w-0" @update:model-value="update">
				<template v-if="changed" #trailing>
					<UTooltip :text="$t('settings.all.reset_tooltip')">
						<UIcon name="lucide:circle-alert" class="text-warning-600 cursor-pointer" @click="reset" />
					</UTooltip>
				</template>
			</UInput>
			<SiteImageUpload @uploaded="uploaded" />
			<img v-if="thumbnail" :src="thumbnail" :alt="$t('settings.site_image.preview')" class="size-8 shrink-0 object-contain" />
		</div>
		<div v-if="props.config.details" class="w-full text-muted text-sm" v-html="tDetails(props.config)" />
	</div>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import SiteImageUpload from "@/v8/components/forms/settings/SiteImageUpload.vue";

// A site image key in All settings (Feature 146, FR-146-07): the text input of StringField plus an upload and a thumbnail.
const { tDoc, tDetails } = useTranslation();

const props = defineProps<{
	config: App.Http.Resources.Models.ConfigResource;
}>();

const { startValue } = useSettingsStore();
const siteImages = useSiteImagesStore();
const val = ref<string>(startValue(props.config));

const changed = computed(() => val.value !== props.config.value);
// An uploaded file, the saved image, or the value itself when it is a URL; a photo ID shows none.
const thumbnail = computed(
	() =>
		siteImages.urls[val.value] ??
		(val.value === props.config.value ? props.config.preview_url : null) ??
		(/^https?:\/\//.test(val.value) ? val.value : null),
);

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
}>();

function update() {
	emits("filled", props.config.key, val.value);
}

function uploaded(image: App.Http.Resources.Models.SiteImageResource) {
	val.value = image.value;
	update();
}

function reset() {
	emits("reset", props.config.key);
	val.value = props.config.value;
}

// We watch props in case of updates.
watch(
	() => props.config,
	(newValue, _oldValue) => (val.value = startValue(newValue)),
);
</script>
