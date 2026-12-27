<template>
	<div class="flex flex-wrap items-center w-full">
		<!-- Below sm, label and controls take a line each, so the input keeps room next to the reset action. -->
		<label
			:for="props.config.key"
			class="w-full sm:w-1/2"
			:class="props.config.require_se ? 'text-primary' : 'text-highlighted'"
			v-html="tDoc(props.config)"
		/>
		<div class="w-full sm:w-1/2 flex items-center gap-2 justify-end">
			<UBadge :color="isSet ? 'success' : 'neutral'" variant="soft">
				{{ isSet ? $t("settings.password_field.set") : $t("settings.password_field.not_set") }}
			</UBadge>
			<ResetField v-if="changed" @click="reset" />
			<div class="min-w-0 flex-1 sm:flex-initial">
				<InputPassword
					:id="props.config.key"
					v-model="val"
					class="flex-1"
					autocomplete="new-password"
					:has-check="true"
					:placeholder="$t('settings.password_field.placeholder')"
					@update:model-value="update"
				/>
			</div>
			<UButton color="neutral" variant="soft" :disabled="!isSet" @click="clear">
				{{ $t("settings.password_field.clear") }}
			</UButton>
		</div>
		<div v-if="props.config.details" class="w-full text-muted text-sm" v-html="tDetails(props.config)" />
	</div>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";
import InputPassword from "@/v8/components/forms/basic/InputPassword.vue";
import ResetField from "@/v8/components/forms/settings/ResetField.vue";
import { useTranslation } from "@/composables/useTranslation";
import { useSettingsStore } from "@/stores/SettingsState";

const { tDoc, tDetails } = useTranslation();

const props = defineProps<{
	config: App.Http.Resources.Models.ConfigResource;
}>();

// The stored value never reaches the client: the field starts empty, and `is_set` says whether a password exists.
// On the Settings page it starts from a pending edit instead: a new password, or "" for a pending clear (FR-139-10).
const settingsStore = useSettingsStore();
const val = ref<string>(settingsStore.pendingValue(props.config.key) ?? "");
const is_cleared = ref(settingsStore.pendingValue(props.config.key) === "");
const isSet = computed(() => props.config.is_set && !is_cleared.value);
const changed = computed(() => val.value !== "" || is_cleared.value);

const emits = defineEmits<{
	filled: [key: string, value: string];
	reset: [key: string];
}>();

// Emptying the field cancels the change: only the Clear button removes the password.
function update() {
	is_cleared.value = false;
	if (val.value === "") {
		emits("reset", props.config.key);
		return;
	}
	emits("filled", props.config.key, val.value);
}

// Back to the stored password, which the page never knows: no new one, no clear (FR-139-12).
function reset() {
	val.value = "";
	is_cleared.value = false;
	emits("reset", props.config.key);
}

function clear() {
	val.value = "";
	is_cleared.value = true;
	emits("filled", props.config.key, "");
}

// Saved or reloaded settings: back to the pending edit, if any, else to an empty field.
watch(
	() => props.config,
	(newValue) => {
		val.value = settingsStore.pendingValue(newValue.key) ?? "";
		is_cleared.value = settingsStore.pendingValue(newValue.key) === "";
	},
);
</script>
