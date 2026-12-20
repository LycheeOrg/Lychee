/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import StatisticsIntegrity from "@/v8/components/maintenance/StatisticsIntegrity.vue";
import MaintenanceService from "@/services/maintenance-service";

vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/maintenance-service", () => ({ default: { statisticsIntegrityCheckGet: vi.fn(), statisticsIntegrityCheckDo: vi.fn() } }));

const MaintenanceRow = { template: '<div data-part="card"><slot name="title" /><slot /><slot name="actions" /></div>' };

async function mountWith(missing_albums: number, missing_photos: number) {
	vi.mocked(MaintenanceService.statisticsIntegrityCheckGet).mockResolvedValue({ data: { missing_albums, missing_photos } } as never);
	const wrapper = mount(StatisticsIntegrity, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { MaintenanceRow, LycheeLoadingIcon: true, UButton: { template: "<button><slot /></button>" } },
		},
	});
	await flushPromises();
	return wrapper;
}

describe("v8 StatisticsIntegrity", () => {
	afterEach(() => {
		vi.clearAllMocks();
	});

	it.each([
		[3, 0],
		[0, 5],
		[3, 5],
	])("shows the card when %i albums and %i photos lack statistics", async (albums, photos) => {
		const wrapper = await mountWith(albums, photos);
		expect(wrapper.find("[data-part='card']").exists()).toBe(true);
	});

	it("hides the card when nothing is missing", async () => {
		const wrapper = await mountWith(0, 0);
		expect(wrapper.find("[data-part='card']").exists()).toBe(false);
	});
});
