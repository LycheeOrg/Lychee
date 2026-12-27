<template>
	<div class="flex flex-col gap-4">
		<!-- A row stays mounted once mounted, so a field keeps its edit on screen while the query changes (FR-139-07). -->
		<template v-for="category in props.configs" :key="category.cat">
			<Fieldset
				v-if="category.configs.some((c) => mountedKeys.has(c.key))"
				v-show="shownCategories.has(category.cat)"
				:legend="tCatName({ key: category.cat, name: category.name })"
				legend-class="text-primary-700 dark:text-primary"
			>
				<ConfigGroup
					v-model:hovered-required-keys="hoveredRequiredKeys"
					:configs="category.configs.filter((c) => mountedKeys.has(c.key))"
					:all-configs="allConfigs"
					:modified="props.modified"
					:visible-keys="visibleKeys"
					:dim-experts="true"
					@filled="filled"
					@reset="reset"
				/>
			</Fieldset>
		</template>
		<UEmpty v-if="props.matches.length === 0" icon="lucide:search-x" :title="$t('settings.search.no_results')" class="w-full mt-6" />
	</div>
</template>
<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from "vue";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import Fieldset from "@/v8/components/forms/basic/Fieldset.vue";
import { useTranslation } from "@/composables/useTranslation";

const props = defineProps<{
	configs: App.Http.Resources.Models.ConfigCategoryResource[];
	// The shown matching settings per category, from `filterConfigCategories` (FR-139-02, FR-139-04).
	matches: App.Http.Resources.Models.ConfigCategoryResource[];
	modified: App.Http.Resources.Editable.EditableConfigResource[];
}>();

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
}>();

const { tCatName } = useTranslation();

const allConfigs = computed(() => props.configs.flatMap((c) => c.configs));
const shownCategories = computed(() => new Set(props.matches.map((c) => c.cat)));
const visibleKeys = computed(() => new Set(props.matches.flatMap((c) => c.configs.map((config) => config.key))));

// One hover state for every group: a required setting may sit in another category (FR-139-03).
const hoveredRequiredKeys = ref<string[]>([]);

// Mounting every field at once blocked the first keystroke for about a second (NFR-139-02): the rows mount in
// chunks of 40, one chunk a frame, the shown ones first.
const ROWS_PER_FRAME = 40;
const mountedKeys = reactive(new Set<string>());
let frame = 0;
let timer = 0;

function mountChunk() {
	// A stable sort: the shown rows first, both parts in loaded order.
	const pending = allConfigs.value
		.filter((c) => !mountedKeys.has(c.key))
		.sort((a, b) => Number(visibleKeys.value.has(b.key)) - Number(visibleKeys.value.has(a.key)));
	pending.slice(0, ROWS_PER_FRAME).forEach((c) => mountedKeys.add(c.key));
	if (pending.length > ROWS_PER_FRAME) {
		// Right after the next paint, so the first chunk shows with the keystroke and each chunk gets a frame.
		frame = requestAnimationFrame(() => (timer = window.setTimeout(mountChunk)));
	}
}

function stop() {
	cancelAnimationFrame(frame);
	clearTimeout(timer);
}

mountChunk();
// A reload can bring new keys (saving `enable_se_preview` adds the SE settings): the chain starts again, still one.
watch(allConfigs, () => {
	stop();
	mountChunk();
});
onBeforeUnmount(stop);

function filled(key: string, value: string) {
	emits("filled", key, value);
}

function reset(configKey: string) {
	emits("reset", configKey);
}
</script>
