/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import InsightsService from "@/services/insights-service";
import PublicInsights from "@/v8/views/PublicInsights.vue";
import InsightsPeriodControls from "@/v8/components/insights/InsightsPeriodControls.vue";
import InsightsSections from "@/v8/components/insights/InsightsSections.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";

vi.mock("@/services/insights-service", () => ({
	default: {
		get: vi.fn(),
		getPublic: vi.fn(() => Promise.resolve({ data: insights(4) })),
	},
}));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

function insights(total: number): App.Http.Resources.Insights.InsightsResource {
	return { years: [2024, 2025], overview: { total }, storage: null } as unknown as App.Http.Resources.Insights.InsightsResource;
}

function mountPage() {
	return shallowMount(PublicInsights, {
		global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true },
	});
}

function mountAs(user_id: number | null) {
	setActivePinia(createPinia());
	const lycheeStore = useLycheeStateStore();
	lycheeStore.load = vi.fn(() => Promise.resolve());
	useUserStore().user = { id: user_id } as unknown as App.Http.Resources.Models.UserResource;

	return mountPage();
}

describe("v8 PublicInsights (Feature 135, S-135-12)", () => {
	beforeEach(() => {
		vi.mocked(InsightsService.getPublic).mockClear();
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows guests the Library period with no period controls", async () => {
		const wrapper = mountAs(null);
		await flushPromises();

		expect(InsightsService.getPublic).toHaveBeenCalledTimes(1);
		expect(InsightsService.getPublic).toHaveBeenCalledWith({ period: "library" });
		expect(wrapper.findComponent(InsightsPeriodControls).exists()).toBe(false);
		const sections = wrapper.findComponent(InsightsSections);
		expect(sections.exists()).toBe(true);
		expect(sections.props("isPublic")).toBe(true);
	});

	it("lets logged-in users choose the period", async () => {
		const wrapper = mountAs(1);
		await flushPromises();

		const controls = wrapper.findComponent(InsightsPeriodControls);
		expect(controls.exists()).toBe(true);
		expect(controls.props("years")).toEqual([2024, 2025]);

		controls.vm.$emit("update:period", "year");
		await flushPromises();
		expect(InsightsService.getPublic).toHaveBeenLastCalledWith({ period: "year", year: 2025 });
	});

	it("shows the empty message when the public gallery has no photo", async () => {
		vi.mocked(InsightsService.getPublic).mockResolvedValueOnce({ data: insights(0) } as never);
		const wrapper = mountAs(null);
		await flushPromises();

		expect(wrapper.findComponent(InsightsSections).exists()).toBe(false);
		expect(wrapper.text()).toContain("insights.empty");
	});

	it("hides the previous figures while a range is incomplete", async () => {
		const wrapper = mountAs(1);
		await flushPromises();

		wrapper.findComponent(InsightsPeriodControls).vm.$emit("update:period", "range");
		await flushPromises();

		expect(InsightsService.getPublic).toHaveBeenCalledTimes(1);
		expect(wrapper.findComponent(InsightsSections).exists()).toBe(false);
		expect(wrapper.text()).toContain("insights.period.incomplete");
	});

	it("drops a pending response once the range is incomplete", async () => {
		let resolve: (value: { data: App.Http.Resources.Insights.InsightsResource }) => void = () => {};
		vi.mocked(InsightsService.getPublic).mockReturnValueOnce(new Promise((r) => (resolve = r)) as never);
		const wrapper = mountAs(1);
		await flushPromises();

		wrapper.findComponent(InsightsPeriodControls).vm.$emit("update:period", "range");
		await flushPromises();
		resolve({ data: insights(4) });
		await flushPromises();

		expect(wrapper.findComponent(InsightsSections).exists()).toBe(false);
		expect(wrapper.text()).toContain("insights.period.incomplete");
	});

	it("shows the error when the user cannot be loaded", async () => {
		setActivePinia(createPinia());
		useLycheeStateStore().load = vi.fn(() => Promise.resolve());
		useUserStore().load = vi.fn(() => Promise.reject(new Error("offline")));
		const wrapper = mountPage();
		await flushPromises();

		expect(InsightsService.getPublic).not.toHaveBeenCalled();
		expect(wrapper.text()).toContain("insights.error");
	});
});
