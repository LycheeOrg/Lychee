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
	published_at: null,
	tags: [],
	persons: [],
	is_and: false,
	is_model_album: true,
	is_pinned: false,
	rejected_photos_visibility: null,
	rejected_photos_visibility_default: "shown",
};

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
});

describe("v8 AlbumProperties rejected photos (Feature 129, FR-129-18)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.useFakeTimers();
	});

	afterEach(() => {
		vi.useRealTimers();
		vi.clearAllMocks();
	});

	function rejectedSelect(wrapper: VueWrapper) {
		// Nuxt UI components resolve without their `U` prefix.
		return wrapper.findAllComponents({ name: "SelectMenu" }).find((select) => {
			const items = select.props("items") as { label: string }[] | undefined;
			return items?.some((item) => item.label === "gallery.album.properties.rejected_shown") ?? false;
		});
	}

	async function changeTitle(wrapper: VueWrapper) {
		(wrapper.findComponent("#title") as VueWrapper).vm.$emit("update:modelValue", "Holidays 2026");
		await flushPromises();
		vi.advanceTimersByTime(1000);
		await flushPromises();
	}

	it("is offered on Pro and sends the chosen value", async () => {
		const wrapper = mountWithAlbum(false);
		useLycheeStateStore().is_pro_enabled = true;
		await flushPromises();

		const select = rejectedSelect(wrapper);
		expect(select).toBeDefined();
		select!.vm.$emit("update:modelValue", { value: "hidden_from_everyone", label: "gallery.album.properties.rejected_hidden_from_everyone" });
		await flushPromises();
		vi.advanceTimersByTime(1000);
		await flushPromises();

		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).toMatchObject({ rejected_photos_visibility: "hidden_from_everyone" });
	});

	it("sends null for Default", async () => {
		const wrapper = mountWithAlbum(false);
		useLycheeStateStore().is_pro_enabled = true;
		await flushPromises();
		await changeTitle(wrapper);

		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).toMatchObject({ rejected_photos_visibility: null });
	});

	it("is hidden and never sent without Pro", async () => {
		const wrapper = mountWithAlbum(false);
		await flushPromises();
		expect(rejectedSelect(wrapper)).toBeUndefined();

		await changeTitle(wrapper);
		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).not.toHaveProperty("rejected_photos_visibility");
	});
});
