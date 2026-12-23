<template>
	<MaintenanceRow v-if="data !== undefined && data.is_available && (data.unchecked > 0 || data.failed > 0)">
		<template #title>{{ $t("maintenance.c2pa.title") }}</template>
		<template v-if="!loading">
			<span v-if="data.unchecked > 0">{{ sprintf($t("maintenance.c2pa.description"), data.unchecked) }}</span>
			<p class="mt-1 text-sm text-muted">{{ $t("maintenance.c2pa.note") }}</p>
			<p v-if="data.failed > 0" class="mt-1 text-warning-600">{{ sprintf($t("maintenance.c2pa.failed"), data.failed) }}</p>
		</template>
		<LycheeLoadingIcon fast v-if="loading" class="inline-block text-2xl" />
		<template #actions>
			<div v-if="!loading" class="flex gap-2">
				<UButton v-if="data.failed > 0" variant="soft" color="neutral" @click="exec(MaintenanceService.c2paRetry)">
					{{ $t("maintenance.c2pa.retry") }}
				</UButton>
				<UButton v-if="data.unchecked > 0" variant="soft" color="primary" @click="exec(MaintenanceService.c2paDo)">
					{{ $t("maintenance.c2pa.button") }}
				</UButton>
			</div>
		</template>
	</MaintenanceRow>
</template>

<script setup lang="ts">
/**
 * Feature 138, FR-138-16 (UI-138-03): validates the Content Credentials of
 * photos imported before the feature, and again those whose file could not
 * be checked. Hidden while the validator is not available: its buttons
 * would do nothing, and Diagnostics says why.
 */
import { ref } from "vue";
import type { AxiosResponse } from "axios";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import MaintenanceRow from "@/v8/components/maintenance/MaintenanceRow.vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import MaintenanceService from "@/services/maintenance-service";
import { sprintf } from "@/utils/sprintf";
import { trans } from "laravel-vue-i18n";

const data = ref<App.Http.Resources.C2pa.C2paMaintenanceResource | undefined>(undefined);
const loading = ref(false);
const toast = useAppToast();

/** Toasts a failed request; one that got no response (network down) has only its own message. */
function toastError(e: { message?: string; response?: { data?: { message?: string } } }) {
	toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message ?? e.message, life: 3000 });
}

function load() {
	loading.value = true;
	MaintenanceService.c2paCheck()
		.then((response) => (data.value = response.data))
		.catch(toastError)
		.finally(() => (loading.value = false));
}

function exec(run: () => Promise<AxiosResponse>) {
	loading.value = true;
	run()
		.then(() => toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 }))
		.catch(toastError)
		.finally(load);
}

load();
</script>
