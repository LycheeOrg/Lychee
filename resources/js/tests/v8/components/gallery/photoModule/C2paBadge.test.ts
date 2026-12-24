/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import C2paBadge from "@/v8/components/gallery/photoModule/C2paBadge.vue";
import C2paService from "@/services/c2pa-service";
import { usePhotoStore } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useUserStore } from "@/stores/UserState";
import { useLycheeStateStore } from "@/stores/LycheeState";

vi.mock("@/services/c2pa-service", () => ({ default: { get: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

/** Feature 138, FR-138-13 (UI-138-01): the Content Credentials badge of the v8 photo header. */

type Verdict = App.Http.Resources.C2pa.C2paResource;

function verdict(overrides: Partial<Verdict> = {}): Verdict {
	return {
		state: "trusted",
		trust_list: "official",
		is_upload_check: true,
		is_file_modified: false,
		checked_at: "2026-12-22T10:00:00+00:00",
		signer: "Example Camera Co.",
		issuer: null,
		signed_at: null,
		generator: null,
		source_type: null,
		is_ai_generated: false,
		actions: [],
		ingredients_count: 0,
		failure_codes: [],
		...overrides,
	};
}

function setup(options: { hasC2pa?: boolean; canSee?: boolean; photoId?: string } = {}) {
	usePhotoStore().photo = {
		id: options.photoId ?? "p1",
		owner_id: 7,
		has_c2pa: options.hasC2pa ?? true,
	} as unknown as App.Http.Resources.Models.PhotoResource;
	const albumStore = useAlbumStore();
	albumStore.albumId = "a1";
	albumStore.modelAlbum = {
		id: "a1",
		owner_id: 7,
		rights: { can_see_c2pa: options.canSee ?? true },
	} as App.Http.Resources.Models.HeadAlbumResource;
	useUserStore().user = { id: 7 } as App.Http.Resources.Models.UserResource;
	useLycheeStateStore().c2pa_visibility = "owner";
}

function answer(v: Verdict | null) {
	vi.mocked(C2paService.get).mockResolvedValue({ data: { verdict: v } } as never);
}

const popover = { template: '<div data-part="popover"><slot /><div data-part="content"><slot name="content" /></div></div>' };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const button = { props: ["icon"], template: '<button :data-icon="icon"><slot /></button>' };
const panel = {
	props: ["verdict", "loading", "failed"],
	template: '<div data-part="panel" :data-state="verdict?.state" :data-failed="String(failed)" />',
};

function mountBadge() {
	return mount(C2paBadge, {
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve as `Popover`, `Tooltip` and `Button`, so both names are stubbed.
			stubs: {
				Popover: popover,
				UPopover: popover,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Button: button,
				UButton: button,
				C2paPanel: panel,
			},
		},
	});
}

describe("C2paBadge", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(C2paService.get).mockReset();
	});

	it("shows the badge of a photo that carries credentials, coloured by the fetched state", async () => {
		setup();
		answer(verdict());

		const wrapper = mountBadge();
		await flushPromises();

		expect(C2paService.get).toHaveBeenCalledWith("a1", "p1");
		const badge = wrapper.get("[data-part=c2pa-badge]");
		expect(badge.attributes("data-tone")).toBe("trusted");
		expect(wrapper.get("[data-tooltip]").attributes("data-tooltip")).toBe("gallery.c2pa.states.trusted");
		expect(wrapper.get("[data-part=panel]").attributes("data-state")).toBe("trusted");
	});

	it.each([
		[verdict({ trust_list: "legacy" }), "legacy"],
		[verdict({ state: "valid", trust_list: null }), "valid"],
		[verdict({ state: "invalid", trust_list: null }), "invalid"],
	] as const)("has a tone for each state %#", async (v, tone) => {
		setup();
		answer(v);

		const wrapper = mountBadge();
		await flushPromises();

		expect(wrapper.get("[data-part=c2pa-badge]").attributes("data-tone")).toBe(tone);
	});

	it("shows nothing and asks nothing for a photo without credentials", async () => {
		setup({ hasC2pa: false });

		const wrapper = mountBadge();
		await flushPromises();

		expect(wrapper.find("[data-part=c2pa-badge]").exists()).toBe(false);
		expect(C2paService.get).not.toHaveBeenCalled();
	});

	it("shows nothing and asks nothing without the right", async () => {
		setup({ canSee: false });

		const wrapper = mountBadge();
		await flushPromises();

		expect(wrapper.find("[data-part=c2pa-badge]").exists()).toBe(false);
		expect(C2paService.get).not.toHaveBeenCalled();
	});

	it.each([
		["timeline", "timeline"],
		["a9", "a9"],
		[null, "unsorted"],
	] as const)("shows the badge to an admin where no album is open (photo of %s)", async (photoAlbumId, requested) => {
		// Timeline and search: no album, so no album rights (FR-138-09).
		setup();
		useAlbumStore().reset();
		useAlbumStore().albumId = undefined;
		usePhotoStore().photo!.album_id = photoAlbumId;
		useUserStore().user = { id: 1, may_administrate: true } as unknown as App.Http.Resources.Models.UserResource;
		answer(verdict());
		expect(useUserStore().isAdmin).toBe(true);

		const wrapper = mountBadge();
		await flushPromises();

		expect(C2paService.get).toHaveBeenCalledWith(requested, "p1");
		expect(wrapper.get("[data-part=c2pa-badge]").attributes("data-tone")).toBe("trusted");
	});

	it("asks through the album that holds the photo in a search scoped to its parent", async () => {
		setup();
		usePhotoStore().photo!.album_id = "child";
		answer(verdict());

		mountBadge();
		await flushPromises();

		expect(C2paService.get).toHaveBeenCalledWith("child", "p1");
	});

	it("shows nothing to other users where no album is open", async () => {
		setup();
		useAlbumStore().reset();

		const wrapper = mountBadge();
		await flushPromises();

		expect(wrapper.find("[data-part=c2pa-badge]").exists()).toBe(false);
		expect(C2paService.get).not.toHaveBeenCalled();
	});

	it("stays neutral and tells the panel when the request fails", async () => {
		setup();
		vi.mocked(C2paService.get).mockRejectedValue(new Error("Network Error"));

		const wrapper = mountBadge();
		await flushPromises();

		expect(wrapper.get("[data-part=c2pa-badge]").attributes("data-tone")).toBe("neutral");
		expect(wrapper.get("[data-part=panel]").attributes("data-failed")).toBe("true");
		expect(wrapper.get("[data-tooltip]").attributes("data-tooltip")).toBe("gallery.c2pa.title");
	});

	it("loads again when the photo changes", async () => {
		setup();
		answer(verdict());
		const wrapper = mountBadge();
		await flushPromises();

		answer(verdict({ state: "invalid", trust_list: null }));
		usePhotoStore().photo = { id: "p2", owner_id: 7, has_c2pa: true } as unknown as App.Http.Resources.Models.PhotoResource;
		await flushPromises();

		expect(C2paService.get).toHaveBeenLastCalledWith("a1", "p2");
		expect(wrapper.get("[data-part=c2pa-badge]").attributes("data-tone")).toBe("invalid");
	});

	it("ignores the answer for a photo the user has left", async () => {
		setup();
		let resolveFirst: (value: unknown) => void = () => {};
		vi.mocked(C2paService.get).mockReturnValueOnce(new Promise((resolve) => (resolveFirst = resolve)) as never);
		const wrapper = mountBadge();
		await flushPromises();

		answer(verdict({ state: "valid", trust_list: null }));
		usePhotoStore().photo = { id: "p2", owner_id: 7, has_c2pa: true } as unknown as App.Http.Resources.Models.PhotoResource;
		await flushPromises();
		resolveFirst({ data: { verdict: verdict({ state: "invalid", trust_list: null }) } });
		await flushPromises();

		expect(wrapper.get("[data-part=c2pa-badge]").attributes("data-tone")).toBe("valid");
	});
});
