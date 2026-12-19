<template>
	<UHeader :toggle="false">
		<template #left>
			<OpenLeftMenu />
		</template>
		{{ $t("insights.public.title") }}
	</UHeader>
	<div class="w-full max-w-6xl mx-auto px-4 py-4 flex flex-col gap-4">
		<p class="text-sm text-muted">{{ $t("insights.public.description") }}</p>
		<div v-if="userStore.isLoggedIn" class="flex flex-wrap items-center gap-3">
			<InsightsPeriodControls v-model:period="period" v-model:year="year" v-model:from="from" v-model:to="to" :years="years" />
		</div>
		<template v-if="insights !== undefined && insights.overview.total > 0">
			<InsightsSections :insights="insights" :period="period" :year="year" is-public />
		</template>
		<UCard v-else-if="insights !== undefined" class="text-center text-muted">{{ $t("insights.empty") }}</UCard>
		<UCard v-else-if="failed" class="text-center text-muted">{{ $t("insights.error") }}</UCard>
		<UCard v-else-if="incomplete" class="text-center text-muted">{{ $t("insights.period.incomplete") }}</UCard>
		<div v-else class="flex justify-center py-24" role="status" :aria-label="$t('insights.public.title')">
			<LycheeLoadingIcon class="text-6xl" />
		</div>
	</div>
</template>
<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import InsightsService from "@/services/insights-service";
import { useUserStore } from "@/stores/UserState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useInsightsPeriod } from "@/v8/composables/insights/useInsightsPeriod";
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import InsightsPeriodControls from "@/v8/components/insights/InsightsPeriodControls.vue";
import InsightsSections from "@/v8/components/insights/InsightsSections.vue";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";

/**
 * Public insights (Feature 135): the photos a guest can find, for guests and
 * logged-in users. Guests cannot choose the period (FR-135-06).
 */
const userStore = useUserStore();
const lycheeStore = useLycheeStateStore();
lycheeStore.load();

const { period, year, from, to, years, periodQuery } = useInsightsPeriod();
const insights = ref<App.Http.Resources.Insights.InsightsResource | undefined>(undefined);
const failed = ref(false);
/** A Range without both dates, or reversed: nothing to ask for. */
const incomplete = computed(() => periodQuery() === undefined);

let request = 0;

/** Every change drops the figures shown and any pending answer, an incomplete Range included. */
function load() {
	const params = periodQuery();
	const current = ++request;
	insights.value = undefined;
	failed.value = false;
	if (params === undefined) {
		return;
	}

	InsightsService.getPublic(params)
		.then((response) => {
			if (current !== request) {
				return;
			}
			insights.value = response.data;
			years.value = response.data.years;
		})
		.catch(() => {
			// Leave the loading state; the global axios handler reports the error itself.
			if (current === request) {
				failed.value = true;
			}
		});
}

watch([period, year, from, to], load);

onMounted(() => {
	userStore
		.load()
		.then(() => load())
		.catch(() => {
			failed.value = true;
		});
});
</script>
