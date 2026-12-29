<template>
	<div>
		<!-- Buttons from sm up; below sm, a select like SelectField's takes their place (FR-139-11). -->
		<div class="flex flex-wrap items-center justify-between gap-4">
			<label
				:for="props.config.key"
				class="flex-1"
				:class="{
					'text-primary': props.config.require_se,
					'text-highlighted': !props.config.require_se,
				}"
				v-html="props.label ?? tDoc(props.config)"
			/>
			<div class="items-center flex gap-2">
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
		<div
			v-if="props.config.details || details !== undefined"
			class="text-muted text-sm hidden sm:block"
			v-html="props.details ?? tDetails(props.config)"
		/>
	</div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import ResetField from "./ResetField.vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";

const { tDoc, tDetails } = useTranslation();

const props = defineProps<{
	label?: string;
	config: App.Http.Resources.Models.ConfigResource;
	details?: string;
}>();

const { startValue, pendingValue } = useSettingsStore();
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

// An edit made by another field, such as a background upload switching its source (FR-146-07).
watch(
	() => pendingValue(props.config.key),
	(value) => {
		if (value !== undefined) {
			val.value = value;
		}
	},
);
</script>
