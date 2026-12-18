/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import CommentPanel from "@/v8/components/comments/CommentPanel.vue";
import CommentService from "@/services/comment-service";
import { useUserStore } from "@/stores/UserState";

vi.mock("@/services/comment-service", () => ({
	default: { list: vi.fn(), store: vi.fn(), update: vi.fn(), delete: vi.fn(), moderationList: vi.fn() },
}));
/** The answer to the next confirmation; a pending promise keeps the dialog open. */
const { confirmed } = vi.hoisted(() => ({ confirmed: { value: true as boolean | Promise<boolean> } }));
vi.mock("@/v8/composables/useConfirmDialog", () => ({
	useConfirmDialog: () => ({ confirm: vi.fn(() => Promise.resolve(confirmed.value)) }),
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

function comment(id: number, extra: Partial<App.Http.Resources.Comment.CommentResource> = {}): App.Http.Resources.Comment.CommentResource {
	return {
		id,
		album_id: "album",
		photo_id: null,
		author_name: "Alice",
		is_guest: false,
		is_own: false,
		content: "c" + id,
		created_at: "2026-12-15T10:00:00+00:00",
		edited_at: null,
		can_edit: false,
		can_delete: false,
		changeable_seconds: null,
		...extra,
	};
}

function listReturns(comments: App.Http.Resources.Comment.CommentResource[], next_cursor: number | null = null): void {
	vi.mocked(CommentService.list).mockReturnValue(Promise.resolve({ data: { comments, next_cursor } }) as never);
}

const switchStub = {
	props: ["modelValue", "label"],
	emits: ["update:modelValue"],
	template:
		'<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />{{ label }}</label>',
};

/** Nuxt UI's chat list scrolls with `scrollTo`, which jsdom lacks: a list that records the scrolls. */
const scrollToBottom = vi.fn();
const chatMessages = { template: '<div role="log"><slot /></div>', methods: { scrollToBottom } };

const stubs = {
	UChatMessages: chatMessages,
	ChatMessages: chatMessages,
	UButton: { template: '<button type="button" @click="$emit(\'click\', $event)"><slot /></button>', emits: ["click"] },
	UTextarea: {
		props: ["modelValue"],
		emits: ["update:modelValue"],
		template: '<textarea :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	UInput: {
		props: ["modelValue"],
		emits: ["update:modelValue"],
		template: '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	USwitch: switchStub,
	Switch: switchStub,
	UTooltip: { template: "<span><slot /></span>" },
	UIcon: true,
	Thumb: true,
	LycheeLoadingIcon: true,
};

function mountPanel(props: { photoId?: string | null; canComment?: boolean } = {}, attachTo?: HTMLElement) {
	return mount(CommentPanel, {
		props: { albumId: "album", photoId: props.photoId ?? null, canComment: props.canComment ?? true, active: true },
		global: { mocks: { $t: (key: string) => key }, stubs },
		attachTo,
	});
}

/** Escape in a box: does the box keep the focus, and does the page (its shortcuts, the slide-over) see the key? */
function pressEscape(element: Element, isComposing = false): { focused: boolean; reachedPage: boolean } {
	const page = vi.fn();
	window.addEventListener("keydown", page);
	(element as HTMLElement).focus();
	element.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true, isComposing }));
	window.removeEventListener("keydown", page);
	return { focused: document.activeElement === element, reachedPage: page.mock.calls.length > 0 };
}

function loggedIn(admin = false): void {
	useUserStore().user = { id: 7, may_administrate: admin } as unknown as App.Http.Resources.Models.UserResource;
}

/** Feature 133, FR-133-08, FR-133-09, FR-133-10, FR-133-13, FR-133-14, UI-133-01 … 05, UI-133-09, UI-133-10. */
describe("CommentPanel", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(CommentService.list).mockReset();
		vi.mocked(CommentService.store).mockReset();
		vi.mocked(CommentService.update).mockReset();
		vi.mocked(CommentService.delete).mockReset();
		confirmed.value = true;
		scrollToBottom.mockReset();
		loggedIn();
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it("shows the content as text, never as HTML (NFR-133-02)", async () => {
		listReturns([comment(1, { content: "<b>bold</b>\n<script>x()</script>" })]);
		const wrapper = mountPanel();
		await flushPromises();

		const content = wrapper.find('[data-part="comment-content"]');
		expect(content.text()).toContain("<b>bold</b>");
		expect(content.find("b").exists()).toBe(false);
		expect(content.find("script").exists()).toBe(false);
	});

	it("shows the empty state and the writing box", async () => {
		listReturns([]);
		const wrapper = mountPanel();
		await flushPromises();

		expect(wrapper.find('[data-part="empty"]').exists()).toBe(true);
		expect(wrapper.find('[data-part="composer-input"]').exists()).toBe(true);
	});

	it("is read-only without the right to write (UI-133-10)", async () => {
		listReturns([comment(1)]);
		const wrapper = mountPanel({ canComment: false });
		await flushPromises();

		expect(wrapper.find('[data-part="composer-input"]').exists()).toBe(false);
		expect(wrapper.find('[data-part="read-only"]').exists()).toBe(true);
	});

	it("asks guests for a name, not users (Q-133-09 A)", async () => {
		listReturns([]);
		expect(mountPanel().find('[data-part="guest-name"]').exists()).toBe(false);

		useUserStore().user = { id: null } as unknown as App.Http.Resources.Models.UserResource;
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(2, { is_guest: true, author_name: "Eve" }) }) as never);
		const wrapper = mountPanel();
		await flushPromises();
		await wrapper.find('[data-part="guest-name"] input').setValue("Eve");
		await wrapper.find('[data-part="composer-input"] textarea').setValue("hello");
		await wrapper.find('[data-part="send"]').trigger("click");
		await flushPromises();

		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "hello", photo_id: null, guest_name: "Eve" });
	});

	it("leaves the writing box and the edit box on Escape, without the page seeing the key", async () => {
		listReturns([comment(1, { can_edit: true, changeable_seconds: 600 })]);
		const wrapper = mountPanel({}, document.body);
		await flushPromises();
		const box = wrapper.find('[data-part="composer-input"] textarea').element;

		expect(pressEscape(box, true)).toEqual({ focused: true, reachedPage: true });
		expect(pressEscape(box)).toEqual({ focused: false, reachedPage: false });

		await wrapper.find('[data-part="edit"]').trigger("click");
		expect(pressEscape(wrapper.find('[data-part="edit-input"] textarea').element)).toEqual({ focused: false, reachedPage: false });
		wrapper.unmount();
	});

	it("leaves the guest name box on Escape", async () => {
		listReturns([]);
		useUserStore().user = { id: null } as unknown as App.Http.Resources.Models.UserResource;
		const wrapper = mountPanel({}, document.body);
		await flushPromises();

		expect(pressEscape(wrapper.find('[data-part="guest-name"] input').element)).toEqual({ focused: false, reachedPage: false });
		wrapper.unmount();
	});

	it("loads older comments on demand (D5)", async () => {
		listReturns([comment(3)], 3);
		const wrapper = mountPanel();
		await flushPromises();

		listReturns([comment(1)]);
		await wrapper.find('[data-part="show-older"]').trigger("click");
		await flushPromises();

		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, without_photo: false, cursor: 3 });
		expect(wrapper.findAll('[data-part="comment"]')).toHaveLength(2);
		expect(wrapper.find('[data-part="show-older"]').exists()).toBe(false);
	});

	it("filters to comments without a photo with the toggle, album view only (D17)", async () => {
		listReturns([]);
		const wrapper = mountPanel();
		await flushPromises();

		expect(wrapper.find('[data-part="without-photo"]').text()).toContain("comments.only_without_photo");
		await wrapper.find('[data-part="without-photo"] input').setValue(true);
		await flushPromises();
		expect(CommentService.list).toHaveBeenLastCalledWith("album", { photo_id: undefined, without_photo: true });

		expect(mountPanel({ photoId: "p9" }).find('[data-part="without-photo"]').exists()).toBe(false);
	});

	it("replies about the photo of the comment answered, from the album view (FR-133-14)", async () => {
		listReturns([comment(1, { photo_id: "p1" }), comment(2)]);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(3, { photo_id: "p1" }) }) as never);
		const wrapper = mountPanel();
		await flushPromises();

		const replies = wrapper.findAll('[data-part="reply"]');
		expect(replies).toHaveLength(1);
		await replies[0].trigger("click");
		expect(wrapper.find('[data-part="reply-chip"]').exists()).toBe(true);

		await wrapper.find('[data-part="composer-input"] textarea').setValue("fine to me");
		await wrapper.find('[data-part="send"]').trigger("click");
		await flushPromises();

		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "fine to me", photo_id: "p1" });
		expect(wrapper.find('[data-part="reply-chip"]').exists()).toBe(false);
	});

	it("puts the focus in the writing box when replying", async () => {
		listReturns([comment(1, { photo_id: "p1" })]);
		const wrapper = mountPanel({}, document.body);
		await flushPromises();

		await wrapper.find('[data-part="reply"]').trigger("click");

		expect(document.activeElement).toBe(wrapper.find('[data-part="composer-input"] textarea').element);
		wrapper.unmount();
	});

	it("shows the comment just sent, at the bottom of the list", async () => {
		listReturns([comment(1)]);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(2, { is_own: true }) }) as never);
		const wrapper = mountPanel();
		await flushPromises();

		await wrapper.find('[data-part="composer-input"] textarea').setValue("hello");
		await wrapper.find('[data-part="send"]').trigger("click");
		await flushPromises();

		expect(wrapper.findAll('[data-part="comment"]')).toHaveLength(2);
		expect(scrollToBottom).toHaveBeenCalled();
	});

	it("leaves the list of another photo where it is when a comment sent before arrives", async () => {
		let stored: (v: unknown) => void = () => {};
		listReturns([comment(1, { photo_id: "pA" })]);
		vi.mocked(CommentService.store).mockReturnValue(new Promise((r) => (stored = r)) as never);
		const wrapper = mountPanel({ photoId: "pA" });
		await flushPromises();

		await wrapper.find('[data-part="composer-input"] textarea').setValue("hello");
		await wrapper.find('[data-part="send"]').trigger("click");
		listReturns([comment(3, { photo_id: "pB" })]);
		await wrapper.setProps({ photoId: "pB" });
		await flushPromises();
		stored({ data: comment(2, { is_own: true, photo_id: "pA" }) });
		await flushPromises();

		expect(wrapper.findAll('[data-part="comment"]')).toHaveLength(1);
		expect(scrollToBottom).not.toHaveBeenCalled();
	});

	it("keeps what is typed while a comment is on its way", async () => {
		let stored: (v: unknown) => void = () => {};
		listReturns([]);
		vi.mocked(CommentService.store).mockReturnValue(new Promise((r) => (stored = r)) as never);
		const wrapper = mountPanel();
		await flushPromises();
		const box = wrapper.find('[data-part="composer-input"] textarea');

		await box.setValue("first");
		await wrapper.find('[data-part="send"]').trigger("click");
		await box.setValue("second");
		stored({ data: comment(1, { content: "first" }) });
		await flushPromises();

		expect((box.element as HTMLTextAreaElement).value).toBe("second");
	});

	it("drops the reply with the chip's close button", async () => {
		listReturns([comment(1, { photo_id: "p1" })]);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(3) }) as never);
		const wrapper = mountPanel();
		await flushPromises();

		await wrapper.find('[data-part="reply"]').trigger("click");
		await wrapper.find('[data-part="reply-chip"] button').trigger("click");
		await wrapper.find('[data-part="composer-input"] textarea').setValue("about the album");
		await wrapper.find('[data-part="send"]').trigger("click");
		await flushPromises();

		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "about the album", photo_id: null });
	});

	it("writes about the open photo in the photo view, with no reply action (FR-133-09)", async () => {
		listReturns([comment(1, { photo_id: "p9" })]);
		vi.mocked(CommentService.store).mockReturnValue(Promise.resolve({ data: comment(2, { photo_id: "p9" }) }) as never);
		const wrapper = mountPanel({ photoId: "p9" });
		await flushPromises();

		expect(CommentService.list).toHaveBeenCalledWith("album", { photo_id: "p9", without_photo: false });
		expect(wrapper.find('[data-part="reply"]').exists()).toBe(false);
		await wrapper.find('[data-part="composer-input"] textarea').setValue("blurry");
		await wrapper.find('[data-part="send"]').trigger("click");
		await flushPromises();

		expect(CommentService.store).toHaveBeenCalledWith({ album_id: "album", content: "blurry", photo_id: "p9" });
	});

	it("opens the photo a comment is about (FR-133-07)", async () => {
		listReturns([comment(1, { photo_id: "p1" })]);
		const wrapper = mountPanel();
		await flushPromises();

		await wrapper.find('[data-part="comment-photo"]').trigger("click");
		expect(wrapper.emitted("openPhoto")).toEqual([["p1"]]);
	});

	it("marks edited comments and lets the author edit (FR-133-13)", async () => {
		listReturns([
			comment(1, { can_edit: true, changeable_seconds: 600, content: "Bluury", edited_at: null }),
			comment(2, { edited_at: "2026-12-15T11:00:00+00:00" }),
		]);
		vi.mocked(CommentService.update).mockReturnValue(
			Promise.resolve({
				data: comment(1, { can_edit: true, changeable_seconds: 600, content: "Blurry", edited_at: "2026-12-15T12:00:00+00:00" }),
			}) as never,
		);
		const wrapper = mountPanel();
		await flushPromises();

		expect(wrapper.findAll('[data-part="edited"]')).toHaveLength(1);
		expect(wrapper.findAll('[data-part="edit"]')).toHaveLength(1);
		await wrapper.find('[data-part="edit"]').trigger("click");
		await wrapper.find('[data-part="edit-input"] textarea').setValue("Blurry");
		await wrapper.find('[data-part="save"]').trigger("click");
		await flushPromises();

		expect(CommentService.update).toHaveBeenCalledWith(1, "Blurry");
		expect(wrapper.find('[data-part="edit-input"]').exists()).toBe(false);
		expect(wrapper.findAll('[data-part="comment-content"]')[0].text()).toBe("Blurry");
		expect(wrapper.findAll('[data-part="edited"]')).toHaveLength(2);
	});

	it("closes only the editor of the comment saved", async () => {
		let saved: (v: unknown) => void = () => {};
		const open = { can_edit: true, changeable_seconds: 600 };
		listReturns([comment(1, open), comment(2, open)]);
		vi.mocked(CommentService.update).mockReturnValue(new Promise((r) => (saved = r)) as never);
		const wrapper = mountPanel();
		await flushPromises();

		await wrapper.findAll('[data-part="edit"]')[0].trigger("click");
		await wrapper.find('[data-part="edit-input"] textarea').setValue("one");
		await wrapper.find('[data-part="save"]').trigger("click");
		await wrapper.findAll('[data-part="edit"]')[0].trigger("click");
		saved({ data: comment(1, { ...open, content: "one" }) });
		await flushPromises();

		const items = wrapper.findAll('[data-part="comment"]');
		expect(items[0].find('[data-part="edit-input"]').exists()).toBe(false);
		expect(items[1].find('[data-part="edit-input"]').exists()).toBe(true);
	});

	it("deletes after confirmation only (FR-133-10)", async () => {
		listReturns([comment(1, { can_delete: true, changeable_seconds: 600 }), comment(2)]);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountPanel();
		await flushPromises();

		expect(wrapper.findAll('[data-part="delete"]')).toHaveLength(1);
		confirmed.value = false;
		await wrapper.find('[data-part="delete"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).not.toHaveBeenCalled();

		confirmed.value = true;
		await wrapper.find('[data-part="delete"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).toHaveBeenCalledWith([1]);
		expect(wrapper.findAll('[data-part="comment"]')).toHaveLength(1);
	});

	it("takes the author's edit and delete away when their 10 minutes end (D23)", async () => {
		vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"], now: new Date("2026-12-15T10:05:00Z") });
		listReturns([comment(1, { is_own: true, can_edit: true, can_delete: true, changeable_seconds: 300 })]);
		const wrapper = mountPanel();
		await flushPromises();

		vi.advanceTimersByTime(5 * 60_000 - 1000);
		await flushPromises();
		expect(wrapper.find('[data-part="edit"]').exists()).toBe(true);
		expect(wrapper.find('[data-part="delete"]').exists()).toBe(true);

		vi.advanceTimersByTime(1000);
		await flushPromises();
		expect(wrapper.find('[data-part="edit"]').exists()).toBe(false);
		expect(wrapper.find('[data-part="delete"]').exists()).toBe(false);
	});

	// Q-133-15 A: the time the server gives counts from the comment's arrival, not by the browser's clock.
	it("keeps the author's actions for the time the server gives, whatever the browser's clock says (D23)", async () => {
		vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"], now: new Date("2031-06-01T00:00:00Z") });
		listReturns([comment(1, { is_own: true, can_edit: true, can_delete: true, changeable_seconds: 600 })]);
		const wrapper = mountPanel();
		await flushPromises();

		vi.advanceTimersByTime(10 * 60_000 - 1000);
		await flushPromises();
		expect(wrapper.find('[data-part="edit"]').exists()).toBe(true);

		vi.advanceTimersByTime(1000);
		await flushPromises();
		expect(wrapper.find('[data-part="edit"]').exists()).toBe(false);
	});

	it("leaves admins their delete when their own 10 minutes end (D20, D23)", async () => {
		loggedIn(true);
		vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"], now: new Date("2026-12-15T10:05:00Z") });
		listReturns([comment(1, { is_own: true, can_edit: true, can_delete: true, changeable_seconds: 300 }), comment(2, { can_delete: true })]);
		const wrapper = mountPanel();
		await flushPromises();

		vi.advanceTimersByTime(5 * 60_000);
		await flushPromises();
		expect(wrapper.findAll('[data-part="edit"]')).toHaveLength(0);
		expect(wrapper.findAll('[data-part="delete"]')).toHaveLength(2);
	});

	it("shows own comments as end-side bubbles, other people's and guests' as start-side ones (D22)", async () => {
		listReturns([comment(1, { is_own: true }), comment(2), comment(3, { is_guest: true, author_name: "Eve" })]);
		const wrapper = mountPanel();
		await flushPromises();
		expect(wrapper.findAll('[data-part="comment"]').map((c) => c.attributes("data-side"))).toEqual(["end", "start", "start"]);
	});

	it("puts the photo of a comment on the side away from the bubble's tail (D22)", async () => {
		listReturns([comment(1, { is_own: true, photo_id: "p1" }), comment(2, { photo_id: "p2" })]);
		const wrapper = mountPanel();
		await flushPromises();

		const lastInRow = wrapper.findAll('[data-part="comment"] [data-slot="leading"]').map((slot) => slot.classes().includes("order-last"));
		expect(lastInRow).toEqual([false, true]);
	});

	it("names guests with a badge and users without a name generically (NFR-133-06)", async () => {
		listReturns([comment(1, { is_guest: true, author_name: "Eve" }), comment(2, { author_name: null })]);
		const wrapper = mountPanel();
		await flushPromises();

		const authors = wrapper.findAll('[data-part="author"]').map((a) => a.text());
		expect(authors[0]).toContain("Eve");
		expect(authors[0]).toContain("comments.guest");
		expect(authors[1]).toContain("comments.unknown_author");
	});

	it("offers selection to admins only (D15)", async () => {
		listReturns([comment(1)]);
		const wrapper = mountPanel();
		await flushPromises();
		expect(wrapper.find('[data-part="select-mode"]').exists()).toBe(false);

		loggedIn(true);
		const admin = mountPanel();
		await flushPromises();
		expect(admin.find('[data-part="select-mode"]').exists()).toBe(true);
	});

	it("lets admins select a range with Shift and delete it at once (FR-133-12, UI-133-07)", async () => {
		loggedIn(true);
		listReturns([comment(1), comment(2), comment(3), comment(4)]);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const wrapper = mountPanel();
		await flushPromises();

		await wrapper.find('[data-part="select-mode"]').trigger("click");
		const boxes = wrapper.findAll('[data-part="select"]');
		expect(boxes).toHaveLength(4);
		await boxes[0].trigger("click");
		await boxes[2].trigger("click", { shiftKey: true });
		expect(wrapper.find('[data-part="selected-count"]').text()).toContain("3");

		await wrapper.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).toHaveBeenCalledWith([1, 2, 3]);
		expect(wrapper.findAll('[data-part="comment"]')).toHaveLength(1);
		expect(wrapper.find('[data-part="select"]').exists()).toBe(false);
	});

	it("drops from the selection a comment deleted in another panel (D21)", async () => {
		loggedIn(true);
		listReturns([comment(1, { can_delete: true }), comment(2), comment(3)]);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const selecting = mountPanel();
		const other = mountPanel();
		await flushPromises();

		await selecting.find('[data-part="select-mode"]').trigger("click");
		const boxes = selecting.findAll('[data-part="select"]');
		await boxes[0].trigger("click");
		await boxes[1].trigger("click", { shiftKey: true });
		await other.find('[data-part="delete"]').trigger("click");
		await flushPromises();
		expect(selecting.find('[data-part="selected-count"]').text()).toContain("1");

		await selecting.find('[data-part="delete-selected"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).toHaveBeenLastCalledWith([2]);
		selecting.unmount();
		other.unmount();
	});

	it("deletes only what is still listed when another panel deletes part of the selection during the confirmation (D21)", async () => {
		loggedIn(true);
		listReturns([comment(1, { can_delete: true }), comment(2), comment(3)]);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const selecting = mountPanel();
		const other = mountPanel();
		await flushPromises();

		await selecting.find('[data-part="select-mode"]').trigger("click");
		const boxes = selecting.findAll('[data-part="select"]');
		await boxes[0].trigger("click");
		await boxes[1].trigger("click", { shiftKey: true });
		let accept: (value: boolean) => void = () => {};
		confirmed.value = new Promise<boolean>((resolve) => (accept = resolve));
		await selecting.find('[data-part="delete-selected"]').trigger("click");

		confirmed.value = true;
		await other.find('[data-part="delete"]').trigger("click");
		await flushPromises();
		expect(CommentService.delete).toHaveBeenLastCalledWith([1]);

		accept(true);
		await flushPromises();
		expect(CommentService.delete).toHaveBeenLastCalledWith([2]);
		selecting.unmount();
		other.unmount();
	});

	it("sends nothing when another panel deletes the whole selection during the confirmation (D21)", async () => {
		loggedIn(true);
		listReturns([comment(1, { can_delete: true }), comment(2)]);
		vi.mocked(CommentService.delete).mockReturnValue(Promise.resolve({}) as never);
		const selecting = mountPanel();
		const other = mountPanel();
		await flushPromises();

		await selecting.find('[data-part="select-mode"]').trigger("click");
		await selecting.findAll('[data-part="select"]')[0].trigger("click");
		let accept: (value: boolean) => void = () => {};
		confirmed.value = new Promise<boolean>((resolve) => (accept = resolve));
		await selecting.find('[data-part="delete-selected"]').trigger("click");

		confirmed.value = true;
		await other.find('[data-part="delete"]').trigger("click");
		await flushPromises();

		accept(true);
		await flushPromises();
		expect(CommentService.delete).toHaveBeenCalledTimes(1);
		selecting.unmount();
		other.unmount();
	});
});
