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
import Moderation from "@/v7/views/admin/Moderation.vue";

const { confirm_require } = vi.hoisted(() => ({ confirm_require: vi.fn() }));

vi.mock("@/services/moderation-service", () => ({
	default: {
		list: vi.fn(() => Promise.resolve({ data: { photos: [], current_page: 1, last_page: 1, per_page: 30 } })),
		delete: vi.fn(() => Promise.resolve({ data: undefined })),
	},
}));
vi.mock("primevue/useconfirm", () => ({ useConfirm: () => ({ require: confirm_require, close: vi.fn() }) }));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

type ModerationVm = { deleteSingle: (photo_id: string) => void; deleteSelected: () => void; toggleOne: (photo_id: string) => void };
type ConfirmOptions = { message: string; accept: () => void };

function mountModeration() {
	return shallowMount(Moderation, {
		global: { mocks: { $t: (key: string) => key } },
	});
}

describe("v7 Moderation", () => {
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

	it("warns that a deletion removes the photo from all albums, and deletes nothing yet", async () => {
		const wrapper = mountModeration();
		await flushPromises();

		(wrapper.vm as unknown as ModerationVm).deleteSingle("p1");
		await flushPromises();

		expect(confirm_require).toHaveBeenCalledWith(expect.objectContaining({ message: "moderation.delete_confirm" }));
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

		expect(confirm_require).not.toHaveBeenCalled();
		expect(ModerationService.delete).toHaveBeenCalledWith(["p1"]);
	});

	it("deletes the selected photos once the warning is accepted", async () => {
		const wrapper = mountModeration();
		await flushPromises();

		const vm = wrapper.vm as unknown as ModerationVm;
		vm.toggleOne("p1");
		vm.toggleOne("p2");
		vm.deleteSelected();
		(confirm_require.mock.calls[0][0] as ConfirmOptions).accept();
		await flushPromises();

		expect(ModerationService.delete).toHaveBeenCalledWith(["p1", "p2"]);
	});

	it("has no NSFW classifier column, even for a photo flagged for review", async () => {
		vi.mocked(ModerationService.list).mockResolvedValueOnce({
			data: {
				photos: [
					{
						id: "p1",
						title: "Photo 1",
						owner_name: "bob",
						album_id: null,
						album_title: null,
						created_at: "2026-01-01",
						nsfw_status: "review",
						thumb: null,
					},
				],
				current_page: 1,
				last_page: 1,
				per_page: 30,
				total: 1,
			},
		} as unknown as Awaited<ReturnType<typeof ModerationService.list>>);
		// The table sits in the (stubbed) Panel: render stub slots to reach it.
		const wrapper = shallowMount(Moderation, { global: { renderStubDefaultSlot: true, mocks: { $t: (key: string) => key } } });
		await flushPromises();

		expect(wrapper.text()).toContain("moderation.col_title");
		expect(wrapper.text()).not.toContain("moderation.col_nsfw");
		expect(wrapper.html()).not.toContain("moderation.nsfw_review");
	});
});
