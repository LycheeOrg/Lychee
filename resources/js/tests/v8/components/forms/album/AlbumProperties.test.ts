/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumService from "@/services/album-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import AlbumProperties from "@/v8/components/forms/album/AlbumProperties.vue";

vi.mock("@/services/album-service", () => ({
	default: {
		updateAlbum: vi.fn(() => Promise.resolve()),
		updateTag: vi.fn(() => Promise.resolve()),
		updatePerson: vi.fn(() => Promise.resolve()),
		clearCache: vi.fn(),
	},
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ params: {}, query: {} }) }));

const EDITABLE: App.Http.Resources.Editable.EditableBaseAlbumResource = {
	id: "album-id-0000000000000001",
	title: "Holidays",
	slug: null,
	description: null,
	copyright: "© Jane Doe",
	license: null,
	photo_sorting: null,
	album_sorting: null,
	aspect_ratio: null,
	photo_layout: null,
	header_id: null,
	cover_id: null,
	album_timeline: null,
	photo_timeline: null,
	is_date_scrubber_enabled: null,
	is_comments_enabled: null,
	is_guest_comments_enabled: null,
	published_at: null,
	tags: [],
	persons: [],
	is_and: false,
	is_model_album: true,
	is_pinned: false,
};

type OverrideOption = { value: string };

/** A Default / Enabled / Disabled choice's `USelectMenu` stub (comments by default), with its props typed. */
function commentsSelect(wrapper: VueWrapper, part = "comments-select") {
	const select = wrapper.findComponent(`[data-part="${part}"]`) as VueWrapper;
	const props = () => select.props() as unknown as { modelValue: OverrideOption; items: OverrideOption[] };
	return { select, props };
}

function mountWithAlbum(expert_mode: boolean) {
	const lychee = useLycheeStateStore();
	lychee.load = vi.fn(() => Promise.resolve()) as typeof lychee.load;
	const albumStore = useAlbumStore();
	albumStore.loadHead = vi.fn(() => Promise.resolve()) as typeof albumStore.loadHead;
	albumStore.modelAlbum = { editable: EDITABLE } as App.Http.Resources.Models.HeadAlbumResource;

	return shallowMount(AlbumProperties, {
		props: { expertMode: expert_mode, legendIcon: "", legendLabel: "" },
		global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true },
	});
}

