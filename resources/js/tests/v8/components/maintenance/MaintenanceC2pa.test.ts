/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import MaintenanceC2pa from "@/v8/components/maintenance/MaintenanceC2pa.vue";
import MaintenanceService from "@/services/maintenance-service";

const { toast } = vi.hoisted(() => ({ toast: { add: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => toast }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/maintenance-service", () => ({
	default: { c2paCheck: vi.fn(), c2paDo: vi.fn(), c2paRetry: vi.fn() },
}));

/** Feature 138, FR-138-16 (UI-138-03): the maintenance card of the Content Credentials backfill. */

const MaintenanceRow = {
	template: '<div data-part="card"><slot name="title" /><slot /><slot name="actions" /></div>',
};

function mountCard() {
	return mount(MaintenanceC2pa, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				MaintenanceRow,
				LycheeLoadingIcon: { template: '<span data-part="loading" />' },
				UButton: { emits: ["click"], template: "<button @click=\"$emit('click')\"><slot /></button>" },
			},
		},
	});
}

function counts(unchecked: number, failed: number, isAvailable: boolean = true) {
	return { data: { unchecked, failed, is_available: isAvailable } } as never;
}

/** A request that failed without reaching the server: no `response`. */
const networkError = Object.assign(new Error("Network Error"), { response: undefined });

describe("MaintenanceC2pa", () => {
	beforeEach(() => {
		toast.add.mockClear();
		vi.mocked(MaintenanceService.c2paCheck).mockReset();
		vi.mocked(MaintenanceService.c2paDo).mockReset();
		vi.mocked(MaintenanceService.c2paRetry).mockReset();
	});

	it("shows both counts and both buttons", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValue(counts(1204, 3));

		const wrapper = mountCard();
		await flushPromises();

		expect(wrapper.text()).toContain("maintenance.c2pa.title");
		expect(wrapper.text()).toContain("maintenance.c2pa.description");
		expect(wrapper.text()).toContain("maintenance.c2pa.failed");
		expect(wrapper.findAll("button").map((button) => button.text())).toEqual(["maintenance.c2pa.retry", "maintenance.c2pa.button"]);
	});

	it("is hidden when there is nothing to check", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValue(counts(0, 0));

		const wrapper = mountCard();
		await flushPromises();

		expect(wrapper.find("[data-part=card]").exists()).toBe(false);
	});

	it("is hidden when the validator is not available", async () => {
		// Its buttons would do nothing: Diagnostics says why.
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValue(counts(1204, 3, false));

		const wrapper = mountCard();
		await flushPromises();

		expect(wrapper.find("[data-part=card]").exists()).toBe(false);
	});

	it("offers only the retry when every photo was tried", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValue(counts(0, 2));

		const wrapper = mountCard();
		await flushPromises();

		expect(wrapper.findAll("button").map((button) => button.text())).toEqual(["maintenance.c2pa.retry"]);
	});

	it("runs a batch, confirms and counts again", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValueOnce(counts(5, 0)).mockResolvedValueOnce(counts(0, 0));
		vi.mocked(MaintenanceService.c2paDo).mockResolvedValue({} as never);
		const wrapper = mountCard();
		await flushPromises();

		await wrapper.get("button").trigger("click");
		await flushPromises();

		expect(MaintenanceService.c2paDo).toHaveBeenCalledTimes(1);
		expect(MaintenanceService.c2paCheck).toHaveBeenCalledTimes(2);
		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "success" }));
		expect(wrapper.find("[data-part=card]").exists()).toBe(false);
	});

	it("retries the failed photos", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValue(counts(0, 2));
		vi.mocked(MaintenanceService.c2paRetry).mockResolvedValue({} as never);
		const wrapper = mountCard();
		await flushPromises();

		await wrapper.get("button").trigger("click");
		await flushPromises();

		expect(MaintenanceService.c2paRetry).toHaveBeenCalledTimes(1);
		expect(MaintenanceService.c2paDo).not.toHaveBeenCalled();
	});

	it("reports a failed check that got no response", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockRejectedValue(networkError);

		mountCard();
		await flushPromises();

		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "Network Error" }));
	});

	it("leaves no spinner behind when a refresh after an action fails without response", async () => {
		vi.mocked(MaintenanceService.c2paCheck).mockResolvedValueOnce(counts(3, 0));
		const wrapper = mountCard();
		await flushPromises();

		vi.mocked(MaintenanceService.c2paDo).mockRejectedValue(networkError);
		vi.mocked(MaintenanceService.c2paCheck).mockRejectedValue(networkError);
		await wrapper.get("button").trigger("click");
		await flushPromises();

		expect(wrapper.find("[data-part=loading]").exists()).toBe(false);
		expect(wrapper.text()).toContain("maintenance.c2pa.button");
	});
});
