/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { ref, type Ref } from "vue";

const { resolve } = vi.hoisted(() => ({
	resolve: vi.fn((to: { name: string; params: { albumId: string } }) => ({ href: `/resolved/${to.name}/${to.params.albumId}` })),
}));

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => `t:${key}` }));
vi.mock("vue-router", () => ({
	useRouter: () => ({ currentRoute: { value: { name: "gallery", params: {} } }, resolve }),
}));

// The real composable fetches the global rights through axios on first use.
vi.mock("@/composables/useGlobalRights", () => ({
	useGlobalRights: () => ({ rights: { value: undefined } }),
}));

import { toMenuSections, useContextMenu, type AlbumCallbacks, type PhotoCallbacks } from "@/v8/composables/contextMenus/contextMenu";

type ThumbAlbum = App.Http.Resources.Models.ThumbAlbumResource;

function album(id: string, can: boolean): ThumbAlbum {
	return {
		id,
		is_pinned: false,
		thumb: null,
		rights: { can_edit: can, can_merge: can, can_move: can, can_delete: can, can_download: can },
	} as unknown as ThumbAlbum;
}

function menuFor(selected: ThumbAlbum[]) {
	const { Menu } = useContextMenu(
		{
			selectedAlbum: ref(selected.length === 1 ? selected[0] : undefined),
			selectedAlbums: ref(selected),
			selectedAlbumsIds: ref(selected.map((a) => a.id)),
		},
		{} as PhotoCallbacks,
		{} as AlbumCallbacks,
	);
	return Menu.value;
}

beforeEach(() => {
	setActivePinia(createPinia());
	resolve.mockClear();
});

describe("single-album context menu (v8)", () => {
	it("starts with Open in a new tab, then a divider, then the actions (S-097-01)", () => {
		const menu = menuFor([album("a1", true)]);
		expect(menu[0]).toMatchObject({ label: "gallery.menus.open_in_new_tab", icon: "lucide:external-link", access: true });
		expect(menu[1]).toMatchObject({ is_divider: true });
		expect(menu[2]).toMatchObject({ label: "gallery.menus.rename" });
	});

	it("shows the entry alone, without divider, when no action is accessible (S-097-02)", () => {
		const menu = menuFor([album("a1", false)]);
		expect(menu.map((item) => item.label ?? "divider")).toEqual(["gallery.menus.open_in_new_tab"]);
	});

	it("opens the album route in a new tab (S-097-03)", () => {
		const open = vi.spyOn(window, "open").mockImplementation(() => null);
		menuFor([album("a1", true)])[0].callback?.();
		expect(resolve).toHaveBeenCalledWith({ name: "album", params: { albumId: "a1" } });
		expect(open).toHaveBeenCalledWith("/resolved/album/a1", "_blank", "noopener");
		open.mockRestore();
	});

	it("has no such entry when several albums are selected (S-097-07)", () => {
		const labels = menuFor([album("a1", true), album("a2", true)]).map((item) => item.label);
		expect(labels).not.toContain("gallery.menus.open_in_new_tab");
		expect(labels[0]).toBe("gallery.menus.merge_all");
	});
});

// Feature 119 (FR-119-09, S-119-19): photo delete is offered only where the
// server accepts it: a regular album or Unsorted, with the delete right.
describe("photo delete in the context menu (v8)", () => {
	type Photo = App.Http.Resources.Models.PhotoResource;
	const photo = { id: "photo-1", is_highlighted: false, is_validated: true } as unknown as Photo;
	const can_delete = { can_edit: true, can_move_content: true, can_delete: true, can_download: true };

	function photoMenuLabels(selectors: { canDeletePhotos?: Ref<boolean> } = {}): string[] {
		const { Menu } = useContextMenu(
			{
				selectedPhoto: ref(photo),
				selectedPhotos: ref([photo]),
				selectedPhotosIds: ref([photo.id]),
				...selectors,
			},
			{} as PhotoCallbacks,
			{} as AlbumCallbacks,
		);
		return Menu.value.map((item) => item.label as string);
	}

	it("offers delete in a regular album and in Unsorted", async () => {
		const { useAlbumStore } = await import("@/stores/AlbumState");
		const albumStore = useAlbumStore();
		albumStore.$patch({ modelAlbum: { id: "album-1", rights: can_delete } as never });
		expect(photoMenuLabels()).toContain("gallery.menus.delete");

		albumStore.$patch({ modelAlbum: undefined, smartAlbum: { id: "unsorted", rights: can_delete } as never });
		expect(photoMenuLabels()).toContain("gallery.menus.delete");
	});

	it("hides delete in another smart album, a tag album and views without an album", async () => {
		const { useAlbumStore } = await import("@/stores/AlbumState");
		const albumStore = useAlbumStore();
		albumStore.$patch({ smartAlbum: { id: "recent", rights: can_delete } as never });
		expect(photoMenuLabels()).not.toContain("gallery.menus.delete");

		albumStore.$patch({ smartAlbum: undefined, tagAlbum: { id: "tag-1", rights: can_delete } as never });
		expect(photoMenuLabels()).not.toContain("gallery.menus.delete");

		albumStore.$patch({ tagAlbum: undefined, modelAlbum: { id: "album-1", rights: can_delete } as never });
		expect(photoMenuLabels({ canDeletePhotos: ref(false) })).not.toContain("gallery.menus.delete");
	});
});

describe("toMenuSections (Feature 129, UI-129-11)", () => {
	it("splits on dividers, translates, and maps submenus and the leading icon class", () => {
		const open = vi.fn();
		const red = vi.fn();

		expect(
			toMenuSections([
				{ label: "a", icon: "lucide:a", callback: open },
				{ is_divider: true },
				{ is_divider: true },
				{
					label: "parent",
					icon: "lucide:p",
					children: [{ label: "child", icon: "lucide:circle", iconClass: "text-red-500", callback: red }],
				},
			]),
		).toEqual([
			[{ label: "t:a", icon: "lucide:a", onSelect: open }],
			[
				{
					label: "t:parent",
					icon: "lucide:p",
					children: [{ label: "t:child", icon: "lucide:circle", onSelect: red, ui: { itemLeadingIcon: "text-red-500" } }],
				},
			],
		]);
	});
});