describe("v8 AlbumProperties", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.useFakeTimers();
	});

	afterEach(() => {
		vi.useRealTimers();
		vi.clearAllMocks();
	});

	it("shows the album copyright", async () => {
		// The copyright field is an expert-mode field.
		const wrapper = mountWithAlbum(true);
		await flushPromises();

		expect(wrapper.find("#copyright").attributes("modelvalue")).toBe("© Jane Doe");
	});

	it("keeps the copyright when another field is saved", async () => {
		// Outside expert mode the copyright field is hidden, yet every save sends it.
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		const title_input = wrapper.findComponent("#title") as VueWrapper;
		expect(title_input.exists()).toBe(true);
		title_input.vm.$emit("update:modelValue", "Holidays 2026");
		await flushPromises();
		vi.advanceTimersByTime(1000);
		await flushPromises();

		expect(AlbumService.updateAlbum).toHaveBeenCalledTimes(1);
		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).toMatchObject({ title: "Holidays 2026", copyright: "© Jane Doe" });
	});

	/** Feature 133, FR-133-03, UI-133-06, Q-133-12 B. */
	it("shows the comment choice only on Pro with comments on for the instance, on Default for an album on Default", async () => {
		expect(mountWithAlbum(false).find('[data-part="comments-select"]').exists()).toBe(false);

		useLycheeStateStore().is_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();
		const { select, props } = commentsSelect(wrapper);
		expect(select.exists()).toBe(true);
		expect(props().modelValue).toMatchObject({ value: "default" });
	});

	it.each([
		["enabled", true],
		["disabled", false],
		["default", null],
	])("saves the comment choice %s as %s (S-133-35)", async (choice, sent) => {
		useLycheeStateStore().is_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		const { select, props } = commentsSelect(wrapper);
		// Moving off Default first, so that choosing Default is a change too.
		const items = props().items;
		select.vm.$emit(
			"update:modelValue",
			items.find((o) => o.value === (choice === "default" ? "enabled" : choice)),
		);
		await flushPromises();
		if (choice === "default") {
			select.vm.$emit(
				"update:modelValue",
				items.find((o) => o.value === "default"),
			);
			await flushPromises();
		}
		vi.advanceTimersByTime(1000);
		await flushPromises();

		const calls = vi.mocked(AlbumService.updateAlbum).mock.calls;
		expect(calls[calls.length - 1][0]).toMatchObject({ is_comments_enabled: sent });
	});

	it("leaves comments as they are while the choice is hidden", async () => {
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		(wrapper.findComponent("#title") as VueWrapper).vm.$emit("update:modelValue", "Holidays 2026");
		await flushPromises();
		vi.advanceTimersByTime(1000);
		await flushPromises();

		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).not.toHaveProperty("is_comments_enabled");
	});

	/** Feature 133, FR-133-03, UI-133-06, Q-133-13 A. */
	it("shows the guest choice only while guest comments are on for the instance, on Default for an album on Default", async () => {
		useLycheeStateStore().is_comments_enabled = true;
		expect(mountWithAlbum(false).find('[data-part="guest-comments-select"]').exists()).toBe(false);

		useLycheeStateStore().is_guest_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();
		const { select, props } = commentsSelect(wrapper, "guest-comments-select");
		expect(select.exists()).toBe(true);
		expect(props().modelValue).toMatchObject({ value: "default" });
	});

	it.each([
		["enabled", true],
		["disabled", false],
		["default", null],
	])("saves the guest choice %s as %s (S-133-39)", async (choice, sent) => {
		useLycheeStateStore().is_comments_enabled = true;
		useLycheeStateStore().is_guest_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		const { select, props } = commentsSelect(wrapper, "guest-comments-select");
		// Moving off Default first, so that choosing Default is a change too.
		const items = props().items;
		select.vm.$emit(
			"update:modelValue",
			items.find((o) => o.value === (choice === "default" ? "enabled" : choice)),
		);
		await flushPromises();
		if (choice === "default") {
			select.vm.$emit(
				"update:modelValue",
				items.find((o) => o.value === "default"),
			);
			await flushPromises();
		}
		vi.advanceTimersByTime(1000);
		await flushPromises();

		const calls = vi.mocked(AlbumService.updateAlbum).mock.calls;
		expect(calls[calls.length - 1][0]).toMatchObject({ is_guest_comments_enabled: sent });
	});

	it("puts the comment and guest choices on one row, each help behind a question mark (UI-133-06)", async () => {
		useLycheeStateStore().is_comments_enabled = true;
		useLycheeStateStore().is_guest_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		const comments = wrapper.find('[data-part="comments-field"]');
		const guests = wrapper.find('[data-part="guest-comments-field"]');
		expect(comments.element.parentElement?.getAttribute("data-part")).toBe("comments-row");
		expect(guests.element.parentElement?.getAttribute("data-part")).toBe("comments-row");
		expect(comments.attributes("hint")).toBe("gallery.album.properties.comments_help");
		expect(guests.attributes("hint")).toBe("gallery.album.properties.guest_comments_help");
		expect(comments.attributes("description")).toBeUndefined();
		expect(guests.attributes("description")).toBeUndefined();
	});

	it("leaves guest comments as they are while the guest choice is hidden", async () => {
		useLycheeStateStore().is_comments_enabled = true;
		const wrapper = mountWithAlbum(false);
		await flushPromises();

		(wrapper.findComponent("#title") as VueWrapper).vm.$emit("update:modelValue", "Holidays 2026");
		await flushPromises();
		vi.advanceTimersByTime(1000);
		await flushPromises();

		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).not.toHaveProperty("is_guest_comments_enabled");
	});
});
