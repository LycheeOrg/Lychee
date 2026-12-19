/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import FaceClusters from "@/v8/views/face-recog/FaceClusters.vue";
import FaceClusterService from "@/services/face-cluster-service";
import InitService from "@/services/init-service";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";

vi.mock("@/services/init-service", () => ({ default: { fetchGlobalRights: vi.fn() } }));
vi.mock("@/services/face-cluster-service", () => ({
	default: { getClusters: vi.fn(() => Promise.resolve({ data: { data: [], current_page: 1, last_page: 1, total: 0 } })) },
}));
vi.mock("@/services/face-detection-service", () => ({ default: {} }));
vi.mock("@/services/people-service", () => ({
	default: { getPeople: vi.fn(() => Promise.resolve({ data: { data: [], last_page: 1 } })) },
}));
vi.mock("@/v8/composables/usePanelShortcuts", () => ({ definePanelShortcuts: vi.fn() }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@nuxt/ui/composables/useToast", () => ({ useToast: () => ({ add: vi.fn(), remove: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

function rightsResponse(can_quick_name_faces: boolean) {
	return { data: { modules: { can_quick_name_faces } } as App.Http.Resources.Rights.GlobalRightsResource };
}

function mountClusters() {
	return shallowMount(FaceClusters, {
		global: { mocks: { $t: (key: string) => key, $tChoice: (key: string) => key, $router: { push: vi.fn() } }, renderStubDefaultSlot: true },
	});
}

describe("v8 FaceClusters", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the loading icon, not an empty result, while the rights are still loading", async () => {
		vi.mocked(InitService.fetchGlobalRights).mockReturnValue(new Promise(() => {}));
		const wrapper = mountClusters();
		await flushPromises();

		expect(wrapper.findComponent(LycheeLoadingIcon).exists()).toBe(true);
		expect(wrapper.text()).not.toContain("people.no_clusters");
		expect(FaceClusterService.getClusters).not.toHaveBeenCalled();
	});

	it("loads the clusters once the rights allow it", async () => {
		vi.mocked(InitService.fetchGlobalRights).mockResolvedValue(rightsResponse(true) as never);
		const wrapper = mountClusters();
		await flushPromises();

		expect(FaceClusterService.getClusters).toHaveBeenCalledWith(1);
		expect(wrapper.findComponent(LycheeLoadingIcon).exists()).toBe(false);
		expect(wrapper.text()).toContain("people.no_clusters");
	});

	it("explains the refusal and loads nothing when the rights refuse it", async () => {
		vi.mocked(InitService.fetchGlobalRights).mockResolvedValue(rightsResponse(false) as never);
		const wrapper = mountClusters();
		await flushPromises();

		expect(FaceClusterService.getClusters).not.toHaveBeenCalled();
		expect(wrapper.text()).toContain("people.quick_naming.forbidden");
		expect(wrapper.text()).not.toContain("people.no_clusters");
	});
});
