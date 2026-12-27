<template>
	<div
		v-if="!props.isSaveVisible"
		:class="{
			'flex overflow-hidden transition-all duration-200 ease-out mb-4': true,
			'h-12': !isCollapsed,
			'h-0': isCollapsed,
		}"
	>
		<!-- The results use the full width, so the toolbar drops the spacers that align it with the sidebar (FR-139-09). -->
		<div
			v-if="!props.isSearching"
			:class="{
				'shrink-0 transition-all duration-200 ease-out': true,
				'w-0 ltr:lg:w-3xs rtl:lg:w-3xs': !props.areAllSettingsEnabled,
				'w-0': props.areAllSettingsEnabled,
			}"
		></div>
		<div class="flex w-full gap-4 justify-start">
			<UTooltip :text="$t('settings.all.back_to_settings')">
				<router-link
					:to="{ name: 'settings', params: { tab: '' } }"
					:class="{
						'flex items-center': true,
						hidden: !props.areAllSettingsEnabled,
					}"
				>
					<UButton :icon="isLTR() ? 'lucide:chevrons-left' : 'lucide:chevrons-right'" variant="ghost" color="primary" />
				</router-link>
			</UTooltip>
			<div
				:class="{
					'ltr:ml-6 rtl:mr-6 flex gap-2 items-center w-full': true,
					'opacity-50': !props.hasExperts,
					'opacity-100': props.hasExperts,
				}"
			>
				<USwitch v-model="is_expert_mode" :disabled="!props.hasExperts" :ui="{ label: 'text-muted flex items-center gap-2' }">
					<template #label>{{ $t("settings.all.expert_settings") }}<UIcon name="lucide:graduation-cap" size="1.25em" /></template>
				</USwitch>
			</div>
			<div class="flex items-center justify-end">
				<UTooltip :text="$t('settings.all.old_setting_style')">
					<UButton
						icon="lucide:edit"
						variant="link"
						:color="is_old_style ? 'primary' : 'neutral'"
						class="px-4"
						:aria-label="$t('settings.all.old_setting_style')"
						:aria-pressed="is_old_style"
						@click="is_old_style = !is_old_style"
					/>
				</UTooltip>
			</div>
			<div
				v-if="!props.isSearching"
				:class="{
					'shrink-0 transition-all duration-200 ease-out hidden lg:block': true,
					'w-0': !props.areAllSettingsEnabled,
					'w-0 lg:w-3xs': props.areAllSettingsEnabled,
				}"
			></div>
		</div>
	</div>
	<!-- As high as the toolbar with its margin, so the content below stays in place when one replaces the other. -->
	<div v-else class="sticky z-50 w-full top-0 flex bg-white dark:bg-neutral-800 min-h-12 mb-4">
		<UAlert
			color="warning"
			class="w-full ltr:rounded-r-none rtl:rounded-l-none font-bold border-none py-1 items-center"
			:description="$t('settings.all.change_detected')"
		/>
		<UButton
			color="primary"
			variant="solid"
			class="bg-error-800 disabled:bg-error-800 disabled:opacity-100 text-white font-bold px-8 hover:bg-error-700 rtl:rounded-r-none ltr:rounded-l-none"
			:loading="props.isSaving"
			:disabled="props.isSaving"
			@click="emits('save')"
			>{{ $t("settings.all.save") }}</UButton
		>
	</div>
</template>
<script setup lang="ts">
import SettingsService from "@/services/settings-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useLtRorRtL } from "@/utils/Helpers";
import { useAppToast } from "@/v8/composables/useAppToast";
import { storeToRefs } from "pinia";
import { trans } from "laravel-vue-i18n";
import { onMounted } from "vue";

const props = defineProps<{
	isSaveVisible: boolean;
	hasExperts: boolean;
	isCollapsed: boolean;
	areAllSettingsEnabled: boolean;
	// A write of the Settings page and its reload are running (FR-139-18).
	isSaving?: boolean;
	// The search results are shown, at full width (FR-139-09).
	isSearching?: boolean;
}>();

const { isLTR } = useLtRorRtL();

const lycheeStore = useLycheeStateStore();
const { is_old_style, is_expert_mode } = storeToRefs(lycheeStore);
const toast = useAppToast();

const emits = defineEmits<{
	save: [];
	ready: [];
}>();

function load() {
	SettingsService.init()
		.then((response) => {
			lycheeStore.is_old_style = response.data.default_old_settings;
			lycheeStore.is_expert_mode = response.data.default_expert_settings;
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		})
		.finally(() => {
			emits("ready");
		});
}

onMounted(() => {
	load();
});
</script>
