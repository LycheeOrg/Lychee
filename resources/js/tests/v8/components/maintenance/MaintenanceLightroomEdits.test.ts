/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import MaintenanceLightroomEdits from "@/v8/components/maintenance/MaintenanceLightroomEdits.vue";
import MaintenanceService from "@/services/maintenance-service";

const { toast } = vi.hoisted(() => ({ toast: { add: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => toast }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/maintenance-service", () => ({
	default: { lightroomEditsCheck: vi.fn(), lightroomEditsDo: vi.fn(), lightroomEditsRetry: vi.fn() },
}));

/** Feature 132, FR-132-14 (UI-132-03): the maintenance card's errors. */

const MaintenanceRow = {
	template: '<div><slot name="title" /><slot /><slot name="actions" /></div>',
};

function mountCard() {
	return mount(MaintenanceLightroomEdits, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				MaintenanceRow,
				LycheeLoadingIcon: { template: '<span data-part="loading" />' },
				UButton: { template: "<button @click=\"$emit('click')\"><slot /></button>" },
			},
		},
	});
}

/** A request that failed without reaching the server: no `response`. */
const networkError = Object.assign(new Error("Network Error"), { response: undefined });

describe("MaintenanceLightroomEdits", () => {
	beforeEach(() => {
		toast.add.mockClear();
		vi.mocked(MaintenanceService.lightroomEditsCheck).mockReset();
		vi.mocked(MaintenanceService.lightroomEditsDo).mockReset();
	});

	it("reports a failed check that got no response", async () => {
		vi.mocked(MaintenanceService.lightroomEditsCheck).mockRejectedValue(networkError);

		mountCard();
		await flushPromises();

		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "Network Error" }));
	});

	it("leaves no spinner behind when a refresh after an action fails without response", async () => {
		vi.mocked(MaintenanceService.lightroomEditsCheck).mockResolvedValueOnce({ data: { unchecked: 3, failed: 0 } } as never);
		const wrapper = mountCard();
		await flushPromises();

		vi.mocked(MaintenanceService.lightroomEditsDo).mockRejectedValue(networkError);
		vi.mocked(MaintenanceService.lightroomEditsCheck).mockRejectedValue(networkError);
		await wrapper.get("button").trigger("click");
		await flushPromises();

		expect(wrapper.find("[data-part=loading]").exists()).toBe(false);
		expect(wrapper.text()).toContain("maintenance.lightroom-edits.button");
		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "Network Error" }));
	});
});
