/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumService from "@/services/album-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import AlbumProperties from "@/v7/components/forms/album/AlbumProperties.vue";

vi.mock("@/services/album-service", () => ({
	default: {
		updateAlbum: vi.fn(() => Promise.resolve()),
		updateTag: vi.fn(() => Promise.resolve()),
		updatePerson: vi.fn(() => Promise.resolve()),
		clearCache: vi.fn(),
	},
}));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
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

function mountWithAlbum() {
	const lychee = useLycheeStateStore();
	lychee.load = vi.fn(() => Promise.resolve()) as typeof lychee.load;
	const albumStore = useAlbumStore();
	albumStore.loadHead = vi.fn(() => Promise.resolve()) as typeof albumStore.loadHead;
	albumStore.modelAlbum = { editable: EDITABLE } as App.Http.Resources.Models.HeadAlbumResource;

	return shallowMount(AlbumProperties, {
		global: {
			mocks: { $t: (key: string) => key },
			// PrimeVue's `v-tooltip` is registered by the app, not by this test.
			directives: { tooltip: {} },
			renderStubDefaultSlot: true,
			stubs: {
				Card: { template: '<div><slot name="content" /></div>' },
				// The automatic stub would copy Select's `scrollHeight` default onto a DOM element, whose `scrollHeight` is read-only.
				Select: { template: "<div />" },
				Button: { template: '<button type="button"><slot /></button>' },
			},
		},
	});
}

describe("v7 AlbumProperties", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the album copyright", async () => {
		const wrapper = mountWithAlbum();
		await flushPromises();

		expect(wrapper.find("#copyright").attributes("modelvalue")).toBe("© Jane Doe");
	});

	it("keeps the copyright when the album is saved", async () => {
		const wrapper = mountWithAlbum();
		await flushPromises();

		const save_button = wrapper.findAll("button").find((button) => button.text() === "dialogs.button.save");
		expect(save_button).toBeDefined();
		await save_button!.trigger("click");
		await flushPromises();

		expect(AlbumService.updateAlbum).toHaveBeenCalledTimes(1);
		expect(vi.mocked(AlbumService.updateAlbum).mock.calls[0][0]).toMatchObject({ copyright: "© Jane Doe" });
	});
});
