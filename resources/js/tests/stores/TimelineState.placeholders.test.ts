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
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";

function enable(on: boolean = true) {
	const lychee = useLycheeStateStore();
	lychee.is_init = true;
	lychee.is_low_quality_image_placeholder_enabled = on;
}

const offsets = () => pending.map((p) => p.scope.offset);

beforeEach(() => {
	setActivePinia(createPinia());
	pending.length = 0;
	getPlaceholders.mockClear();
	enable();
});

describe("TimelineState: placeholder walk (FR-124-07, S-124-18)", () => {
	it("starts at the top of the library as soon as the buckets answer", async () => {
		void useTimelineStore().loadV3("2023");
		await flushPromises();

		expect(getPlaceholders).toHaveBeenCalledOnce();
		expect(getPlaceholders.mock.calls[0][0]).toBe("timeline");
		expect(offsets()).toEqual([0]);
	});

	it("then walks the whole library, one request at a time", async () => {
		void useTimelineStore().loadV3("2023");
		await flushPromises();

		pending[0].resolve({ ids: [], placeholders: [] });
		await flushPromises();
		expect(offsets()).toEqual([0, 1000]);
	});

	it("walks from the top with or without a date (no viewport ordering)", async () => {
		void useTimelineStore().loadV3();
		await flushPromises();
		expect(offsets()).toEqual([0]);
	});

	it("starts no walk when the timeline view left before its buckets answered (S-124-23)", async () => {
		void useTimelineStore().loadV3("2023");
		// Timeline.vue's unmount, while `ensureBucketsV3()` is still pending.
		useTilePlaceholdersStore().stop("timeline");

		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});

	it("sends nothing when the setting is off (S-124-17)", async () => {
		enable(false);
		void useTimelineStore().loadV3("2023");
		await flushPromises();
		expect(getPlaceholders).not.toHaveBeenCalled();
	});
});
