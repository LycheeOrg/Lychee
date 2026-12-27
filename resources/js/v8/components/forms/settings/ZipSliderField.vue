<template>
	<!-- Buttons from sm up; below sm, a select like SelectField's takes their place (FR-139-11). -->
	<div class="flex flex-wrap items-center gap-4 justify-between">
		<label :for="props.config.key" class="flex-1 text-highlighted">{{ tDoc(props.config) }}</label>
		<div class="flex gap-4 items-center">
			<ResetField v-if="changed" @click="reset" />
			<UFieldGroup class="hidden sm:flex">
				<UButton
					v-for="option in options"
					:key="option"
					size="sm"
					:color="val === option ? 'primary' : 'neutral'"
					:variant="val === option ? 'solid' : 'outline'"
					@click="
						val = option;
						update();
					"
				>
					{{ option }}
				</UButton>
			</UFieldGroup>
			<USelectMenu
				:id="props.config.key"
				v-model="val"
				class="w-48 shrink-0 border-none sm:hidden"
				:items="options"
				@update:model-value="update"
			/>
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import ResetField from "@/v8/components/forms/settings/ResetField.vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";

const { tDoc } = useTranslation();

const props = defineProps<{
	config: App.Http.Resources.Models.ConfigResource;
}>();

const { startValue } = useSettingsStore();
const val = ref<string>(startValue(props.config));
const options = ref(props.config.type.split("|"));

const changed = computed(() => val.value !== props.config.value);

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
}>();

function update() {
	emits("filled", props.config.key, val.value);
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
