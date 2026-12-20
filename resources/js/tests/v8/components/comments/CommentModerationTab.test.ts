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
			changeable_seconds: null,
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
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(4), item(3), item(2), item(1)]) as never)
			.mockReturnValueOnce(pageOf([item(4)]) as never);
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

	// The deleted rows shift the pages: the next page asked for would skip as many rows.
	it("starts again from the first page after a delete", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(4), item(3)], 1, 2) as never)
			.mockReturnValueOnce(pageOf([item(3), item(2)], 1, 2) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();

		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();

		expect(CommentService.moderationList).toHaveBeenLastCalledWith(1, undefined);
		expect(wrapper.findAll('[data-part="row"]').map((row) => row.text())).toEqual([expect.stringContaining("c3"), expect.stringContaining("c2")]);
		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(true);
	});

	it("offers no next page on the old offsets while the first page reloads after a delete", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(6), item(5)], 1, 3) as never)
			.mockReturnValueOnce(pageOf([item(4), item(3)], 2, 3) as never)
			.mockReturnValueOnce(new Promise(() => {}) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();
		await wrapper.find('[data-part="load-more"]').trigger("click");
		await flushPromises();

		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();

		expect(CommentService.moderationList).toHaveBeenLastCalledWith(1, undefined);
		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(false);
	});

	it("offers no next page on the old offsets when the first page fails to reload after a delete", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(6), item(5)], 1, 3) as never)
			.mockReturnValueOnce(pageOf([item(4), item(3)], 2, 3) as never)
			.mockRejectedValueOnce(new Error("no"));
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();
		await wrapper.find('[data-part="load-more"]').trigger("click");
		await flushPromises();

		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();

		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(false);
		expect(wrapper.find('[data-part="load-failed"]').exists()).toBe(true);
	});

	it("retries the first page after a failed reload", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(6), item(5)], 1, 3) as never)
			.mockRejectedValueOnce(new Error("no"))
			.mockReturnValueOnce(pageOf([item(5), item(4)], 1, 3) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();
		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();

		await wrapper.find('[data-part="retry"]').trigger("click");
		await flushPromises();

		expect(CommentService.moderationList).toHaveBeenLastCalledWith(1, undefined);
		expect(wrapper.findAll('[data-part="row"]').map((row) => row.text())).toEqual([expect.stringContaining("c5"), expect.stringContaining("c4")]);
		expect(wrapper.find('[data-part="load-failed"]').exists()).toBe(false);
		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(true);
	});

	it("shows the failure and a retry, not the empty state, when the first page fails", async () => {
		vi.mocked(CommentService.moderationList).mockRejectedValueOnce(new Error("no"));
		const wrapper = mountTab();
		await flushPromises();

		expect(wrapper.text()).not.toContain("comments.empty");
		expect(wrapper.find('[data-part="load-failed"]').text()).toContain("comments.load_failed");
		expect(wrapper.find('[data-part="retry"]').exists()).toBe(true);
	});

	it("keeps in the selection only the rows the reload after a delete lists", async () => {
		let reload: (v: unknown) => void = () => {};
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(6), item(5)], 1, 2) as never)
			.mockReturnValueOnce(pageOf([item(4), item(3)], 2, 2) as never)
			.mockReturnValueOnce(new Promise((r) => (reload = r)) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();
		await wrapper.find('[data-part="load-more"]').trigger("click");
		await flushPromises();
		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();

		// Rows 5, 4 and 3 still show while the first page reloads: select 3, which the reload leaves out.
		await wrapper.findAll('[data-part="select"]')[2].trigger("click");
		expect(wrapper.find('[data-part="selected-count"]').text()).toContain("1");
		reload({ data: { items: [item(5), item(4)], current_page: 1, last_page: 2, total: 3 } });
		await flushPromises();

		expect(wrapper.find('[data-part="selected-count"]').text()).toContain("0");
	});

	it("drops a page read before a delete", async () => {
		let late: (v: unknown) => void = () => {};
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(4)], 1, 2) as never)
			.mockReturnValueOnce(new Promise((r) => (late = r)) as never)
			.mockReturnValueOnce(pageOf([item(3)], 1, 1) as never);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountTab();
		await flushPromises();

		await wrapper.find('[data-part="load-more"]').trigger("click");
		await wrapper.findAll('[data-part="select"]')[0].trigger("click");
		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();
		late({ data: { items: [item(4), item(2)], current_page: 2, last_page: 2, total: 2 } });
		await flushPromises();

		expect(wrapper.findAll('[data-part="row"]').map((row) => row.text())).toEqual([expect.stringContaining("c3")]);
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

	it("shows nothing of the unfiltered list when the filtered one fails", async () => {
		vi.mocked(CommentService.moderationList)
			.mockReturnValueOnce(pageOf([item(3), item(2, "a2", "Wedding")], 1, 2) as never)
			.mockRejectedValueOnce(new Error("no"))
			.mockReturnValueOnce(pageOf([item(2, "a2", "Wedding")]) as never);
		const wrapper = mountTab();
		await flushPromises();

		await wrapper.findAll('[data-part="album-filter"]')[1].trigger("click");
		await flushPromises();
		expect(wrapper.findAll('[data-part="row"]')).toHaveLength(0);
		expect(wrapper.find('[data-part="load-more"]').exists()).toBe(false);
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
