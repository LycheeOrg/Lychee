/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { ref, watch } from "vue";
import type { PublicInsightsQuery } from "@/services/insights-service";

/**
 * Period chosen on an Insights page (Feature 085, FR-085-05), shared by the
 * owner page and the public page (Feature 135).
 *
 * Create it before the watcher that loads the page: switching to Year picks
 * the latest year with photos in the same flush, so the page loads once.
 */
export function useInsightsPeriod() {
	const period = ref<App.Enum.InsightsPeriodType>("library");
	const year = ref<number | undefined>(undefined);
	const from = ref("");
	const to = ref("");
	const years = ref<number[]>([]);

	watch(period, (value) => {
		if (value === "year" && year.value === undefined) {
			year.value = years.value[years.value.length - 1] ?? new Date().getFullYear();
		}
	});

	/** The period part of a query; undefined while a Range is incomplete or reversed. */
	function periodQuery(): PublicInsightsQuery | undefined {
		switch (period.value) {
			case "library":
				return { period: "library" };
			case "year":
				return year.value === undefined ? undefined : { period: "year", year: year.value };
			case "range":
				return from.value === "" || to.value === "" || from.value > to.value
					? undefined
					: { period: "range", from: from.value, to: to.value };
		}
	}

	return { period, year, from, to, years, periodQuery };
}
