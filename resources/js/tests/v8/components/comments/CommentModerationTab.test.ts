/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import CommentModerationTab from "@/v8/components/comments/CommentModerationTab.vue";
import CommentService from "@/services/comment-service";

vi.mock("@/services/comment-service", () => ({
	default: { list: vi.fn(), store: vi.fn(), update: vi.fn(), delete: vi.fn(), moderationList: vi.fn() },
}));
const { confirmed } = vi.hoisted(() => ({ confirmed: { value: true } }));
vi.mock("@/v8/composables/useConfirmDialog", () => ({
	useConfirmDialog: () => ({ confirm: vi.fn(() => Promise.resolve(confirmed.value)) }),
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

function item(id: number, album_id = "a1", album_title = "Summer"): App.Http.Resources.Comment.CommentModerationItemResource {
	return {
		album_title,
		comment: {
			id,
			album_id,
			photo_id: null,
			author_name: "Alice",
			is_guest: false,
			is_own: false,
			content: "c" + id,
			created_at: "2026-12-15T10:00:00+00:00",
			edited_at: null,
			can_edit: false,
			can_delete: true,
		},
	};
}

function pageOf(items: App.Http.Resources.Comment.CommentModerationItemResource[], current_page = 1, last_page = 1) {
	return Promise.resolve({ data: { items, current_page, last_page, total: items.length } });
}

const stubs = {
	UButton: { template: '<button type="button" @click="$emit(\'click\', $event)"><slot /></button>', emits: ["click"] },
	UIcon: true,
	Thumb: true,
	LycheeLoadingIcon: true,
};

function mountTab() {
	return mount(CommentModerationTab, { global: { mocks: { $t: (key: string) => key }, stubs } });
}

/** Feature 133, FR-133-12, UI-133-08: the Moderation page's "Comments" tab. */
describe("CommentModerationTab", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(CommentService.moderationList).mockReset();
		vi.mocked(CommentService.delete).mockReset();
		confirmed.value = true;
	});

	it("lists every comment with its album, newest first as served", async () => {
		vi.mocked(CommentService.moderationList).mockReturnValue(pageOf([item(3), item(2, "a2", "Wedding")]) as never);
		const wrapper = mountTab();
		await flushPromises();

		expect(CommentService.moderationList).toHaveBeenCalledWith(1, undefined);
		const rows = wrapper.findAll('[data-part="row"]');
		expect(rows).toHaveLength(2);
		expect(rows[1].text()).toContain("Wedding");
	});

	it("selects a range with Shift and deletes it after confirmation", async () => {
		vi.mocked(CommentService.moderationList).mockReturnValue(pageOf([item(4), item(3), item(2), item(1)]) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();

		const boxes = wrapper.findAll('[data-part="select"]');
		await boxes[1].trigger("click");
		await boxes[3].trigger("click", { shiftKey: true });
		expect(wrapper.find('[data-part="selected-count"]').text()).toContain("3");

		confirmed.value = false;
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).not.toHaveBeenCalled();

		confirmed.value = true;
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).toHaveBeenCalledWith([3, 2, 1]);
		expect(wrapper.findAll('[data-part="row"]')).toHaveLength(1);
		expect(wrapper.find('[data-part="selected-count"]').text()).toContain("0");
	});

	it("filters by the album of a row, and clears the filter", async () => {
		vi.mocked(CommentService.moderationList).mockReturnValue(pageOf([item(3), item(2, "a2", "Wedding")]) as never);
		const wrapper = mountTab();
		await flushPromises();

		await wrapper.findAll('[data-part="album-filter"]')[1].trigger("click");
		await flushPromises();
		expect(CommentService.moderationList).toHaveBeenLastCalledWith(1, "a2");
		expect(wrapper.find('[data-part="album-chip"]').text()).toContain("Wedding");

		await wrapper.find('[data-part="album-chip"] button').trigger("click");
		await flushPromises();
		expect(CommentService.moderationList).toHaveBeenLastCalledWith(1, undefined);
	});

	it("loads the next page below", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(3)], 1, 2) as never)
			.mockReturnValueOnce(pageOf([item(1)], 2, 2) as never);
		const wrapper = mountTab();
		await flushPromises();

		await wrapper.find('[data-part="load-more"]').trigger("click");
		await flushPromises();
		expect(CommentService.moderationList).toHaveBeenLastCalledWith(2, undefined);
		expect(wrapper.findAll('[data-part="row"]')).toHaveLength(2);
		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(false);
	});
});
