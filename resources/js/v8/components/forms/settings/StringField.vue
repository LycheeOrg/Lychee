<template>
	<div class="flex flex-wrap items-center w-full">
		<label
			:for="props.config.key"
			class="w-1/2"
			:class="props.config.require_se ? 'text-primary' : 'text-highlighted'"
			v-html="tDoc(props.config)"
		/>
		<UInput :id="props.config.key" v-model="val" type="text" class="w-1/2" :ui="ui" @update:model-value="update">
			<template v-if="$slots.leading" #leading>
				<slot name="leading" :value="val" />
			</template>
			<template v-if="changed || $slots.trailing" #trailing>
				<UTooltip v-if="changed" :text="$t('settings.all.reset_tooltip')">
					<UIcon :name="iconName" :class="[iconColorClass, 'cursor-pointer']" @click="reset" />
				</UTooltip>
				<slot name="trailing" :set="set" />
			</template>
		</UInput>
		<UAlert v-if="changed && isVersion" class="w-full h-8 mt-0.5" color="error" :description="$t('settings.all.version_warning')" />
		<div v-if="props.config.details" class="w-full text-muted text-sm" v-html="tDetails(props.config)" />
	</div>
</template>
<script setup lang="ts">
import { computed, ref, useSlots, watch } from "vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";

const { tDoc, tDetails } = useTranslation();

const props = defineProps<{
	config: App.Http.Resources.Models.ConfigResource;
}>();

const { startValue } = useSettingsStore();
const val = ref<string>(startValue(props.config));

const changed = computed(() => val.value !== props.config.value);
// A button in the trailing slot needs room for the changed icon beside it.
const slots = useSlots();
const ui = computed(() => (slots.trailing ? { trailing: "pe-1 gap-1", base: changed.value ? "pe-16" : "" } : undefined));
const isVersion = computed(() => props.config.key === "version");
const iconName = computed(() => (isVersion.value ? "lucide:triangle-alert" : "lucide:circle-alert"));
const iconColorClass = computed(() => (isVersion.value ? "text-error" : "text-warning-600"));

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
}>();

function update() {
	emits("filled", props.config.key, val.value);
}

function set(value: string) {
	val.value = value;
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
