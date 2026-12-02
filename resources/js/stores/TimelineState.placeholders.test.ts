/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { flushPromises } from "@vue/test-utils";

type PhotoPlaceholderResource = App.Http.Resources.V3.PhotoPlaceholderResource;
type Scope = { bucketIds?: string[]; offset?: number; limit?: number };

const BUCKETS: App.Http.Resources.V3.PhotoBucketResource = {
	bucket_ids: ["2024", "2023", "2022"],
	counts: [600, 600, 600],
	labels: ["2024", "2023", "2022"],
	bucketable: true,
};

const pending: { scope: Scope; resolve: (r: PhotoPlaceholderResource) => void }[] = [];
const getPlaceholders = vi.fn(
	(_source: string, scope: Scope) =>
		new Promise<{ data: PhotoPlaceholderResource }>((resolve) => {
			pending.push({ scope, resolve: (data) => resolve({ data }) });
		}),
);

vi.mock("@/services/photo-children-v3-service", () => ({
	default: {
		getBuckets: () => Promise.resolve({ data: BUCKETS }),
		getRatios: () => new Promise(() => undefined),
		getPlaceholders: (source: string, scope: Scope) => getPlaceholders(source, scope),
	},
}));

import { useTimelineStore } from "@/stores/TimelineState";
import { useLycheeStateStore } from "@/stores/LycheeState";

function enable(on: boolean = true) {
	const lychee = useLycheeStateStore();
	lychee.is_init = true;
	lychee.is_low_quality_image_placeholder_enabled = on;
}

const askedBuckets = () => pending.map((p) => p.scope.bucketIds?.join(","));

beforeEach(() => {
	setActivePinia(createPinia());
	pending.length = 0;
	getPlaceholders.mockClear();
	enable();
});

describe("TimelineState: placeholder walk (FR-124-07, S-124-18)", () => {
	it("starts at the requested date's bucket as soon as the buckets answer", async () => {
		void useTimelineStore().loadV3("2023");
		await flushPromises();

		expect(getPlaceholders).toHaveBeenCalledOnce();
		expect(getPlaceholders.mock.calls[0][0]).toBe("timeline");
		expect(askedBuckets()).toEqual(["2023"]);
	});

	it("then walks the whole library outward, one request at a time", async () => {
		void useTimelineStore().loadV3("2023");
		await flushPromises();

		for (let i = 0; i < 2; i++) {
			pending[i].resolve({ ids: [], placeholders: [] });
			await flushPromises();
		}
		expect(askedBuckets()).toEqual(["2023", "2022", "2024"]);
	});

	it("starts from the top without a date", async () => {
		void useTimelineStore().loadV3();
		await flushPromises();
		expect(askedBuckets()).toEqual(["2024"]);
	});

	it("sends nothing when the setting is off (S-124-17)", async () => {
		enable(false);
		void useTimelineStore().loadV3("2023");
		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});
});
