<template>
	<InsightsToggle v-model="period" :options="periods" />
	<USelect v-if="period === 'year'" v-model="year" :items="yearItems" size="sm" class="w-28" :aria-label="$t('insights.period.year')" />
	<template v-if="period === 'range'">
		<UInput v-model="from" type="date" size="sm" :aria-label="$t('insights.period.from')" />
		<span class="text-muted">–</span>
		<UInput v-model="to" type="date" size="sm" :aria-label="$t('insights.period.to')" />
	</template>
</template>
<script setup lang="ts">
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import InsightsToggle from "./InsightsToggle.vue";

/** Period selector of the Insights pages (Feature 085, FR-085-05; Feature 135, FR-135-06). */
const props = defineProps<{ years: number[] }>();
const period = defineModel<App.Enum.InsightsPeriodType>("period", { required: true });
const year = defineModel<number | undefined>("year", { required: true });
const from = defineModel<string>("from", { required: true });
const to = defineModel<string>("to", { required: true });

const periods: { value: App.Enum.InsightsPeriodType; label: string }[] = [
	{ value: "library", label: trans("insights.period.library") },
	{ value: "year", label: trans("insights.period.year") },
	{ value: "range", label: trans("insights.period.range") },
];

const yearItems = computed(() => [...props.years].reverse().map((y) => ({ value: y, label: String(y) })));
</script>
