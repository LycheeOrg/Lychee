<template>
	<MaintenanceRow v-if="data !== undefined && data > 0">
		<template #title>{{ $t("maintenance.lightroom-edits.title") }}</template>
		<template v-if="!loading">
			<span>{{ description }}</span>
			<p class="mt-1 text-sm text-muted">{{ $t("maintenance.lightroom-edits.note") }}</p>
		</template>
		<LycheeLoadingIcon fast v-if="loading" class="inline-block text-2xl" />
		<template #actions>
			<UButton variant="soft" v-if="data > 0 && !loading" color="primary" @click="exec">
				{{ $t("maintenance.lightroom-edits.button") }}
			</UButton>
		</template>
	</MaintenanceRow>
</template>

<script setup lang="ts">
/**
 * Feature 131, FR-131-14 (UI-131-03): reads the XMP data of photos imported
 * before the feature. Every edition.
 */
import { computed, ref } from "vue";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import MaintenanceRow from "@/v8/components/maintenance/MaintenanceRow.vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import MaintenanceService from "@/services/maintenance-service";
import { sprintf } from "@/utils/sprintf";
import { trans } from "laravel-vue-i18n";

const data = ref<number | undefined>(undefined);
const loading = ref(false);
const toast = useAppToast();

const description = computed(() => sprintf(trans("maintenance.lightroom-edits.description"), data.value));

function load() {
	loading.value = true;
	MaintenanceService.lightroomEditsCheck()
		.then((response) => {
			data.value = response.data;
			loading.value = false;
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response.data.message, life: 3000 });
			loading.value = false;
		});
}

function exec() {
	loading.value = true;
	MaintenanceService.lightroomEditsDo()
		.then(() => {
			toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 });
			loading.value = false;
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response.data.message, life: 3000 });
			loading.value = false;
		})
		.finally(load);
}

load();
</script>
