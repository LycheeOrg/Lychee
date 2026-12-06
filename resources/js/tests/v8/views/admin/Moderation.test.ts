/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import ModerationService from "@/services/moderation-service";
import Moderation from "@/v8/views/admin/Moderation.vue";

const { confirm } = vi.hoisted(() => ({ confirm: vi.fn() }));

vi.mock("@/services/moderation-service", () => ({
	default: {
		list: vi.fn(() => Promise.resolve({ data: { photos: [], current_page: 1, last_page: 1, per_page: 30 } })),
		delete: vi.fn(() => Promise.resolve({ data: undefined })),
	},
}));
vi.mock("@/v8/composables/useConfirmDialog", () => ({ useConfirmDialog: () => ({ confirm }) }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

type ModerationVm = { deleteSingle: (photo_id: string) => void; deleteSelected: () => void; toggleOne: (photo_id: string) => void };

function mountModeration() {
	return shallowMount(Moderation, {
		global: { mocks: { $t: (key: string) => key } },
	});
}

describe("v8 Moderation", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalThis.IntersectionObserver = class {
			observe() {}
			unobserve() {}
			disconnect() {}
		} as unknown as typeof IntersectionObserver;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("warns that a deletion removes the photo from all albums", async () => {
		confirm.mockResolvedValue(false);
		const wrapper = mountModeration();
		await flushPromises();

		(wrapper.vm as unknown as ModerationVm).deleteSingle("p1");
		await flushPromises();

		expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ message: "moderation.delete_confirm", severity: "danger" }));
	});

	it("deletes nothing when the warning is dismissed", async () => {
		confirm.mockResolvedValue(false);
		const wrapper = mountModeration();
		await flushPromises();

		(wrapper.vm as unknown as ModerationVm).deleteSingle("p1");
		await flushPromises();

		expect(ModerationService.delete).not.toHaveBeenCalled();
	});

	it("deletes at once, without the warning, when the admin turned it off", async () => {
		vi.mocked(ModerationService.list).mockResolvedValueOnce({
			data: { photos: [], current_page: 1, last_page: 1, per_page: 30, total: 0, is_delete_confirmation_skipped: true },
		} as unknown as Awaited<ReturnType<typeof ModerationService.list>>);
		const wrapper = mountModeration();
		await flushPromises();

		(wrapper.vm as unknown as ModerationVm).deleteSingle("p1");
		await flushPromises();

		expect(confirm).not.toHaveBeenCalled();
		expect(ModerationService.delete).toHaveBeenCalledWith(["p1"]);
	});

	it("deletes the selected photos once the warning is accepted", async () => {
		confirm.mockResolvedValue(true);
		const wrapper = mountModeration();
		await flushPromises();

		const vm = wrapper.vm as unknown as ModerationVm;
		vm.toggleOne("p1");
		vm.toggleOne("p2");
		vm.deleteSelected();
		await flushPromises();

		expect(confirm).toHaveBeenCalledOnce();
		expect(ModerationService.delete).toHaveBeenCalledWith(["p1", "p2"]);
	});
});
